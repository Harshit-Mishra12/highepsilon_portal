<?php

namespace HighEpsilon\Platform\Documents;

use HighEpsilon\Platform\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * SA-04 template governance. Only published revisions are offered to Lawyers; published revisions are immutable.
 * Synthetic samples are allowed only in local/testing, are watermarked and never count as legally reviewed.
 */
final class Templates
{
    public const CATEGORIES = ['application' => 'Application', 'lawsuit' => 'Lawsuit / case draft', 'deed' => 'Property deed'];

    public const AUDIENCES = ['lawyer' => 'Lawyers', 'client' => 'Clients', 'both' => 'Lawyers and Clients'];

    public static function samplesAllowed(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    public static function create(int $actor, array $meta, array $revision): int
    {
        abort_if(! empty($meta['is_sample']) && ! self::samplesAllowed(), 422, 'Synthetic sample formats are only allowed in local or test environments.');

        return DB::transaction(function () use ($actor, $meta, $revision) {
            $id = DB::table('document_templates')->insertGetId([
                'title' => $meta['title'], 'category' => $meta['category'], 'department' => $meta['department'] ?? null, 'court' => $meta['court'] ?? null,
                'application_type' => $meta['application_type'] ?? null, 'state' => $meta['state'], 'district' => $meta['district'] ?? null,
                'audience' => $meta['audience'], 'deed_type' => $meta['deed_type'] ?? null, 'is_sample' => ! empty($meta['is_sample']), 'status' => 'active',
                'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            self::insertRevision($id, 1, $actor, $revision);
            Audit::record($actor, 'template.created', 'document_template', $id);

            return $id;
        });
    }

    public static function insertRevision(int $template, int $number, int $actor, array $data): int
    {
        return DB::table('template_revisions')->insertGetId(['document_template_id' => $template, 'revision' => $number,
            'body' => Html::clean((string) ($data['body'] ?? '')), 'fields' => json_encode($data['fields'] ?? [], JSON_UNESCAPED_UNICODE),
            'attachments' => json_encode(array_values($data['attachments'] ?? []), JSON_UNESCAPED_UNICODE), 'usage_guidance' => $data['usage_guidance'] ?? null,
            'sample_values' => json_encode($data['sample_values'] ?? new \stdClass, JSON_UNESCAPED_UNICODE), 'status' => 'draft',
            'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<string> */
    public static function publishProblems(object $template, object $revision, array $review): array
    {
        $problems = TemplateEngine::schemaProblems($revision->body, json_decode($revision->fields, true) ?: []);
        if ($revision->status !== 'draft') {
            $problems[] = 'Only a draft revision can be published.';
        }
        if ($template->status !== 'active') {
            $problems[] = 'The template is retired.';
        }
        if (trim(strip_tags($revision->body)) === '') {
            $problems[] = 'The format body is empty.';
        }
        if ($template->is_sample) {
            if (! self::samplesAllowed()) {
                $problems[] = 'Synthetic samples cannot be published in this environment.';
            }
        } else {
            foreach (['reviewer_name' => 'reviewer name', 'review_date' => 'review date', 'review_evidence' => 'review evidence'] as $key => $label) {
                if (trim((string) ($review[$key] ?? '')) === '') {
                    $problems[] = "A legal review $label is required before publication.";
                }
            }
        }

        return $problems;
    }

    /** Publishes one draft revision and retires the template's previous published revision (existing drafts keep their own revision). */
    public static function publish(int $actor, int $revisionId, array $review): array
    {
        return DB::transaction(function () use ($actor, $revisionId, $review) {
            $revision = DB::table('template_revisions')->where('id', $revisionId)->lockForUpdate()->first();
            abort_unless($revision, 404);
            $template = DB::table('document_templates')->where('id', $revision->document_template_id)->lockForUpdate()->first();
            if ($problems = self::publishProblems($template, $revision, $review)) {
                return $problems;
            }
            DB::table('template_revisions')->where(['document_template_id' => $template->id, 'status' => 'published'])->update(['status' => 'retired', 'retired_at' => now(), 'updated_at' => now()]);
            DB::table('template_revisions')->where('id', $revisionId)->update($template->is_sample
                ? ['status' => 'published', 'reviewer_name' => null, 'review_date' => null, 'review_evidence' => 'SYNTHETIC SAMPLE — not legally reviewed; for local demonstration only.',
                    'published_at' => now(), 'published_by' => $actor, 'updated_at' => now()]
                : ['status' => 'published', 'reviewer_name' => $review['reviewer_name'], 'review_date' => $review['review_date'], 'review_evidence' => $review['review_evidence'],
                    'published_at' => now(), 'published_by' => $actor, 'updated_at' => now()]);
            Audit::record($actor, 'template.published', 'template_revision', $revisionId);

            return [];
        });
    }
}
