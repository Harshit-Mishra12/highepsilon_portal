<?php

namespace App\Http\Controllers;

use HighEpsilon\Platform\Documents\Html;
use HighEpsilon\Platform\Documents\PdfRenderer;
use HighEpsilon\Platform\Documents\TemplateEngine;
use HighEpsilon\Platform\Documents\Templates;
use HighEpsilon\Platform\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** SA-04: create, review, publish and retire document formats. Published revisions are immutable; edits create a new revision. */
class TemplateController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['category' => 'nullable|in:'.implode(',', array_keys(Templates::CATEGORIES)), 'status' => 'nullable|in:active,retired']);
        $templates = DB::table('document_templates')->when($data['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->where('status', $data['status'] ?? 'active')->orderBy('category')->orderBy('title')->paginate(30)->withQueryString();
        $latest = DB::table('template_revisions')->whereIn('document_template_id', $templates->pluck('id'))
            ->select('document_template_id', DB::raw('max(revision) as latest'), DB::raw("max(case when status = 'published' then revision end) as published"))
            ->groupBy('document_template_id')->get()->keyBy('document_template_id');

        // SA-02 coverage: what the catalogue holds against what has actually been legally reviewed and published.
        $coverage = DB::table('document_templates')->where('document_templates.status', 'active')
            ->leftJoin('template_revisions as published', fn ($j) => $j->on('published.document_template_id', '=', 'document_templates.id')->where('published.status', 'published'))
            ->select('document_templates.category', 'document_templates.state', DB::raw("coalesce(document_templates.department, '—') as department"),
                DB::raw('count(distinct document_templates.id) as formats'), DB::raw('count(distinct case when published.id is not null and document_templates.is_sample = 0 then document_templates.id end) as reviewed'),
                DB::raw('count(distinct case when document_templates.is_sample = 1 then document_templates.id end) as samples'),
                DB::raw('count(distinct case when published.id is not null and (published.reviewer_name is null or published.review_evidence is null) then document_templates.id end) as missing_evidence'))
            ->groupBy('document_templates.category', 'document_templates.state', DB::raw("coalesce(document_templates.department, '—')"))->orderBy('document_templates.category')->orderBy('document_templates.state')->get();

        return view('templates.index', ['templates' => $templates, 'latest' => $latest, 'filters' => $data, 'samplesAllowed' => Templates::samplesAllowed(), 'coverage' => $coverage]);
    }

    private function meta(Request $request): array
    {
        return $request->validate(['title' => 'required|string|max:200', 'category' => 'required|in:'.implode(',', array_keys(Templates::CATEGORIES)),
            'department' => 'nullable|string|max:150', 'court' => 'nullable|string|max:150', 'application_type' => 'nullable|string|max:150',
            'state' => 'required|string|max:80', 'district' => 'nullable|string|max:80', 'audience' => 'required|in:'.implode(',', array_keys(Templates::AUDIENCES)),
            'deed_type' => 'nullable|required_if:category,deed|string|max:80', 'is_sample' => 'sometimes|boolean']);
    }

    public function store(Request $request)
    {
        $meta = $this->meta($request);
        $id = Templates::create($request->user()->id, $meta, ['body' => '', 'fields' => [], 'attachments' => []]);

        return redirect("/templates/$id")->with('status', 'Template created with an empty draft revision. Add the format body and fields, then publish after legal review.');
    }

    public function show(Request $request, int $id)
    {
        $template = DB::table('document_templates')->where('id', $id)->first();
        abort_unless($template, 404);
        $revisions = DB::table('template_revisions')->where('document_template_id', $id)->orderByDesc('revision')->get();
        $selected = $revisions->firstWhere('revision', (int) $request->query('revision')) ?? $revisions->first();
        $problems = $selected ? TemplateEngine::schemaProblems($selected->body, json_decode($selected->fields, true) ?: []) : [];
        $usage = DB::table('drafts')->whereIn('template_revision_id', $revisions->pluck('id'))->count();

        return view('templates.show', ['template' => $template, 'revisions' => $revisions, 'selected' => $selected, 'problems' => $problems, 'usage' => $usage,
            'samplesAllowed' => Templates::samplesAllowed()]);
    }

    public function updateMeta(Request $request, int $id)
    {
        $template = DB::table('document_templates')->where('id', $id)->first();
        abort_unless($template, 404);
        $meta = $this->meta($request);
        unset($meta['is_sample']); // the sample label cannot be removed or added after creation
        DB::table('document_templates')->where('id', $id)->update($meta + ['updated_at' => now()]);
        Audit::record($request->user()->id, 'template.metadata_changed', 'document_template', $id);

        return back()->with('status', 'Template details saved.');
    }

    private function decodeJson(Request $request, string $key, bool $list): array
    {
        $raw = trim((string) $request->input($key, ''));
        if ($raw === '') {
            return [];
        }
        $value = json_decode($raw, true);
        if (! is_array($value) || ($list && ! array_is_list($value))) {
            throw ValidationException::withMessages([$key => 'This must be valid JSON '.($list ? '(a list).' : '(an object).')]);
        }

        return $value;
    }

    public function saveRevision(Request $request, int $id, int $revision)
    {
        $record = DB::table('template_revisions')->where(['document_template_id' => $id, 'revision' => $revision])->first();
        abort_unless($record, 404);
        abort_unless($record->status === 'draft', 409, 'Published or retired revisions cannot be edited. Create a new revision.');
        $request->validate(['body' => 'nullable|string|max:200000', 'usage_guidance' => 'nullable|string|max:5000', 'attachments' => 'nullable|string|max:5000']);
        $fields = $this->decodeJson($request, 'fields', true);
        $sample = $this->decodeJson($request, 'sample_values', false);
        $attachments = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $request->input('attachments', '')))));
        DB::table('template_revisions')->where('id', $record->id)->update(['body' => Html::clean((string) $request->input('body', '')),
            'fields' => json_encode($fields, JSON_UNESCAPED_UNICODE), 'sample_values' => json_encode($sample ?: new \stdClass, JSON_UNESCAPED_UNICODE),
            'attachments' => json_encode($attachments, JSON_UNESCAPED_UNICODE), 'usage_guidance' => $request->input('usage_guidance'), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'template.revision_saved', 'template_revision', $record->id);

        return redirect("/templates/$id?revision=$revision")->with('status', 'Draft revision saved. It is not available to Lawyers until published.');
    }

    public function newRevision(Request $request, int $id)
    {
        $template = DB::table('document_templates')->where('id', $id)->first();
        abort_unless($template && $template->status === 'active', 404);
        $number = DB::transaction(function () use ($request, $id) {
            DB::table('document_templates')->where('id', $id)->lockForUpdate()->first();
            abort_if(DB::table('template_revisions')->where(['document_template_id' => $id, 'status' => 'draft'])->exists(), 409, 'A draft revision already exists.');
            $latest = DB::table('template_revisions')->where('document_template_id', $id)->orderByDesc('revision')->first();
            $number = ($latest->revision ?? 0) + 1;
            Templates::insertRevision($id, $number, $request->user()->id, ['body' => $latest->body ?? '', 'fields' => json_decode($latest->fields ?? '[]', true),
                'attachments' => json_decode($latest->attachments ?? '[]', true), 'usage_guidance' => $latest->usage_guidance ?? null,
                'sample_values' => json_decode($latest->sample_values ?? '{}', true)]);

            return $number;
        });
        Audit::record($request->user()->id, 'template.revision_created', 'document_template', $id);

        return redirect("/templates/$id?revision=$number")->with('status', "Revision $number created from the latest revision.");
    }

    public function preview(Request $request, int $id, int $revision)
    {
        $template = DB::table('document_templates')->where('id', $id)->first();
        $record = DB::table('template_revisions')->where(['document_template_id' => $id, 'revision' => $revision])->first();
        abort_unless($template && $record, 404);
        $fields = json_decode($record->fields, true) ?: [];
        abort_if(TemplateEngine::schemaProblems($record->body, $fields), 422, 'Fix the format problems before previewing.');
        $values = TemplateEngine::normalise($fields, json_decode($record->sample_values ?? '{}', true) ?: []);
        $result = PdfRenderer::render(['title' => $template->title, 'html' => TemplateEngine::render($record->body, $fields, $values),
            'footer' => 'Format preview · template '.$id.' revision '.$revision.' · '.$record->status.' · sample values only',
            'watermark' => $template->is_sample ? 'FORMAT PREVIEW · SYNTHETIC SAMPLE FORMAT' : 'FORMAT PREVIEW']);

        return response($result['bytes'], 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="format-'.$id.'-r'.$revision.'.pdf"',
            'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function publish(Request $request, int $id, int $revision)
    {
        $record = DB::table('template_revisions')->where(['document_template_id' => $id, 'revision' => $revision])->first();
        abort_unless($record, 404);
        $review = $request->validate(['reviewer_name' => 'nullable|string|max:150', 'review_date' => 'nullable|date|before_or_equal:today', 'review_evidence' => 'nullable|string|max:5000',
            'confirm_publish' => 'accepted']);
        if ($problems = Templates::publish($request->user()->id, $record->id, $review)) {
            return back()->withErrors(['publish' => implode(' ', $problems)])->withInput();
        }

        return redirect("/templates/$id?revision=$revision")->with('status', 'Revision published. New drafts use it; existing drafts keep their own revision.');
    }

    public function retireRevision(Request $request, int $id, int $revision)
    {
        $updated = DB::table('template_revisions')->where(['document_template_id' => $id, 'revision' => $revision, 'status' => 'published'])
            ->update(['status' => 'retired', 'retired_at' => now(), 'updated_at' => now()]);
        abort_unless($updated, 409, 'Only a published revision can be retired.');
        Audit::record($request->user()->id, 'template.revision_retired', 'document_template', $id);

        return back()->with('status', 'Revision retired. It is no longer offered for new drafts; existing drafts keep it.');
    }

    public function retire(Request $request, int $id)
    {
        $request->validate(['confirm_retire' => 'accepted']);
        abort_unless(DB::table('document_templates')->where(['id' => $id, 'status' => 'active'])->update(['status' => 'retired', 'updated_at' => now()]), 404);
        Audit::record($request->user()->id, 'template.retired', 'document_template', $id);

        return redirect('/templates')->with('status', 'Template retired. Existing drafts keep their format revision.');
    }
}
