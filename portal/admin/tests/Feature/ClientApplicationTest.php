<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Documents\Templates;
use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

/** CL-03: a Client picks a published application format, fills it in, previews, pays per page and downloads. */
class ClientApplicationTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        config(['workspace.payments_driver' => 'simulated', 'workspace.simulator_autopay' => false]);
    }

    private function format(object $admin, string $title, string $category, string $audience): int
    {
        $id = Templates::create($admin->id, ['title' => $title, 'category' => $category, 'state' => 'Uttar Pradesh', 'department' => 'Police', 'audience' => $audience],
            ['body' => '<p>To the officer: {{name}}</p>', 'fields' => [['key' => 'name', 'label' => 'Your name', 'type' => 'text', 'required' => true]]]);
        $revision = DB::table('template_revisions')->where('document_template_id', $id)->value('id');
        Templates::publish($admin->id, $revision, ['reviewer_name' => 'Reviewer', 'review_date' => '2026-12-01', 'review_evidence' => 'Ref 1']);

        return $revision;
    }

    private function save(object $user, int $draft, int $base, array $input)
    {
        return $this->actingAs($user)->post("/my-documents/$draft", ['title' => 'My complaint', 'base_revision' => $base, 'change_key' => (string) Str::uuid(), ...$input]);
    }

    public function test_client_fills_a_format_pays_and_downloads(): void
    {
        $admin = $this->account('admin');
        $revision = $this->format($admin, 'Client complaint', 'application', 'both');
        DB::table('category_rates')->insert(['category' => 'application', 'rate_minor' => 2500, 'effective_from' => '2026-01-01', 'created_by' => $admin->id, 'created_at' => now()]);
        $client = $this->account('client');

        $this->actingAs($client)->get('/my-documents/create')->assertOk()->assertSee('Client complaint')->assertSee('per page');
        $this->actingAs($client)->post('/my-documents', ['title' => 'My complaint', 'template_revision_id' => $revision])->assertRedirect();
        $draft = DB::table('drafts')->value('id');
        $this->assertNull(DB::table('drafts')->value('practice_id'));

        // Incomplete applications cannot be finalised or charged.
        $this->actingAs($client)->get("/my-documents/$draft")->assertOk()->assertSee('Still needed before the final PDF');
        $this->actingAs($client)->post("/my-documents/$draft/revisions/1/finalise")->assertStatus(422);
        $this->assertSame(0, DB::table('payment_orders')->count());

        $this->save($client, $draft, 1, ['values' => ['name' => 'Asha Rao']])->assertRedirect();
        $this->actingAs($client)->get("/my-documents/$draft")->assertOk()->assertSee('Rate per page')->assertSee('Pay and finalise');
        $this->actingAs($client)->get("/my-documents/$draft/revisions/2/preview")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $res = $this->actingAs($client)->post("/my-documents/$draft/revisions/2/finalise");
        $res->assertRedirect();
        $this->assertStringContainsString('/payments/', $res->headers->get('Location'));
        $this->assertSame(0, DB::table('draft_outputs')->count());
        $order = DB::table('payment_orders')->first();
        $this->actingAs($client)->get('/payments/'.$order->provider_ref)->assertOk()->assertSee('Pay INR');
        [$payload, $signature] = Payments::simulatedEvent($order, 'success');
        $this->assertSame('applied', Payments::handleEvent($payload, $signature));

        $this->actingAs($client)->post("/my-documents/$draft/revisions/2/finalise")->assertRedirect();
        $output = DB::table('draft_outputs')->value('id');
        $this->actingAs($client)->get("/my-documents/$draft/outputs/$output")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(1, DB::table('payment_orders')->count());

        // A changed version is priced again; the paid file stays available.
        $this->save($client, $draft, 2, ['values' => ['name' => 'Asha R. Rao']])->assertRedirect();
        $this->assertStringContainsString('/payments/', $this->actingAs($client)->post("/my-documents/$draft/revisions/3/finalise")->headers->get('Location'));
        $this->actingAs($client)->get("/my-documents/$draft/outputs/$output")->assertOk();
    }

    public function test_client_can_write_a_blank_application_without_a_rate(): void
    {
        $client = $this->account('client');
        $this->actingAs($client)->post('/my-documents', ['title' => 'Own words'])->assertRedirect();
        $draft = DB::table('drafts')->value('id');
        $this->actingAs($client)->post("/my-documents/$draft/revisions/1/finalise")->assertStatus(422);
        $this->save($client, $draft, 1, ['body' => '<p>Please look into this.</p><script>alert(1)</script>'])->assertRedirect();
        $this->assertStringNotContainsString('script', DB::table('draft_revisions')->where('revision', 2)->value('body'));
        $this->actingAs($client)->post("/my-documents/$draft/revisions/2/finalise")->assertRedirect();
        $this->assertSame(1, DB::table('draft_outputs')->count());
        // A stale screen never overwrites a newer version.
        $this->save($client, $draft, 1, ['body' => '<p>Old tab</p>'])->assertStatus(409);
    }

    public function test_clients_only_see_client_formats_and_their_own_documents(): void
    {
        $admin = $this->account('admin');
        $deed = $this->format($admin, 'Lawyer only deed', 'deed', 'lawyer');
        $lawyerOnly = $this->format($admin, 'Lawyer only application', 'application', 'lawyer');
        $client = $this->account('client');
        $other = $this->account('client');

        $this->actingAs($client)->get('/my-documents/create')->assertOk()->assertDontSee('Lawyer only deed')->assertDontSee('Lawyer only application');
        foreach ([$deed, $lawyerOnly] as $revision) {
            $this->actingAs($client)->post('/my-documents', ['title' => 'x', 'template_revision_id' => $revision])->assertStatus(422);
        }
        $this->actingAs($client)->post('/my-documents', ['title' => 'Private'])->assertRedirect();
        $draft = DB::table('drafts')->value('id');
        $this->actingAs($other)->get("/my-documents/$draft")->assertNotFound();
        $this->actingAs($other)->get("/my-documents/$draft/revisions/1/preview")->assertNotFound();
        $this->save($other, $draft, 1, ['body' => 'x'])->assertNotFound();
        $this->actingAs($other)->get('/my-documents')->assertOk()->assertDontSee('Private');
        $this->actingAs($this->approvedLawyer())->get('/my-documents')->assertForbidden();
    }
}
