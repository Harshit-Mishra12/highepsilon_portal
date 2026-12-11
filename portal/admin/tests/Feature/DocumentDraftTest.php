<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Console\SeedSampleTemplates;
use HighEpsilon\Platform\Documents\Html;
use HighEpsilon\Platform\Documents\TemplateEngine;
use HighEpsilon\Platform\Documents\Templates;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

class DocumentDraftTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
    }

    /** Publishes the synthetic samples and returns the published revision id for a category. */
    private function sample(string $category): int
    {
        $this->account('admin');
        $this->artisan('platform:seed-sample-templates')->assertSuccessful();

        return (int) DB::table('template_revisions')->join('document_templates', 'document_templates.id', '=', 'template_revisions.document_template_id')
            ->where(['document_templates.category' => $category, 'template_revisions.status' => 'published'])->value('template_revisions.id');
    }

    private function deedSetup(): array
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $client = $this->account('client');
        $record = $this->clientRecord($practice, $client);
        $case = $this->caseFor($practice, $record, [$owner]);
        $template = $this->sample('deed');
        $this->actingAs($owner)->post("/practices/$practice/drafts", ['kind' => 'deed', 'title' => 'Sale deed', 'legal_case_id' => $case, 'template_revision_id' => $template])->assertRedirect();
        $draft = DB::table('drafts')->value('id');

        return [$owner, $practice, $client, $case, $draft];
    }

    private function completeValues(): array
    {
        $values = SeedSampleTemplates::samples()[2][1]['sample_values'];

        return $values;
    }

    private function save(object $user, int $practice, int $draft, int $base, array $values, ?string $key = null)
    {
        return $this->actingAs($user)->post("/practices/$practice/drafts/$draft", ['title' => 'Sale deed', 'values' => $values, 'base_revision' => $base,
            'change_key' => $key ?? (string) Str::uuid(), 'private_notes' => 'INTERNAL-ONLY-NOTE']);
    }

    public function test_engine_validates_formats_escapes_values_and_marks_missing(): void
    {
        $fields = [['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
            ['key' => 'rows', 'label' => 'Rows', 'type' => 'repeat', 'min' => 2, 'fields' => [['key' => 'item', 'label' => 'Item', 'type' => 'text']]]];
        $this->assertSame([], TemplateEngine::schemaProblems('<p>{{name}}</p>{{#rows}}{{@number}} {{item}}{{/rows}}', $fields));
        $this->assertNotEmpty(TemplateEngine::schemaProblems('<p>{{unknown}}</p>', $fields));
        $this->assertNotEmpty(TemplateEngine::schemaProblems('{{#rows}}{{other}}{{/rows}}', $fields));
        $html = TemplateEngine::render('<p>{{name}}</p>{{#rows}}<p>{{@number}}. {{item}}</p>{{/rows}}', $fields, ['name' => '<script>x</script>', 'rows' => [['item' => 'A']]]);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('1. A', $html);
        $this->assertTrue(TemplateEngine::hasMissing(TemplateEngine::render('<p>{{name}}</p>', $fields, [])));
        $this->assertArrayHasKey('rows', TemplateEngine::valueErrors($fields, ['name' => 'X', 'rows' => [['item' => 'A']]]));
        $this->assertSame('<p>ok</p><p>x</p>', Html::clean('<p onclick="a()">ok</p><script>bad()</script><div>x</div>'));
    }

    public function test_real_formats_need_recorded_review_and_published_revisions_are_immutable(): void
    {
        $admin = $this->account('admin');
        $id = Templates::create($admin->id, ['title' => 'Reviewed format', 'category' => 'application', 'state' => 'Uttar Pradesh', 'audience' => 'lawyer'],
            ['body' => '<p>{{name}}</p>', 'fields' => [['key' => 'name', 'label' => 'Name', 'type' => 'text']]]);
        $revision = DB::table('template_revisions')->where('document_template_id', $id)->value('id');
        $this->assertNotEmpty(Templates::publish($admin->id, $revision, []));
        $this->assertSame('draft', DB::table('template_revisions')->where('id', $revision)->value('status'));
        $this->assertSame([], Templates::publish($admin->id, $revision, ['reviewer_name' => 'Reviewer', 'review_date' => '2026-12-01', 'review_evidence' => 'Approval ref 1']));
        $this->assertNotEmpty(Templates::publish($admin->id, $revision, ['reviewer_name' => 'Reviewer', 'review_date' => '2026-12-01', 'review_evidence' => 'Again']));
    }

    public function test_case_values_are_copied_revisions_are_idempotent_and_stale_saves_conflict(): void
    {
        [$owner, $practice, , $case, $draft] = $this->deedSetup();
        $values = $this->completeValues();
        $key = (string) Str::uuid();
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft")->assertOk()->assertSee('The final PDF cannot be produced yet');
        $this->save($owner, $practice, $draft, 1, $values, $key)->assertRedirect();
        $this->save($owner, $practice, $draft, 1, $values, $key)->assertRedirect();
        $this->assertSame(2, DB::table('draft_revisions')->where('draft_id', $draft)->count());
        $this->save($owner, $practice, $draft, 1, $values)->assertStatus(409)->assertSee('changed');
        $this->assertSame(2, DB::table('drafts')->where('id', $draft)->value('current_revision'));
        // Deed text is fixed by the approved format even if a body is posted.
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft", ['title' => 'Sale deed', 'values' => $values, 'base_revision' => 2,
            'change_key' => (string) Str::uuid(), 'body' => '<p>REWRITTEN</p>'])->assertRedirect();
        $this->assertStringNotContainsString('REWRITTEN', DB::table('draft_revisions')->where(['draft_id' => $draft, 'revision' => 3])->value('body'));
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft")->assertOk()->assertSee('SYNTHETIC')->assertDontSee('The final PDF cannot be produced yet');
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft/revisions/3/preview")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_drafts_are_isolated_from_other_practices_and_clients(): void
    {
        [, $practice, $client, , $draft] = $this->deedSetup();
        $other = $this->approvedLawyer();
        $this->practiceFor($other);
        $this->actingAs($other)->get("/practices/$practice/drafts/$draft")->assertNotFound();
        $this->actingAs($client)->get("/practices/$practice/drafts/$draft")->assertNotFound();
        $outsider = $this->member($practice, 'lawyer');
        $this->actingAs($outsider)->get("/practices/$practice/drafts/$draft")->assertNotFound();
    }

    public function test_deed_final_output_needs_review_and_client_confirmation_of_the_exact_revision(): void
    {
        [$owner, $practice, $client, , $draft] = $this->deedSetup();
        $this->save($owner, $practice, $draft, 1, $this->completeValues())->assertRedirect();
        $base = "/practices/$practice/drafts/$draft/revisions/2";
        $this->actingAs($owner)->post("$base/finalise")->assertStatus(409);
        // The page says what the deed is still waiting for.
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft")->assertSee('Before the final PDF it still needs')->assertSee('Your lawyer review:')->assertSee('Client’s confirmation:');
        $this->actingAs($owner)->post("$base/review", ['confirm_review' => '1'])->assertRedirect();
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft")->assertDontSee('Your lawyer review:')->assertSee('Client’s confirmation:');
        $this->actingAs($owner)->post("$base/request-confirmation", ['confirm_recipient' => '1'])->assertRedirect();
        $request = DB::table('confirmation_requests')->value('id');
        $this->actingAs($client)->get('/shared-with-me')->assertOk()->assertSee('Documents to review');
        $this->actingAs($client)->get("/confirmations/$request/preview")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->account('client'))->get("/confirmations/$request/preview")->assertNotFound();

        // A new revision supersedes the pending request: the Client cannot confirm stale text.
        $this->save($owner, $practice, $draft, 2, $this->completeValues())->assertRedirect();
        $this->assertSame('superseded', DB::table('confirmation_requests')->value('status'));
        $this->actingAs($client)->post("/confirmations/$request", ['decision' => 'confirmed', 'confirm_details' => '1'])->assertStatus(409);

        $base = "/practices/$practice/drafts/$draft/revisions/3";
        $this->actingAs($owner)->post("$base/review", ['confirm_review' => '1']);
        $this->actingAs($owner)->post("$base/request-confirmation", ['confirm_recipient' => '1']);
        $request = DB::table('confirmation_requests')->where('status', 'pending')->value('id');
        $this->actingAs($client)->post("/confirmations/$request", ['decision' => 'confirmed'])->assertSessionHasErrors('confirm_details');
        $this->actingAs($client)->post("/confirmations/$request", ['decision' => 'confirmed', 'confirm_details' => '1'])->assertRedirect();
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft")->assertDontSee('Before the final PDF it still needs');
        $this->actingAs($owner)->post("$base/finalise")->assertRedirect();
        $output = DB::table('draft_outputs')->first();
        $this->assertSame('final', $output->kind);
        $this->actingAs($owner)->post("$base/finalise")->assertRedirect("/practices/$practice/drafts/$draft/outputs/{$output->id}");
        $this->assertSame(1, DB::table('draft_outputs')->count());
        $pdf = $this->actingAs($owner)->get("/practices/$practice/drafts/$draft/outputs/{$output->id}")->assertOk();
        $this->assertSame($output->artifact_sha256, hash('sha256', $pdf->getContent()));
        $this->assertStringNotContainsString('INTERNAL-ONLY-NOTE', $pdf->getContent());
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft/outputs/{$output->id}/case-file")->assertRedirect();
        $this->assertDatabaseHas('stored_files', ['source' => 'rendered', 'scan_status' => 'clean', 'sha256' => $output->artifact_sha256]);
        $this->assertDatabaseHas('audit_events', ['action' => 'document.exported']);
    }

    public function test_every_gap_that_stops_the_final_pdf_is_named_next_to_its_field(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $template = $this->sample('lawsuit');
        $case = $this->caseFor($practice, $this->clientRecord($practice), [$owner]);
        $this->actingAs($owner)->post("/practices/$practice/drafts", ['kind' => 'lawsuit', 'title' => 'Suit', 'legal_case_id' => $case, 'template_revision_id' => $template]);
        $url = "/practices/$practice/drafts/".DB::table('drafts')->value('id');
        $body = DB::table('draft_revisions')->value('body');
        $values = SeedSampleTemplates::samples()[0][1]['sample_values'];
        $save = fn (int $base, array $values, string $body) => $this->actingAs($owner)->post($url, ['title' => 'Suit', 'values' => $values, 'body' => $body,
            'base_revision' => $base, 'change_key' => (string) Str::uuid()])->assertRedirect();

        // Optional fields still block the PDF when the text uses them, and each one is named at the top and on its field.
        $save(1, [...$values, 'place' => '', 'date' => ''], $body);
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('Still needed (2)')
            ->assertSee('href="#f-place"', false)->assertSee('href="#f-date"', false)
            ->assertSee('<span class="field-problem">Place is empty, but the document text uses it.</span>', false)
            ->assertSee('<span class="field-problem">Date is empty, but the document text uses it.</span>', false);
        $this->actingAs($owner)->post("$url/revisions/2/finalise")->assertStatus(422)
            ->assertJsonPath('message', 'Complete these details first: Place is empty, but the document text uses it. Date is empty, but the document text uses it.');

        // A blank required field, and a placeholder typed into the text that no field matches.
        $save(2, [...$values, 'court' => ''], $body.'<p>{{witness}}</p>');
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('Still needed (2)')
            ->assertSee('<span class="field-problem">Court is required.</span>', false)
            ->assertSee('The document text contains {{witness}}, which is not one of the fields.');
        $this->actingAs($owner)->post("$url/revisions/3/finalise")->assertStatus(422);
        $this->assertSame(0, DB::table('draft_outputs')->count());

        // Once everything is filled the warnings go away and the PDF is produced.
        $save(3, $values, $body);
        $this->actingAs($owner)->get($url)->assertOk()->assertDontSee('cannot be produced yet')->assertDontSee('class="field-problem"', false);
        $this->actingAs($owner)->post("$url/revisions/4/finalise")->assertRedirect();
        $this->assertSame(1, DB::table('draft_outputs')->count());
    }

    public function test_gaps_inside_a_repeating_group_name_the_row(): void
    {
        $fields = [['key' => 'rows', 'label' => 'Rows', 'type' => 'repeat', 'fields' => [['key' => 'item', 'label' => 'Item', 'type' => 'text'], ['key' => 'qty', 'label' => 'Quantity', 'type' => 'text']]]];
        $body = '{{#rows}}{{item}} {{qty}}{{/rows}}';
        $this->assertSame(['rows.1.qty' => 'Rows #2 — Quantity is empty, but the document text uses it.'],
            TemplateEngine::finalProblems($body, $fields, ['rows' => [['item' => 'A', 'qty' => '1'], ['item' => 'B', 'qty' => '']]]));
        $this->assertSame(['rows' => 'Rows is empty, but the document text uses it.'], TemplateEngine::finalProblems($body, $fields, ['rows' => []]));
        $this->assertSame([], TemplateEngine::finalProblems($body, $fields, ['rows' => [['item' => 'A', 'qty' => '1']]]));
    }

    public function test_signature_image_placement_is_bound_to_revision_and_page_bounds(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $template = $this->sample('lawsuit');
        $case = $this->caseFor($practice, $this->clientRecord($practice), [$owner]);
        $this->actingAs($owner)->post("/practices/$practice/drafts", ['kind' => 'lawsuit', 'title' => 'Suit', 'legal_case_id' => $case, 'template_revision_id' => $template]);
        $draft = DB::table('drafts')->value('id');
        $copied = json_decode(DB::table('draft_revisions')->value('values'), true);
        $this->assertSame(['District Court', 'Test matter', 'A vs B'], [$copied['court'], $copied['case_title'], $copied['parties']]);
        $values = SeedSampleTemplates::samples()[0][1]['sample_values'];
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft", ['title' => 'Suit', 'values' => $values, 'body' => DB::table('draft_revisions')->value('body'),
            'base_revision' => 1, 'change_key' => (string) Str::uuid()])->assertRedirect();

        $image = imagecreatetruecolor(400, 150);
        imagefill($image, 0, 0, imagecolorallocate($image, 250, 250, 250));
        imagesetthickness($image, 6);
        imageline($image, 30, 100, 370, 40, imagecolorallocate($image, 10, 10, 60));
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        $this->actingAs($owner)->post('/signatures', ['signature' => UploadedFile::fake()->createWithContent('sig.png', $png)])->assertRedirect();
        $sig = DB::table('signature_images')->first();
        $this->actingAs($this->account('lawyer'))->get("/signatures/{$sig->id}/image")->assertNotFound();

        $base = "/practices/$practice/drafts/$draft/revisions/2";
        $this->actingAs($owner)->post("$base/sign", ['signature_image_id' => $sig->id, 'pages' => 'all', 'x' => 190, 'y' => 250, 'w' => 60, 'consent' => '1'])->assertStatus(422);
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft")->assertOk()->assertSee('Place my Signature Image on this revision')->assertDontSee('Your signature is placed');
        $this->actingAs($owner)->post("$base/sign", ['signature_image_id' => $sig->id, 'pages' => 'all', 'x' => 140, 'y' => 250, 'w' => 45, 'consent' => '1'])->assertRedirect();
        $application = DB::table('signature_applications')->value('id');
        // A confirmed placement is announced and already selected for the final PDF; unsigned stays available.
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft")->assertOk()->assertSee('Your signature is placed on page')->assertSee('Change where my signature goes')
            ->assertSee('<option value="'.$application.'" selected>With my signature on page', false)->assertSee('<option value="">Without signature image</option>', false);
        $this->actingAs($owner)->post("$base/sign", ['signature_image_id' => $sig->id, 'pages' => '1', 'x' => 130, 'y' => 240, 'w' => 45, 'consent' => '1'])->assertRedirect();
        $latest = DB::table('signature_applications')->max('id');
        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft")->assertSee('<option value="'.$latest.'" selected>', false)->assertDontSee('<option value="'.$application.'" selected>', false);
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft/revisions/1/finalise", ['signature_application_id' => $application])->assertStatus(422);
        $this->actingAs($owner)->post("$base/finalise", ['signature_application_id' => $application])->assertRedirect();
        $this->assertSame($application, DB::table('draft_outputs')->value('signature_application_id'));
    }
}
