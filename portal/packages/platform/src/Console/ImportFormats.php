<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Documents\TemplateEngine;
use HighEpsilon\Platform\Documents\Templates;
use HighEpsilon\Platform\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * SA-02: load a supplied format inventory (JSON list) as draft revisions so every entry still goes through legal review and the
 * normal publish checks. Nothing is published or marked as a sample, and nothing is invented: each entry must carry its own values.
 */
class ImportFormats extends Command
{
    protected $signature = 'platform:import-formats {file : JSON file holding a list of formats} {--as= : Email of the Admin account that owns the import} {--dry-run : Check the file and report, without saving}';

    protected $description = 'Import a supplied format inventory as draft, unreviewed catalogue entries';

    public function handle(): int
    {
        $path = $this->argument('file');
        if (! is_file($path)) {
            $this->error('File not found.');

            return self::FAILURE;
        }
        $list = json_decode((string) file_get_contents($path), true);
        if (! is_array($list) || ! array_is_list($list)) {
            $this->error('The file must contain a JSON list of formats.');

            return self::FAILURE;
        }
        $admin = $this->option('as') ? User::where(['email' => $this->option('as'), 'account_type' => 'admin', 'account_status' => 'active'])->first() : null;
        if (! $admin && ! $this->option('dry-run')) {
            $this->error('Give --as=<active Admin email> so the import has an accountable owner.');

            return self::FAILURE;
        }
        $created = $skipped = $invalid = 0;
        foreach ($list as $i => $entry) {
            $label = '#'.($i + 1).' '.($entry['title'] ?? '(no title)');
            $meta = Validator::make($entry, ['title' => 'required|string|max:200', 'category' => 'required|in:'.implode(',', array_keys(Templates::CATEGORIES)),
                'department' => 'nullable|string|max:150', 'court' => 'nullable|string|max:150', 'application_type' => 'nullable|string|max:150',
                'state' => 'required|string|max:80', 'district' => 'nullable|string|max:80', 'audience' => 'required|in:'.implode(',', array_keys(Templates::AUDIENCES)),
                'deed_type' => 'nullable|required_if:category,deed|string|max:80', 'body' => 'required|string', 'fields' => 'array', 'attachments' => 'array', 'usage_guidance' => 'nullable|string|max:5000',
                'sample_values' => 'array']);
            $problems = $meta->fails() ? $meta->errors()->all() : [];
            if (! $problems && ($entry['category'] ?? '') === 'deed' && ($entry['audience'] ?? '') !== 'lawyer') {
                $problems[] = 'A property deed format is for lawyers only.';
            }
            if (! $problems) {
                $problems = TemplateEngine::schemaProblems((string) $entry['body'], $entry['fields'] ?? []);
            }
            if ($problems) {
                $invalid++;
                $this->warn("$label: ".implode(' ', $problems));

                continue;
            }
            $same = DB::table('document_templates')->where(['title' => $entry['title'], 'category' => $entry['category'], 'state' => $entry['state'], 'district' => $entry['district'] ?? null])->exists();
            if ($same) {
                $skipped++;
                $this->line("$label: already in the catalogue, skipped.");

                continue;
            }
            if (! $this->option('dry-run')) {
                Templates::create($admin->id, collect($entry)->only(['title', 'category', 'department', 'court', 'application_type', 'state', 'district', 'audience', 'deed_type'])->all(),
                    collect($entry)->only(['body', 'fields', 'attachments', 'usage_guidance', 'sample_values'])->all());
            }
            $created++;
            $this->line("$label: ".($this->option('dry-run') ? 'would be added' : 'added').' as an unreviewed draft.');
        }
        $this->info(($this->option('dry-run') ? 'Dry run. ' : '')."$created added, $skipped skipped, $invalid invalid. Nothing was published; each format still needs legal review.");

        return $invalid ? self::FAILURE : self::SUCCESS;
    }
}
