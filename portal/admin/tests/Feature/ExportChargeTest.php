<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Documents\Templates;
use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Support\Rates;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

/** TX-02: application exports are charged per canonical page at the published rate; nothing is charged without a rate. */
class ExportChargeTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        config(['workspace.payments_driver' => 'simulated', 'workspace.simulator_autopay' => false]);
    }

    private function setup_(): array
    {
        $admin = $this->account('admin');
        $id = Templates::create($admin->id, ['title' => 'Reviewed application', 'category' => 'application', 'state' => 'Uttar Pradesh', 'audience' => 'lawyer'],
            ['body' => '<p>To the Registrar: {{name}}</p>', 'fields' => [['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true]]]);
        $revision = DB::table('template_revisions')->where('document_template_id', $id)->value('id');
        Templates::publish($admin->id, $revision, ['reviewer_name' => 'Reviewer', 'review_date' => '2026-12-01', 'review_evidence' => 'Ref 1']);
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $this->actingAs($owner)->post("/practices/$practice/drafts", ['kind' => 'application', 'title' => 'Name change', 'template_revision_id' => $revision])->assertRedirect();
        $draft = DB::table('drafts')->value('id');
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft", ['title' => 'Name change', 'values' => ['name' => 'Asha Rao'], 'base_revision' => 1, 'change_key' => (string) Str::uuid()])->assertRedirect();

        return [$admin, $owner, $practice, $draft];
    }

    public function test_no_published_rate_means_no_charge(): void
    {
        [, $owner, $practice, $draft] = $this->setup_();
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft/revisions/2/finalise")->assertRedirect();
        $this->assertSame(1, DB::table('draft_outputs')->where('kind', 'final')->count());
        $this->assertSame(0, DB::table('payment_orders')->where('purpose', 'export')->count());
    }

    public function test_export_is_quoted_per_page_paid_once_then_released(): void
    {
        [$admin, $owner, $practice, $draft] = $this->setup_();
        DB::table('category_rates')->insert(['category' => 'application', 'rate_minor' => 2500, 'tax_percent' => null, 'effective_from' => '2026-01-01', 'created_by' => $admin->id, 'created_at' => now()]);
        $this->assertSame(2500, Rates::quote('application', 1)['base_minor']);
        $this->assertSame(7500, Rates::quote('application', 3)['base_minor']);

        $res = $this->actingAs($owner)->post("/practices/$practice/drafts/$draft/revisions/2/finalise");
        $res->assertRedirect();
        $this->assertStringContainsString('/payments/', $res->headers->get('Location'));
        $this->assertSame(0, DB::table('draft_outputs')->where('kind', 'final')->count());
        $order = DB::table('payment_orders')->where('purpose', 'export')->first();
        $pages = json_decode($order->snapshot, true)['pages'];
        $this->assertSame($pages * 2500, (int) $order->base_minor);
        $this->assertSame((int) $order->base_minor + Payments::taxFor((int) $order->base_minor), (int) $order->amount_minor);

        // Repeating the click reuses the same open order; unpaid orders never release the file.
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft/revisions/2/finalise")->assertRedirect();
        $this->assertSame(1, DB::table('payment_orders')->where('purpose', 'export')->count());
        $this->assertSame(0, DB::table('draft_outputs')->where('kind', 'final')->count());

        [$payload, $signature] = Payments::simulatedEvent($order, 'success');
        $this->assertSame('applied', Payments::handleEvent($payload, $signature));
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft/revisions/2/finalise")->assertRedirect();
        $this->assertSame(1, DB::table('draft_outputs')->where('kind', 'final')->count());
        $this->assertSame(1, DB::table('payment_orders')->where('purpose', 'export')->where('status', 'paid')->count());
        // A later download of the same file is free.
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft/revisions/2/finalise")->assertRedirect();
        $this->assertSame(1, DB::table('payment_orders')->where('purpose', 'export')->count());
    }

    public function test_failed_payment_does_not_release_the_export(): void
    {
        [$admin, $owner, $practice, $draft] = $this->setup_();
        DB::table('category_rates')->insert(['category' => 'application', 'rate_minor' => 1000, 'effective_from' => '2026-01-01', 'created_by' => $admin->id, 'created_at' => now()]);
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft/revisions/2/finalise");
        $order = DB::table('payment_orders')->where('purpose', 'export')->first();
        [$payload, $signature] = Payments::simulatedEvent($order, 'failure');
        Payments::handleEvent($payload, $signature);
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft/revisions/2/finalise")->assertRedirect();
        $this->assertSame(0, DB::table('draft_outputs')->where('kind', 'final')->count());
    }
}
