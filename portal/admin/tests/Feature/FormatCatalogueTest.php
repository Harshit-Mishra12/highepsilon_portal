<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Console\SeedSampleTemplates;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** SA-02: supplied format inventory is loaded only as unreviewed drafts, and coverage shows what is really reviewed. */
class FormatCatalogueTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = tempnam(sys_get_temp_dir(), 'fmt');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function entry(int $sample, array $override = []): array
    {
        [$meta, $revision] = SeedSampleTemplates::samples()[$sample];
        unset($meta['is_sample']);

        return array_merge($meta, ['title' => 'Supplied format '.$sample.' '.($override['title'] ?? 'A')], $revision, $override);
    }

    private function load(array $list, array $options = []): PendingCommand
    {
        file_put_contents($this->file, json_encode($list));

        return $this->artisan('platform:import-formats', ['file' => $this->file] + $options);
    }

    public function test_import_adds_unreviewed_drafts_and_never_publishes(): void
    {
        $admin = $this->account('admin');
        $this->load([$this->entry(0), $this->entry(1)], ['--as' => $admin->email])->assertSuccessful();

        $this->assertSame(2, DB::table('document_templates')->where('is_sample', false)->count());
        $this->assertSame(0, DB::table('template_revisions')->where('status', 'published')->count());
        $this->assertSame(0, DB::table('document_templates')->where('is_sample', true)->count());
    }

    public function test_dry_run_changes_nothing_and_needs_no_admin(): void
    {
        $this->load([$this->entry(0)], ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, DB::table('document_templates')->count());
    }

    public function test_import_needs_an_active_admin_owner(): void
    {
        $this->load([$this->entry(0)])->assertFailed();
        $this->load([$this->entry(0)], ['--as' => $this->account('client')->email])->assertFailed();
        $this->assertSame(0, DB::table('document_templates')->count());
    }

    public function test_duplicates_are_skipped_and_invalid_entries_reported(): void
    {
        $admin = $this->account('admin');
        $this->load([$this->entry(0)], ['--as' => $admin->email])->assertSuccessful();
        $this->load([$this->entry(0)], ['--as' => $admin->email])->assertSuccessful()->expectsOutputToContain('1 skipped');
        $this->assertSame(1, DB::table('document_templates')->count());

        $broken = $this->entry(1, ['title' => 'Broken', 'body' => '<p>{{not_declared}}</p>']);
        $this->load([$broken], ['--as' => $admin->email])->assertFailed();
        $missing = $this->entry(1, ['title' => 'Missing']);
        unset($missing['state']);
        $this->load([$missing], ['--as' => $admin->email])->assertFailed();
        $this->assertSame(1, DB::table('document_templates')->count());
    }

    public function test_a_deed_format_cannot_be_offered_to_clients(): void
    {
        $admin = $this->account('admin');
        $deed = $this->entry(2, ['title' => 'Deed', 'audience' => 'both']);
        $this->load([$deed], ['--as' => $admin->email])->assertFailed();
        $this->assertSame(0, DB::table('document_templates')->where('category', 'deed')->count());
        $this->load([$this->entry(2, ['title' => 'Deed ok', 'audience' => 'lawyer'])], ['--as' => $admin->email])->assertSuccessful();
        $this->assertSame(1, DB::table('document_templates')->where('category', 'deed')->count());
    }

    public function test_malformed_files_are_rejected(): void
    {
        file_put_contents($this->file, '{"not":"a list"}');
        $this->artisan('platform:import-formats', ['file' => $this->file, '--dry-run' => true])->assertFailed();
        $this->artisan('platform:import-formats', ['file' => $this->file.'.missing', '--dry-run' => true])->assertFailed();
    }

    public function test_coverage_counts_only_reviewed_published_formats_not_samples(): void
    {
        $admin = $this->account('admin');
        $this->actingAs($admin)->get('/templates')->assertOk()->assertSee('No formats are in the catalogue');
        $this->artisan('platform:seed-sample-templates')->assertSuccessful();
        $this->load([$this->entry(0, ['title' => 'Coverage'])], ['--as' => $admin->email])->assertSuccessful();

        $page = $this->actingAs($admin)->get('/templates');
        $page->assertOk()->assertSee('Catalogue coverage')->assertSee('Uttar Pradesh')->assertSee('SYNTHETIC SAMPLE');
        $row = DB::table('document_templates')->where('is_sample', false)->first();
        $this->assertSame(0, DB::table('template_revisions')->where('document_template_id', $row->id)->where('status', 'published')->count());
    }
}
