<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Notifications\AccountLink;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** PL-05: decisions taken in the Admin panel reach the person affected. */
class PrdAdminAlertsTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    public function test_application_decision_and_account_state_reach_the_person(): void
    {
        Notification::fake();
        $admin = $this->account('admin');
        $lawyer = $this->account('lawyer');
        $application = $this->application($lawyer);
        $this->actingAs($admin)->post("/applications/$application/decision", ['decision' => 'more_information', 'reason' => 'SECRET-REASON', 'revision' => 1]);
        $this->assertSame(['Your lawyer application needs more information. Sign in to see what is missing.'], DB::table('platform_notices')->where('user_id', $lawyer->id)->pluck('title')->all());

        $client = $this->account('client');
        $this->actingAs($admin)->post("/accounts/{$client->id}/state", ['status' => 'suspended', 'previous_status' => 'active', 'reason' => 'INTERNAL-REASON-TEXT']);
        Notification::assertSentTo($client, AccountLink::class, fn (AccountLink $n) => str_contains($n->subject, 'suspended') && ! str_contains($n->text, 'INTERNAL'));
    }
}
