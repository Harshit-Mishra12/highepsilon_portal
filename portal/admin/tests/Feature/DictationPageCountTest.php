<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use OmEpsilon\Platform\Testing\FoundationFixtures;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

/** PL-03: anonymous dictation outcome reports, the dictation consent control and the PDF page-count check. */
class DictationPageCountTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
    }

    private function draftFor($owner, int $practice): int
    {
        $this->account('admin');
        $this->artisan('platform:seed-sample-templates')->assertSuccessful();
        $template = (int) DB::table('template_revisions')->join('document_templates', 'document_templates.id', '=', 'template_revisions.document_template_id')
            ->where(['document_templates.category' => 'lawsuit', 'template_revisions.status' => 'published'])->value('template_revisions.id');
        $this->actingAs($owner)->post("/practices/$practice/drafts", ['kind' => 'lawsuit', 'title' => 'Plaint', 'template_revision_id' => $template])->assertRedirect();

        return (int) DB::table('drafts')->value('id');
    }

    public function test_reports_store_only_outcome_language_mode_browser_and_platform(): void
    {
        $user = $this->account('lawyer');
        $this->actingAs($user)->postJson('/api/v1/dictation/report', ['outcome' => 'inserted', 'language' => 'hi-IN', 'mode' => 'hinglish'],
            ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36'])->assertOk();
        $row = (array) DB::table('dictation_reports')->first();
        $this->assertSame(['inserted', 'hi-IN', 'hinglish', 'Chrome', 'Android'], [$row['outcome'], $row['language'], $row['mode'], $row['browser'], $row['platform']]);
        $this->assertSame(['id', 'outcome', 'language', 'mode', 'browser', 'platform', 'created_at'], array_keys($row));
    }

    public function test_reports_reject_unknown_values_and_need_sign_in(): void
    {
        $this->postJson('/api/v1/dictation/report', ['outcome' => 'inserted', 'language' => 'en-IN', 'mode' => 'normal'])->assertUnauthorized();
        $this->actingAs($this->account('lawyer'));
        $this->postJson('/api/v1/dictation/report', ['outcome' => 'transcript text', 'language' => 'en-IN', 'mode' => 'normal'])->assertStatus(422);
        $this->postJson('/api/v1/dictation/report', ['outcome' => 'inserted', 'language' => 'fr-FR', 'mode' => 'normal'])->assertStatus(422);
        $this->postJson('/api/v1/dictation/report', ['outcome' => 'inserted', 'language' => 'en-IN'])->assertStatus(422);
        $this->assertSame(0, DB::table('dictation_reports')->count());
    }

    public function test_every_documented_failure_outcome_is_accepted(): void
    {
        $this->actingAs($this->account('lawyer'));
        foreach (\OmEpsilon\Platform\Http\Controllers\DictationController::OUTCOMES as $outcome) {
            $this->postJson('/api/v1/dictation/report', ['outcome' => $outcome, 'language' => 'en-IN', 'mode' => 'normal'])->assertOk();
        }
        $this->assertSame(count(\OmEpsilon\Platform\Http\Controllers\DictationController::OUTCOMES), DB::table('dictation_reports')->count());
    }

    public function test_editor_asks_for_dictation_consent_and_offers_a_page_count(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $draft = $this->draftFor($owner, $practice);
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft")->assertOk()->assertSee('dictation-consent', false)->assertSee('Check page count');
    }

    public function test_page_count_is_shown_to_the_practice_and_isolated_from_others(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $draft = $this->draftFor($owner, $practice);
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft/revisions/1/pages")->assertOk()->assertSee('Page count')->assertSee('PAGES (A4)');
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft/revisions/99/pages")->assertNotFound();

        $outsider = $this->approvedLawyer();
        $this->practiceFor($outsider);
        $this->actingAs($outsider)->get("/practices/$practice/drafts/$draft/revisions/1/pages")->assertStatus(404);
        $this->actingAs($this->account('client'))->get("/practices/$practice/drafts/$draft/revisions/1/pages")->assertStatus(404);
    }
}
