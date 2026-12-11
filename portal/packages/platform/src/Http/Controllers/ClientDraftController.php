<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Documents\Html;
use HighEpsilon\Platform\Documents\PdfRenderer;
use HighEpsilon\Platform\Documents\TemplateEngine;
use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Rates;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * CL-03: a Client's own applications. Guided forms use the published client formats; a custom application is free text.
 * These drafts belong to no practice and only their owner can open them. Final PDFs are charged per page (TX-02).
 */
class ClientDraftController extends Controller
{
    private function client(Request $request): int
    {
        abort_unless($request->user()->account_type === 'client', 403, 'This page is for Client accounts.');

        return $request->user()->id;
    }

    private function draft(Request $request, int $id): object
    {
        $draft = DB::table('drafts')->where(['id' => $id, 'owner_id' => $this->client($request), 'kind' => 'application'])->whereNull('practice_id')->first();
        abort_unless($draft, 404);

        return $draft;
    }

    private function revision(object $draft, int $revision): object
    {
        $record = DB::table('draft_revisions')->where(['draft_id' => $draft->id, 'revision' => $revision])->first();
        abort_unless($record, 404);

        return $record;
    }

    /** Published application formats offered to Clients. Deeds and lawsuit formats stay with lawyers. */
    private function formats(): Collection
    {
        return DB::table('template_revisions')->join('document_templates', 'document_templates.id', '=', 'template_revisions.document_template_id')
            ->where(['template_revisions.status' => 'published', 'document_templates.status' => 'active', 'document_templates.category' => 'application'])
            ->whereIn('document_templates.audience', ['client', 'both'])
            ->when(! app()->environment(['local', 'testing']), fn ($q) => $q->where('document_templates.is_sample', false))
            ->select('template_revisions.id', 'template_revisions.revision', 'template_revisions.usage_guidance', 'template_revisions.attachments', 'document_templates.title',
                'document_templates.state', 'document_templates.district', 'document_templates.department', 'document_templates.application_type', 'document_templates.is_sample')
            ->orderBy('document_templates.title')->get()
            ->each(fn ($format) => $format->attachments = json_decode($format->attachments, true) ?: []);
    }

    private function rate(): ?object
    {
        return Payments::enabled() ? Rates::current('application') : null;
    }

    public function index(Request $request)
    {
        $drafts = DB::table('drafts')->where(['owner_id' => $this->client($request), 'kind' => 'application'])->whereNull('practice_id')->orderByDesc('updated_at')->paginate(25);

        return view('platform::my-documents', compact('drafts'));
    }

    public function create(Request $request)
    {
        $this->client($request);
        $filters = $request->validate(['state' => 'nullable|string|max:100', 'department' => 'nullable|string|max:200', 'type' => 'nullable|string|max:200']);
        $all = $this->formats();
        $formats = $all->when($filters['state'] ?? null, fn ($c, $v) => $c->where('state', $v))
            ->when($filters['department'] ?? null, fn ($c, $v) => $c->where('department', $v))
            ->when($filters['type'] ?? null, fn ($c, $v) => $c->where('application_type', $v))->values();
        $options = fn (string $key) => $all->pluck($key)->filter()->unique()->sort()->values()->all();

        return view('platform::my-document-create', ['formats' => $formats, 'filters' => $filters, 'rate' => $this->rate(),
            'states' => $options('state'), 'departments' => $options('department'), 'types' => $options('application_type')]);
    }

    public function store(Request $request)
    {
        $user = $this->client($request);
        $data = $request->validate(['title' => 'required|string|max:200', 'template_revision_id' => 'nullable|integer']);
        $template = null;
        if ($data['template_revision_id'] ?? null) {
            abort_unless($this->formats()->contains('id', (int) $data['template_revision_id']), 422, 'That format is not available.');
            $template = DraftController::template((int) $data['template_revision_id']);
        }
        $values = $template ? TemplateEngine::normalise($template->fields, []) : [];
        $body = $template ? $template->body : '';
        $id = DB::transaction(function () use ($user, $data, $template, $values, $body) {
            $id = DB::table('drafts')->insertGetId(['owner_id' => $user, 'practice_id' => null, 'legal_case_id' => null, 'template_revision_id' => $template?->id,
                'kind' => 'application', 'title' => $data['title'], 'current_revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('draft_revisions')->insert(['draft_id' => $id, 'revision' => 1, 'title' => $data['title'], 'body' => $body, 'values' => json_encode($values, JSON_UNESCAPED_UNICODE),
                'attachment_refs' => '[]', 'author_id' => $user, 'content_digest' => DraftController::digest($data['title'], $body, $values, $template?->id), 'created_at' => now()]);
            Audit::record($user, 'draft.created', 'draft', $id);

            return $id;
        });

        return redirect("/my-documents/$id")->with('status', 'Application started. Fill in the details and save.');
    }

    public function show(Request $request, int $id)
    {
        $draft = $this->draft($request, $id);
        $revision = $this->revision($draft, $draft->current_revision);
        $template = DraftController::template($draft->template_revision_id);
        $values = json_decode($revision->values, true) ?: [];
        $fieldProblems = $template ? TemplateEngine::finalProblems($revision->body, $template->fields, $values) : [];
        $empty = ! $template && trim(strip_tags($revision->body)) === '';

        // The price shown is for exactly the saved revision: pages are counted from the same layout as the final PDF.
        $quote = null;
        $paid = false;
        $pages = null;
        if (! $fieldProblems && ! $empty) {
            $pages = (int) PdfRenderer::render(DraftController::document($draft, $revision, 'PREVIEW'))['pages'];
            $quote = Payments::enabled() ? Rates::quote('application', $pages) : null;
            $paid = $this->paid($revision);
        }
        $outputs = DB::table('draft_outputs')->join('draft_revisions', 'draft_revisions.id', '=', 'draft_outputs.draft_revision_id')
            ->where(['draft_revisions.draft_id' => $draft->id, 'draft_outputs.kind' => 'final'])->orderByDesc('draft_outputs.id')->get(['draft_outputs.*', 'draft_revisions.revision']);

        return view('platform::my-document', ['draft' => $draft, 'revision' => $revision, 'template' => $template, 'values' => $values, 'fieldProblems' => $fieldProblems,
            'empty' => $empty, 'pages' => $pages, 'quote' => $quote, 'tax' => $quote ? Payments::taxFor($quote['base_minor']) : 0, 'paid' => $paid, 'outputs' => $outputs]);
    }

    public function save(Request $request, int $id)
    {
        $draft = $this->draft($request, $id);
        $data = $request->validate(['title' => 'required|string|max:200', 'body' => 'nullable|string|max:400000', 'values' => 'nullable|array',
            'base_revision' => 'required|integer', 'change_key' => 'required|uuid']);
        $template = DraftController::template($draft->template_revision_id);
        // Guided formats keep their approved wording; only a custom application has editable text.
        $body = $template ? $template->body : Html::clean((string) ($data['body'] ?? ''));
        $values = $template ? TemplateEngine::normalise($template->fields, $data['values'] ?? []) : [];
        $saved = DB::transaction(function () use ($request, $draft, $data, $template, $body, $values) {
            $locked = DB::table('drafts')->where('id', $draft->id)->lockForUpdate()->first();
            // A retried submission returns the revision it already created.
            if ($existing = DB::table('draft_revisions')->where(['draft_id' => $draft->id, 'change_key' => $data['change_key']])->value('revision')) {
                return $existing;
            }
            abort_unless($locked->current_revision === (int) $data['base_revision'], 409, 'This application was changed on another screen. Reload the page, then make your edit again.');
            $next = $locked->current_revision + 1;
            DB::table('draft_revisions')->insert(['draft_id' => $draft->id, 'revision' => $next, 'title' => $data['title'], 'body' => $body,
                'values' => json_encode($values, JSON_UNESCAPED_UNICODE), 'attachment_refs' => '[]', 'base_revision' => $locked->current_revision,
                'author_id' => $request->user()->id, 'change_key' => $data['change_key'], 'content_digest' => DraftController::digest($data['title'], $body, $values, $template?->id), 'created_at' => now()]);
            DB::table('drafts')->where('id', $draft->id)->update(['current_revision' => $next, 'title' => $data['title'], 'updated_at' => now()]);
            Audit::record($request->user()->id, 'draft.revised', 'draft', $draft->id);

            return $next;
        });

        return redirect("/my-documents/$id")->with('status', "Saved (version $saved).");
    }

    public function preview(Request $request, int $id, int $revision)
    {
        $draft = $this->draft($request, $id);
        $result = PdfRenderer::render(DraftController::document($draft, $this->revision($draft, $revision), 'PREVIEW'));
        Audit::record($request->user()->id, 'draft.previewed', 'draft', $id);

        return self::pdf($result['bytes'], "preview-$id-r$revision.pdf", false);
    }

    private function paid(object $revision): bool
    {
        return DB::table('payment_orders')->where(['purpose' => 'export', 'subject_id' => $revision->id, 'status' => 'paid'])->whereNull('practice_id')->exists();
    }

    public function finalise(Request $request, int $id, int $revision)
    {
        $draft = $this->draft($request, $id);
        $record = $this->revision($draft, $revision);
        $existing = DB::table('draft_outputs')->where(['draft_revision_id' => $record->id, 'kind' => 'final', 'status' => 'ready'])->first();
        if ($existing) {
            return redirect("/my-documents/$id/outputs/{$existing->id}");
        }
        $template = DraftController::template($draft->template_revision_id);
        if ($template) {
            $errors = TemplateEngine::finalProblems($record->body, $template->fields, json_decode($record->values, true) ?: []);
            abort_if($errors, 422, 'Complete these details first: '.implode(' ', $errors));
            abort_if($template->is_sample && ! app()->environment(['local', 'testing']), 403, 'Synthetic sample formats cannot produce final output.');
        }
        abort_if(! $template && trim(strip_tags($record->body)) === '', 422, 'Write your application first.');
        $document = DraftController::document($draft, $record, null);
        abort_if(TemplateEngine::hasMissing($document['html']), 422, 'The document still contains missing values.');
        $render = PdfRenderer::render($document);

        $quote = Payments::enabled() ? Rates::quote('application', (int) $render['pages']) : null;
        if ($quote && $quote['base_minor'] > 0 && ! $this->paid($record)) {
            $open = DB::table('payment_orders')->where(['purpose' => 'export', 'subject_id' => $record->id, 'status' => 'created', 'payer_id' => $request->user()->id])->first();
            $order = $open ?: Payments::order('export', $request->user()->id, null, $record->id, $quote['base_minor'],
                $quote + ['title' => $draft->title, 'revision' => $revision, 'return' => "/my-documents/$id"]);

            return redirect('/payments/'.$order->provider_ref)->with('status', "Your application is {$quote['pages']} page(s). Pay to prepare the final PDF.");
        }

        $path = 'drafts/'.$draft->id.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $render['bytes']);
        $output = DB::table('draft_outputs')->insertGetId(['draft_revision_id' => $record->id, 'kind' => 'final', 'status' => 'ready', 'path' => $path, 'page_count' => $render['pages'],
            'content_digest' => $record->content_digest, 'artifact_sha256' => hash('sha256', $render['bytes']), 'render_profile' => PdfRenderer::PROFILE,
            'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'document.exported', 'draft_output', $output);

        return redirect("/my-documents/$id")->with('status', "Your final PDF is ready ({$render['pages']} pages). Downloading it again is free.");
    }

    public function download(Request $request, int $id, int $output)
    {
        $draft = $this->draft($request, $id);
        $record = DB::table('draft_outputs')->join('draft_revisions', 'draft_revisions.id', '=', 'draft_outputs.draft_revision_id')
            ->where(['draft_outputs.id' => $output, 'draft_revisions.draft_id' => $draft->id, 'draft_outputs.kind' => 'final'])->first(['draft_outputs.*', 'draft_revisions.revision']);
        abort_unless($record && Storage::disk('local')->exists($record->path), 404);
        Audit::record($request->user()->id, 'document.downloaded', 'draft_output', $output);

        return self::pdf(Storage::disk('local')->get($record->path), "application-$id-r{$record->revision}.pdf", $request->boolean('download'));
    }

    private static function pdf(string $bytes, string $name, bool $download)
    {
        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer']);
    }
}
