<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Documents\Html;
use HighEpsilon\Platform\Documents\PdfRenderer;
use HighEpsilon\Platform\Documents\SignatureImage;
use HighEpsilon\Platform\Documents\TemplateEngine;
use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Notices;
use HighEpsilon\Platform\Support\PracticeAccess as Access;
use HighEpsilon\Platform\Support\Rates;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** LW-04 lawsuit/case drafts, LW-05 deeds, PL-03 editor/versions/canonical PDF and PL-04 signature placement. */
class DraftController extends Controller
{
    public const KINDS = ['lawsuit' => 'Lawsuit / case draft', 'deed' => 'Property deed', 'application' => 'Application', 'custom' => 'Blank custom draft'];

    public const CASE_VALUES = ['case_title' => 'title', 'case_reference' => 'reference', 'court' => 'court', 'case_type' => 'case_type', 'parties' => 'parties'];

    // ---- access -------------------------------------------------------------

    private function member(Request $request, int $practice, bool $write = false): object
    {
        $member = Access::membership($request->user(), $practice, $write);
        Access::require($member, 'legal');

        return $member;
    }

    private function draft(Request $request, int $practice, int $id, bool $write = false): array
    {
        $member = $this->member($request, $practice, $write);
        $draft = DB::table('drafts')->where(['id' => $id, 'practice_id' => $practice])->first();
        abort_unless($draft, 404);
        if ($draft->legal_case_id) {
            abort_unless(Access::cases($request->user(), $member)->where('legal_cases.id', $draft->legal_case_id)->exists(), 404);
        } else {
            abort_unless($draft->owner_id === $request->user()->id || $member->role === 'firm_administrator', 404);
        }

        return [$member, $draft];
    }

    private function revision(object $draft, int $revision): object
    {
        $record = DB::table('draft_revisions')->where(['draft_id' => $draft->id, 'revision' => $revision])->first();
        abort_unless($record, 404);

        return $record;
    }

    public static function template(?int $revisionId): ?object
    {
        if (! $revisionId) {
            return null;
        }
        $revision = DB::table('template_revisions')->join('document_templates', 'document_templates.id', '=', 'template_revisions.document_template_id')
            ->where('template_revisions.id', $revisionId)->select('template_revisions.*', 'document_templates.title as template_title', 'document_templates.category',
                'document_templates.is_sample', 'document_templates.audience')->first();
        $revision->fields = json_decode($revision->fields, true);
        $revision->attachments = json_decode($revision->attachments, true);

        return $revision;
    }

    public static function digest(string $title, string $body, array $values, ?int $template): string
    {
        return hash('sha256', json_encode([$title, $body, $values, $template], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    // ---- list/create --------------------------------------------------------

    public function index(Request $request, int $practice)
    {
        $member = $this->member($request, $practice);
        $cases = Access::cases($request->user(), $member)->pluck('legal_cases.id');
        $drafts = DB::table('drafts')->leftJoin('legal_cases', 'legal_cases.id', '=', 'drafts.legal_case_id')->where('drafts.practice_id', $practice)
            ->where(fn ($q) => $q->whereIn('drafts.legal_case_id', $cases)->orWhere(fn ($own) => $own->whereNull('drafts.legal_case_id')
                ->when($member->role !== 'firm_administrator', fn ($x) => $x->where('drafts.owner_id', $request->user()->id))))
            ->select('drafts.*', 'legal_cases.reference')->orderByDesc('drafts.updated_at')->paginate(25);

        return view('platform::drafts', compact('practice', 'member', 'drafts'));
    }

    private function publishedTemplates(): Collection
    {
        return DB::table('template_revisions')->join('document_templates', 'document_templates.id', '=', 'template_revisions.document_template_id')
            ->where(['template_revisions.status' => 'published', 'document_templates.status' => 'active'])->whereIn('document_templates.audience', ['lawyer', 'both'])
            ->when(! app()->environment(['local', 'testing']), fn ($q) => $q->where('document_templates.is_sample', false))
            ->select('template_revisions.id', 'template_revisions.revision', 'document_templates.title', 'document_templates.category', 'document_templates.state',
                'document_templates.district', 'document_templates.deed_type', 'document_templates.is_sample', 'template_revisions.usage_guidance')
            ->orderBy('document_templates.category')->orderBy('document_templates.title')->get();
    }

    public function create(Request $request, int $practice)
    {
        $member = $this->member($request, $practice);
        $cases = Access::cases($request->user(), $member)->where('status', '!=', 'closed')->orderBy('reference')->get(['legal_cases.id', 'reference', 'title']);

        return view('platform::draft-create', ['practice' => $practice, 'member' => $member, 'cases' => $cases, 'templates' => $this->publishedTemplates(),
            'selectedCase' => (int) $request->query('case'), 'kinds' => self::KINDS]);
    }

    public function store(Request $request, int $practice)
    {
        $member = $this->member($request, $practice, true);
        $data = $request->validate(['kind' => 'required|in:'.implode(',', array_keys(self::KINDS)), 'title' => 'required|string|max:200',
            'legal_case_id' => 'nullable|integer', 'template_revision_id' => 'nullable|integer']);
        $case = null;
        if ($data['legal_case_id'] ?? null) {
            $case = Access::cases($request->user(), $member)->where('legal_cases.id', $data['legal_case_id'])->first();
            abort_unless($case, 404);
        }
        $template = null;
        if ($data['kind'] !== 'custom') {
            abort_unless($data['template_revision_id'] ?? null, 422, 'Choose an approved format.');
            $template = $this->publishedTemplates()->firstWhere('id', (int) $data['template_revision_id']);
            abort_unless($template && $template->category === $data['kind'], 422, 'That format is not available for this draft type.');
            $template = self::template($template->id);
        }
        abort_if($data['kind'] === 'deed' && ! $case, 422, 'Deeds are prepared within a case so the linked Client can confirm details.');
        $values = [];
        if ($template) {
            $values = TemplateEngine::normalise($template->fields, []);
            foreach (self::CASE_VALUES as $field => $column) {
                if ($case && array_key_exists($field, $values)) {
                    $values[$field] = (string) $case->$column; // explicit copy, not a live link
                }
            }
            if ($case && array_key_exists('client_name', $values)) {
                $values['client_name'] = (string) DB::table('practice_clients')->where('id', $case->practice_client_id)->value('name');
            }
        }
        $body = $template ? $template->body : '';
        $id = DB::transaction(function () use ($request, $practice, $case, $template, $data, $values, $body) {
            $id = DB::table('drafts')->insertGetId(['owner_id' => $request->user()->id, 'practice_id' => $practice, 'legal_case_id' => $case?->id,
                'template_revision_id' => $template?->id, 'kind' => $data['kind'], 'title' => $data['title'], 'current_revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('draft_revisions')->insert(['draft_id' => $id, 'revision' => 1, 'title' => $data['title'], 'body' => $body, 'values' => json_encode($values, JSON_UNESCAPED_UNICODE),
                'attachment_refs' => '[]', 'author_id' => $request->user()->id, 'content_digest' => self::digest($data['title'], $body, $values, $template?->id), 'created_at' => now()]);
            Audit::record($request->user()->id, 'draft.created', 'draft', $id);
            if ($case) {
                Audit::record($request->user()->id, 'draft.created', 'legal_case', $case->id);
            }

            return $id;
        });

        return redirect("/practices/$practice/drafts/$id")->with('status', 'Draft created. Case details were copied as editable values; later case edits do not change this draft.');
    }

    // ---- edit / revisions ---------------------------------------------------

    public function show(Request $request, int $practice, int $id)
    {
        [$member, $draft] = $this->draft($request, $practice, $id);
        $number = (int) ($request->query('revision') ?: $draft->current_revision);
        $revision = $this->revision($draft, $number);

        return view('platform::draft-edit', $this->editorData($request, $practice, $member, $draft, $revision));
    }

    private function editorData(Request $request, int $practice, object $member, object $draft, object $revision, array $extra = []): array
    {
        $template = self::template($draft->template_revision_id);
        $values = json_decode($revision->values, true) ?: [];
        $revisions = DB::table('draft_revisions')->join('users', 'users.id', '=', 'draft_revisions.author_id')->where('draft_id', $draft->id)
            ->orderByDesc('revision')->get(['draft_revisions.revision', 'draft_revisions.created_at', 'draft_revisions.content_digest', 'users.name']);
        $revisionIds = DB::table('draft_revisions')->where('draft_id', $draft->id)->pluck('id', 'revision');
        $outputs = DB::table('draft_outputs')->whereIn('draft_revision_id', $revisionIds->values())->where('kind', 'final')->orderByDesc('id')->get();
        $confirmations = DB::table('draft_confirmations')->join('users', 'users.id', '=', 'draft_confirmations.user_id')->where('draft_revision_id', $revision->id)
            ->get(['draft_confirmations.*', 'users.name']);
        $requests = DB::table('confirmation_requests')->where('draft_revision_id', $revision->id)->orderByDesc('id')->get();
        $signatures = DB::table('signature_applications')->where(['draft_revision_id' => $revision->id, 'user_id' => $request->user()->id])->orderByDesc('id')->get();
        $client = $draft->legal_case_id ? DB::table('practice_clients')->join('legal_cases', 'legal_cases.practice_client_id', '=', 'practice_clients.id')
            ->where('legal_cases.id', $draft->legal_case_id)->first(['practice_clients.*']) : null;
        $newer = $template ? DB::table('template_revisions')->where(['document_template_id' => $template->document_template_id, 'status' => 'published'])
            ->where('revision', '>', $template->revision)->orderByDesc('revision')->first() : null;
        $fieldProblems = $template ? TemplateEngine::finalProblems($revision->body, $template->fields, $values) : [];
        $problems = array_values($fieldProblems);

        return [...compact('practice', 'member', 'draft', 'revision', 'template', 'values', 'revisions', 'outputs', 'confirmations', 'requests', 'signatures', 'client', 'newer', 'problems', 'fieldProblems'),
            'current' => $revision->revision === $draft->current_revision, 'revisionIds' => $revisionIds, ...$extra];
    }

    private function submitted(Request $request, ?object $template, object $draft, object $base): array
    {
        $data = $request->validate(['title' => 'required|string|max:200', 'body' => 'nullable|string|max:400000', 'values' => 'nullable|array',
            'private_notes' => 'nullable|string|max:20000', 'base_revision' => 'required|integer', 'change_key' => 'required|uuid']);
        // Approved deed formats are fixed: only structured values change. Other drafts keep editable sanitised text.
        $body = $draft->kind === 'deed' ? $base->body : Html::clean((string) ($data['body'] ?? ''));
        $values = $template ? TemplateEngine::normalise($template->fields, $data['values'] ?? []) : [];

        return [...$data, 'body' => $body, 'values' => $values];
    }

    public function save(Request $request, int $practice, int $id)
    {
        [$member, $draft] = $this->draft($request, $practice, $id, true);
        $template = self::template($draft->template_revision_id);
        $base = $this->revision($draft, (int) $request->input('base_revision', $draft->current_revision));
        $data = $this->submitted($request, $template, $draft, $base);
        $outcome = DB::transaction(function () use ($request, $draft, $data, $template) {
            // Retried submission with the same change key returns the revision it already created.
            $existing = DB::table('draft_revisions')->where(['draft_id' => $draft->id, 'change_key' => $data['change_key']])->first();
            if ($existing) {
                abort_unless($existing->author_id === $request->user()->id, 409);

                return ['revision' => $existing->revision];
            }
            $locked = DB::table('drafts')->where('id', $draft->id)->lockForUpdate()->first();
            if ($locked->current_revision !== (int) $data['base_revision']) {
                return ['conflict' => $locked->current_revision];
            }
            $next = $locked->current_revision + 1;
            DB::table('draft_revisions')->insert(['draft_id' => $draft->id, 'revision' => $next, 'title' => $data['title'], 'body' => $data['body'],
                'values' => json_encode($data['values'], JSON_UNESCAPED_UNICODE), 'attachment_refs' => '[]', 'private_notes' => $data['private_notes'] ?? null,
                'base_revision' => $locked->current_revision, 'author_id' => $request->user()->id, 'change_key' => $data['change_key'],
                'content_digest' => self::digest($data['title'], $data['body'], $data['values'], $template?->id), 'created_at' => now()]);
            DB::table('drafts')->where('id', $draft->id)->update(['current_revision' => $next, 'title' => $data['title'], 'updated_at' => now()]);
            $older = DB::table('draft_revisions')->where('draft_id', $draft->id)->where('revision', '<', $next)->pluck('id');
            DB::table('confirmation_requests')->whereIn('draft_revision_id', $older)->where('status', 'pending')->update(['status' => 'superseded', 'updated_at' => now()]);
            Audit::record($request->user()->id, 'draft.revised', 'draft', $draft->id);

            return ['revision' => $next];
        });
        if (isset($outcome['conflict'])) {
            $current = $this->revision($draft, $outcome['conflict']);
            $fresh = DB::table('drafts')->find($draft->id);

            return response()->view('platform::draft-edit', $this->editorData($request, $practice, $member, $fresh, $current, ['conflict' => $data]), 409);
        }

        return redirect("/practices/$practice/drafts/$id")->with('status', "Saved as revision {$outcome['revision']}. Earlier revisions, reviews and signatures remain attached to their own versions.");
    }

    public function fork(Request $request, int $practice, int $id)
    {
        [, $draft] = $this->draft($request, $practice, $id, true);
        $template = self::template($draft->template_revision_id);
        $data = $this->submitted($request, $template, $draft, $this->revision($draft, $draft->current_revision));
        $new = DB::transaction(function () use ($request, $draft, $data, $template) {
            $new = DB::table('drafts')->insertGetId(['owner_id' => $request->user()->id, 'practice_id' => $draft->practice_id, 'legal_case_id' => $draft->legal_case_id,
                'template_revision_id' => $draft->template_revision_id, 'kind' => $draft->kind, 'title' => $data['title'].' (my version)', 'current_revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('draft_revisions')->insert(['draft_id' => $new, 'revision' => 1, 'title' => $data['title'].' (my version)', 'body' => $data['body'],
                'values' => json_encode($data['values'], JSON_UNESCAPED_UNICODE), 'attachment_refs' => '[]', 'private_notes' => $data['private_notes'] ?? null,
                'author_id' => $request->user()->id, 'change_key' => $data['change_key'], 'content_digest' => self::digest($data['title'].' (my version)', $data['body'], $data['values'], $template?->id), 'created_at' => now()]);
            Audit::record($request->user()->id, 'draft.forked_from_conflict', 'draft', $new);

            return $new;
        });

        return redirect("/practices/$practice/drafts/$new")->with('status', 'Your version was saved as a separate new draft. The other revision was not changed.');
    }

    public function migrate(Request $request, int $practice, int $id)
    {
        [, $draft] = $this->draft($request, $practice, $id, true);
        $template = self::template($draft->template_revision_id);
        abort_unless($template, 404);
        $latest = DB::table('template_revisions')->join('document_templates', 'document_templates.id', '=', 'template_revisions.document_template_id')
            ->where(['template_revisions.document_template_id' => $template->document_template_id, 'template_revisions.status' => 'published', 'document_templates.status' => 'active'])
            ->where('template_revisions.revision', '>', $template->revision)->orderByDesc('template_revisions.revision')->value('template_revisions.id');
        abort_unless($latest, 409, 'No newer approved format revision is available.');
        $next = self::template($latest);
        $current = $this->revision($draft, $draft->current_revision);
        $values = TemplateEngine::normalise($next->fields, json_decode($current->values, true) ?: []);
        $new = DB::transaction(function () use ($request, $draft, $next, $values, $current) {
            $new = DB::table('drafts')->insertGetId(['owner_id' => $request->user()->id, 'practice_id' => $draft->practice_id, 'legal_case_id' => $draft->legal_case_id,
                'template_revision_id' => $next->id, 'kind' => $draft->kind, 'title' => $draft->title, 'current_revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('draft_revisions')->insert(['draft_id' => $new, 'revision' => 1, 'title' => $draft->title, 'body' => $next->body, 'values' => json_encode($values, JSON_UNESCAPED_UNICODE),
                'attachment_refs' => '[]', 'private_notes' => $current->private_notes, 'author_id' => $request->user()->id,
                'content_digest' => self::digest($draft->title, $next->body, $values, $next->id), 'created_at' => now()]);
            Audit::record($request->user()->id, 'draft.duplicated_to_current_format', 'draft', $new);

            return $new;
        });

        return redirect("/practices/$practice/drafts/$new")->with('status', 'A new draft was created on the current approved format with your values copied. The original draft is unchanged.');
    }

    // ---- rendering ----------------------------------------------------------

    /** @return array{title:string,html:string,footer:string,watermark:?string} */
    public static function document(object $draft, object $revision, ?string $watermark): array
    {
        $template = self::template($draft->template_revision_id);
        $values = json_decode($revision->values, true) ?: [];
        $html = $template ? TemplateEngine::render($revision->body, $template->fields, $values) : $revision->body;
        $author = DB::table('users')->where('id', $revision->author_id)->value('name');
        $footer = 'Draft '.$draft->id.' revision '.$revision->revision.($template ? ' · format "'.$template->template_title.'" r'.$template->revision : '')
            .' · generated '.now()->timezone(config('workspace.display_timezone'))->format('d M Y H:i').' IST · prepared by '.$author
            .' · Draft for professional use; not certified, filed or registered.'.($draft->kind === 'deed' ? ' No title verification, stamp duty or registration performed.' : '');
        if ($template?->is_sample) {
            $watermark = trim(($watermark ? $watermark.' · ' : '').'SYNTHETIC SAMPLE FORMAT');
        }

        return ['title' => $revision->title, 'html' => $html, 'footer' => $footer, 'watermark' => $watermark];
    }

    private static function pdf(string $bytes, string $name)
    {
        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'"', 'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer']);
    }

    public function preview(Request $request, int $practice, int $id, int $revision)
    {
        [, $draft] = $this->draft($request, $practice, $id);
        $record = $this->revision($draft, $revision);
        $result = PdfRenderer::render(self::document($draft, $record, 'PREVIEW'));
        Audit::record($request->user()->id, 'draft.previewed', 'draft', $id);

        return self::pdf($result['bytes'], 'preview-'.$id.'-r'.$revision.'.pdf')->header('X-Page-Count', (string) $result['pages']);
    }

    /** PL-03: how many pages the canonical layout gives this exact revision, before anything is finalised. */
    public function pages(Request $request, int $practice, int $id, int $revision)
    {
        [$member, $draft] = $this->draft($request, $practice, $id);
        $record = $this->revision($draft, $revision);
        $result = PdfRenderer::render(self::document($draft, $record, 'PREVIEW'));

        return view('platform::draft-pages', ['practice' => $practice, 'member' => $member, 'draft' => $draft, 'revision' => $record, 'pages' => $result['pages'], 'base' => "/practices/$practice/drafts/$id"]);
    }

    // ---- review / confirmation ---------------------------------------------

    public function review(Request $request, int $practice, int $id, int $revision)
    {
        [, $draft] = $this->draft($request, $practice, $id, true);
        $record = $this->revision($draft, $revision);
        $data = $request->validate(['note' => 'nullable|string|max:2000', 'confirm_review' => 'accepted']);
        abort_unless($request->user()->account_type === 'lawyer', 403);
        DB::table('draft_confirmations')->insertOrIgnore(['draft_revision_id' => $record->id, 'kind' => 'lawyer_review', 'user_id' => $request->user()->id,
            'content_digest' => $record->content_digest, 'note' => $data['note'] ?? null, 'ip_address' => $request->ip(), 'created_at' => now()]);
        Audit::record($request->user()->id, 'draft.lawyer_reviewed', 'draft', $id);

        return back()->with('status', "Lawyer review recorded for revision $revision only.");
    }

    public function requestConfirmation(Request $request, int $practice, int $id, int $revision)
    {
        [$member, $draft] = $this->draft($request, $practice, $id, true);
        Access::require($member, 'share');
        $record = $this->revision($draft, $revision);
        abort_unless($revision === $draft->current_revision, 409, 'Request confirmation of the current revision.');
        abort_unless($draft->legal_case_id, 422);
        $client = DB::table('practice_clients')->join('legal_cases', 'legal_cases.practice_client_id', '=', 'practice_clients.id')->where('legal_cases.id', $draft->legal_case_id)->first(['practice_clients.*']);
        abort_unless($client && $client->portal_user_id && $client->linked_at, 409, 'The case Client must have a confirmed linked account.');
        $request->validate(['confirm_recipient' => 'accepted']);
        abort_if(DB::table('confirmation_requests')->where(['draft_revision_id' => $record->id, 'status' => 'pending'])->exists(), 409, 'A confirmation request is already pending.');
        $rid = DB::table('confirmation_requests')->insertGetId(['draft_revision_id' => $record->id, 'client_user_id' => $client->portal_user_id, 'requested_by' => $request->user()->id,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'draft.client_confirmation_requested', 'confirmation_request', $rid);
        Notices::send($client->portal_user_id, 'confirmation.request.'.$rid, 'A practice asked you to review and confirm document details.', '/shared-with-me');

        return back()->with('status', 'The linked Client can now review this exact revision and confirm or decline it.');
    }

    public function clientPreview(Request $request, int $id)
    {
        $req = DB::table('confirmation_requests')->where(['id' => $id, 'client_user_id' => $request->user()->id])->whereIn('status', ['pending', 'confirmed'])->first();
        abort_unless($req, 404);
        $record = DB::table('draft_revisions')->find($req->draft_revision_id);
        $draft = DB::table('drafts')->find($record->draft_id);
        Audit::record($request->user()->id, 'draft.client_previewed', 'confirmation_request', $id);

        return self::pdf(PdfRenderer::render(self::document($draft, $record, 'FOR CLIENT REVIEW'))['bytes'], 'review-'.$id.'.pdf');
    }

    public function clientRespond(Request $request, int $id)
    {
        $data = $request->validate(['decision' => 'required|in:confirmed,declined', 'note' => 'nullable|string|max:2000', 'confirm_details' => 'required_if:decision,confirmed|accepted_if:decision,confirmed']);
        $req = DB::transaction(function () use ($request, $id, $data) {
            $req = DB::table('confirmation_requests')->where(['id' => $id, 'client_user_id' => $request->user()->id])->lockForUpdate()->first();
            abort_unless($req, 404);
            abort_unless($req->status === 'pending', 409, 'This request is no longer awaiting your response (the document may have changed).');
            $record = DB::table('draft_revisions')->find($req->draft_revision_id);
            DB::table('confirmation_requests')->where('id', $id)->update(['status' => $data['decision'], 'response_note' => $data['note'] ?? null, 'responded_at' => now(), 'updated_at' => now()]);
            if ($data['decision'] === 'confirmed') {
                DB::table('draft_confirmations')->insertOrIgnore(['draft_revision_id' => $record->id, 'kind' => 'client_confirmation', 'user_id' => $request->user()->id,
                    'content_digest' => $record->content_digest, 'note' => $data['note'] ?? null, 'ip_address' => $request->ip(), 'created_at' => now()]);
            }
            Audit::record($request->user()->id, 'draft.client_'.$data['decision'], 'confirmation_request', $id);

            return $req;
        });
        $draft = DB::table('drafts')->join('draft_revisions', 'draft_revisions.draft_id', '=', 'drafts.id')->where('draft_revisions.id', $req->draft_revision_id)->first(['drafts.id', 'drafts.practice_id']);
        Notices::send($req->requested_by, 'confirmation.response.'.$id, 'A Client responded to a document confirmation request.', "/practices/{$draft->practice_id}/drafts/{$draft->id}");

        return back()->with('status', $data['decision'] === 'confirmed' ? 'Thank you. Your confirmation applies to this exact version only.' : 'Your response was sent to the practice.');
    }

    // ---- signatures ---------------------------------------------------------

    private function placements(Request $request, int $pages): array
    {
        $data = $request->validate(['signature_image_id' => 'required|integer', 'pages' => 'required|string|max:200', 'x' => 'required|numeric', 'y' => 'required|numeric', 'w' => 'required|numeric|min:15|max:120']);
        $selected = trim($data['pages']) === 'all' ? range(1, $pages) : collect(explode(',', $data['pages']))->map(fn ($p) => (int) trim($p))->filter()->unique()->values()->all();
        abort_if(! $selected, 422, 'Select at least one page.');
        $image = DB::table('signature_images')->where(['id' => $data['signature_image_id'], 'user_id' => $request->user()->id])->whereNull('deleted_at')->first();
        abort_unless($image, 404);
        $placements = array_map(fn ($page) => ['page' => $page, 'x' => round((float) $data['x'], 1), 'y' => round((float) $data['y'], 1), 'w' => round((float) $data['w'], 1)], $selected);
        $problems = PdfRenderer::placementProblems($placements, $pages, $image->width, $image->height);
        abort_if($problems, 422, implode(' ', $problems));

        return [$image, $placements];
    }

    public function signPage(Request $request, int $practice, int $id, int $revision)
    {
        [$member, $draft] = $this->draft($request, $practice, $id);
        $record = $this->revision($draft, $revision);
        $pages = PdfRenderer::render(self::document($draft, $record, 'PREVIEW'))['pages'];
        $images = DB::table('signature_images')->where('user_id', $request->user()->id)->whereNull('deleted_at')->orderByDesc('id')->get();

        return view('platform::draft-sign', compact('practice', 'member', 'draft', 'record', 'pages', 'images'));
    }

    public function signPreview(Request $request, int $practice, int $id, int $revision)
    {
        [, $draft] = $this->draft($request, $practice, $id);
        $record = $this->revision($draft, $revision);
        $render = PdfRenderer::render(self::document($draft, $record, null));
        [$image, $placements] = $this->placements($request, $render['pages']);

        return self::pdf(PdfRenderer::stamp($render['bytes'], $image->path, $image->width, $image->height, $placements, 'PREVIEW — NOT CONFIRMED'), 'signature-preview.pdf');
    }

    public function sign(Request $request, int $practice, int $id, int $revision)
    {
        [, $draft] = $this->draft($request, $practice, $id, true);
        $record = $this->revision($draft, $revision);
        $request->validate(['consent' => 'accepted']);
        $pages = PdfRenderer::render(self::document($draft, $record, null))['pages'];
        [$image, $placements] = $this->placements($request, $pages);
        $consent = 'I confirm these placements of my own Signature Image (a visual imprint, not a digital signature) on revision '.$revision.' only.';
        $sid = DB::table('signature_applications')->insertGetId(['draft_revision_id' => $record->id, 'user_id' => $request->user()->id, 'signature_image_id' => $image->id,
            'content_digest' => $record->content_digest, 'placements' => json_encode($placements), 'consent_text' => $consent, 'ip_address' => $request->ip(), 'consented_at' => now()]);
        Audit::record($request->user()->id, 'signature.placement_confirmed', 'signature_application', $sid);

        return redirect("/practices/$practice/drafts/$id?revision=$revision")->with('status', 'Signature placement confirmed for this revision. Editing creates a new unsigned revision.');
    }

    // ---- final output -------------------------------------------------------

    public function finalise(Request $request, int $practice, int $id, int $revision)
    {
        [, $draft] = $this->draft($request, $practice, $id, true); // write => current verified plan entitlement for included exports
        $record = $this->revision($draft, $revision);
        $data = $request->validate(['signature_application_id' => 'nullable|integer']);
        $template = self::template($draft->template_revision_id);
        $values = json_decode($record->values, true) ?: [];
        if ($template) {
            $errors = TemplateEngine::finalProblems($record->body, $template->fields, $values);
            abort_if($errors, 422, 'Complete these details first: '.implode(' ', $errors));
            abort_if($template->is_sample && ! app()->environment(['local', 'testing']), 403, 'Synthetic sample formats cannot produce final output.');
        }
        $document = self::document($draft, $record, null);
        abort_if(TemplateEngine::hasMissing($document['html']), 422, 'The document still contains missing values.');
        if ($draft->kind === 'deed') {
            $kinds = DB::table('draft_confirmations')->where(['draft_revision_id' => $record->id, 'content_digest' => $record->content_digest])->pluck('kind');
            abort_unless($kinds->contains('lawyer_review') && $kinds->contains('client_confirmation'), 409, 'Deeds need a lawyer review and the Client confirmation of this exact revision before final output.');
        }
        $signature = null;
        if ($data['signature_application_id'] ?? null) {
            $signature = DB::table('signature_applications')->where(['id' => $data['signature_application_id'], 'draft_revision_id' => $record->id, 'user_id' => $request->user()->id])->first();
            abort_unless($signature && $signature->content_digest === $record->content_digest, 409, 'That signature confirmation does not belong to this exact revision.');
        }
        $existing = DB::table('draft_outputs')->where(['draft_revision_id' => $record->id, 'kind' => 'final', 'status' => 'ready', 'signature_application_id' => $signature?->id])->first();
        if ($existing) {
            return redirect("/practices/$practice/drafts/$id/outputs/{$existing->id}");
        }
        $render = PdfRenderer::render($document);
        $bytes = $render['bytes'];
        if ($signature) {
            $image = DB::table('signature_images')->find($signature->signature_image_id);
            $bytes = PdfRenderer::stamp($bytes, $image->path, $image->width, $image->height, json_decode($signature->placements, true), $document['watermark']);
        }
        // TX-02: applications are charged per canonical page at the published rate. No published rate, or payments off, means no charge.
        $quote = $draft->kind === 'application' && Payments::enabled() ? Rates::quote('application', (int) $render['pages']) : null;
        if ($quote && $quote['base_minor'] > 0) {
            $paid = DB::table('payment_orders')->where(['purpose' => 'export', 'subject_id' => $record->id, 'practice_id' => $practice, 'status' => 'paid'])->exists();
            if (! $paid) {
                $open = DB::table('payment_orders')->where(['purpose' => 'export', 'subject_id' => $record->id, 'practice_id' => $practice, 'status' => 'created', 'payer_id' => $request->user()->id])->first();
                $order = $open ?: Payments::order('export', $request->user()->id, $practice, $record->id, $quote['base_minor'],
                    $quote + ['title' => $draft->title, 'revision' => $revision, 'return' => "/practices/$practice/drafts/$id?revision=$revision"]);

                return redirect('/payments/'.$order->provider_ref)->with('status', "Export of {$quote['pages']} page(s) is charged per page. Pay to prepare the final PDF.");
            }
        }
        $path = 'drafts/'.$draft->id.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $bytes);
        $oid = DB::table('draft_outputs')->insertGetId(['draft_revision_id' => $record->id, 'kind' => 'final', 'status' => 'ready', 'path' => $path, 'page_count' => $render['pages'],
            'content_digest' => $record->content_digest, 'signature_application_id' => $signature?->id, 'artifact_sha256' => hash('sha256', $bytes),
            'render_profile' => PdfRenderer::PROFILE, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'document.exported', 'draft_output', $oid);

        return redirect("/practices/$practice/drafts/$id?revision=$revision")->with('status', "Final PDF prepared ({$render['pages']} pages). The same file is returned on every later download.");
    }

    private function output(Request $request, int $practice, int $id, int $output): array
    {
        [$member, $draft] = $this->draft($request, $practice, $id);
        $record = DB::table('draft_outputs')->join('draft_revisions', 'draft_revisions.id', '=', 'draft_outputs.draft_revision_id')
            ->where(['draft_outputs.id' => $output, 'draft_revisions.draft_id' => $draft->id, 'draft_outputs.kind' => 'final'])->first(['draft_outputs.*', 'draft_revisions.revision']);
        abort_unless($record, 404);

        return [$member, $draft, $record];
    }

    public function download(Request $request, int $practice, int $id, int $output)
    {
        [, , $record] = $this->output($request, $practice, $id, $output);
        abort_unless(Storage::disk('local')->exists($record->path), 404);
        Audit::record($request->user()->id, 'document.downloaded', 'draft_output', $output);

        return response(Storage::disk('local')->get($record->path), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="draft-'.$id.'-r'.$record->revision.'.pdf"',
            'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff', 'ETag' => '"'.$record->artifact_sha256.'"']);
    }

    public function toCaseFiles(Request $request, int $practice, int $id, int $output)
    {
        [, $draft, $record] = $this->output($request, $practice, $id, $output);
        Access::membership($request->user(), $practice, true);
        abort_unless($draft->legal_case_id, 422, 'Only case drafts can be added to case files.');
        abort_if(DB::table('stored_files')->where(['legal_case_id' => $draft->legal_case_id, 'sha256' => $record->artifact_sha256, 'source' => 'rendered'])->whereNull('deleted_at')->exists(), 409, 'Already in case files.');
        $path = 'files/'.Str::uuid().'.pdf';
        Storage::disk('local')->copy($record->path, $path);
        $fid = DB::table('stored_files')->insertGetId(['owner_id' => $request->user()->id, 'practice_id' => $practice, 'legal_case_id' => $draft->legal_case_id, 'scope' => 'case',
            'source' => 'rendered', 'path' => $path, 'original_name' => 'draft-'.$id.'-r'.$record->revision.'.pdf', 'mime' => 'application/pdf', 'size' => Storage::disk('local')->size($path),
            'sha256' => $record->artifact_sha256, 'scan_status' => 'clean', 'tags' => '["final output"]', 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'file.created_from_final_output', 'stored_file', $fid);

        return back()->with('status', 'Final PDF added to the case files. Share it from the case page if the Client should receive it.');
    }

    public function shareOutputWithClient(Request $request, int $practice, int $id, int $output)
    {
        [$member, $draft, $record] = $this->output($request, $practice, $id, $output);
        Access::membership($request->user(), $practice, true);
        Access::require($member, 'share');
        abort_unless($draft->legal_case_id, 422, 'Only case drafts can be shared with a Client.');
        $request->validate(['confirm_recipient' => 'accepted']);
        $caseRecord = DB::table('legal_cases')->where(['id' => $draft->legal_case_id, 'practice_id' => $practice])->first();
        abort_unless($caseRecord, 404);
        $client = DB::table('practice_clients')->find($caseRecord->practice_client_id);
        abort_unless($client && $client->portal_user_id && $client->linked_at, 409, 'The Client must confirm the account link first.');
        abort_unless(Storage::disk('local')->exists($record->path), 404);

        DB::transaction(function () use ($request, $practice, $id, $draft, $record, $client) {
            $file = DB::table('stored_files')
                ->where(['legal_case_id' => $draft->legal_case_id, 'sha256' => $record->artifact_sha256, 'source' => 'rendered'])
                ->whereNull('deleted_at')
                ->first();
            if (! $file) {
                $path = 'files/'.Str::uuid().'.pdf';
                Storage::disk('local')->copy($record->path, $path);
                $fid = DB::table('stored_files')->insertGetId([
                    'owner_id' => $request->user()->id, 'practice_id' => $practice, 'legal_case_id' => $draft->legal_case_id, 'scope' => 'case',
                    'source' => 'rendered', 'path' => $path, 'original_name' => 'draft-'.$id.'-r'.$record->revision.'.pdf',
                    'mime' => 'application/pdf', 'size' => Storage::disk('local')->size($path),
                    'sha256' => $record->artifact_sha256, 'scan_status' => 'clean', 'tags' => '["final output"]',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                Audit::record($request->user()->id, 'file.created_from_final_output', 'stored_file', $fid);
            } else {
                $fid = $file->id;
            }
            abort_if(DB::table('file_shares')->where(['stored_file_id' => $fid, 'recipient_user_id' => $client->portal_user_id])->whereNull('revoked_at')->exists(), 409, 'Already shared with this Client.');
            $share = DB::table('file_shares')->insertGetId([
                'stored_file_id' => $fid, 'granted_by' => $request->user()->id, 'direction' => 'to_client',
                'recipient_user_id' => $client->portal_user_id, 'legal_case_id' => $draft->legal_case_id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record($request->user()->id, 'file.shared', 'file_share', $share);
            Notices::send($client->portal_user_id, 'file.shared.'.$share, 'A practice shared a document with you.', '/files');
        });

        return back()->with('status', 'Final PDF shared with the confirmed Client.');
    }

    // ---- signature images (any active account, own images only) ------------

    public function signatures(Request $request)
    {
        $images = DB::table('signature_images')->where('user_id', $request->user()->id)->whereNull('deleted_at')->orderByDesc('id')->get();

        return view('platform::signatures', compact('images'));
    }

    public function addSignature(Request $request)
    {
        $request->validate(['signature' => 'required|file|mimes:jpg,jpeg,png|max:8192', 'source' => 'nullable|in:camera,upload']);
        $clean = SignatureImage::clean($request->file('signature')->getRealPath());
        $original = $request->file('signature')->store('signatures/original', 'local');
        $path = 'signatures/'.Str::uuid().'.png';
        Storage::disk('local')->put($path, $clean['png']);
        $id = DB::table('signature_images')->insertGetId(['user_id' => $request->user()->id, 'path' => $path, 'original_path' => $original, 'width' => $clean['width'],
            'height' => $clean['height'], 'source' => $request->input('source', 'upload'), 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'signature.image_saved', 'signature_image', $id);

        return back()->with('status', 'Background removed. Check the transparent preview; retake if the strokes are faint or cut off.');
    }

    public function signatureImage(Request $request, int $id)
    {
        $image = DB::table('signature_images')->where(['id' => $id, 'user_id' => $request->user()->id])->whereNull('deleted_at')->first();
        abort_unless($image, 404);

        return response(Storage::disk('local')->get($image->path), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function deleteSignature(Request $request, int $id)
    {
        abort_unless(DB::table('signature_images')->where(['id' => $id, 'user_id' => $request->user()->id])->whereNull('deleted_at')->update(['deleted_at' => now()]), 404);
        Audit::record($request->user()->id, 'signature.image_removed', 'signature_image', $id);

        return back()->with('status', 'Signature image removed from future use. Documents already signed keep their recorded output.');
    }
}
