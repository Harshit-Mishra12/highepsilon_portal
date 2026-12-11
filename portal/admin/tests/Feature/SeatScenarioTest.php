<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Support\Entitlements;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

/** Scenario: seat limits stay consistent when an Admin changes the plan while invitations come and go (M2-AC-07 / SA-03). */
class SeatScenarioTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['workspace.admin_plan_assignment' => true]);
    }

    public function test_plan_changes_and_invitations_never_oversell_lawyer_seats(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner, 2);
        $admin = $this->account('admin');
        $term = now()->addMonth();

        // One seat is the owner; invite one lawyer (reserves the last seat), a third is refused.
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'a@example.test', 'role' => 'senior_lawyer'])->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'b@example.test', 'role' => 'junior_lawyer'])->assertConflict();
        $this->assertSame(0, Entitlements::capacity($practice)['available']);

        // The Admin cannot shrink below the committed seats…
        $this->expectsAdminRefusal(fn () => Entitlements::record($admin, $practice, 1, $term, 'REF-1', 'Shrink'));
        // …but can grow the plan, which immediately lets the second invitation through.
        $this->assertSame('upgraded', Entitlements::record($admin, $practice, 3, $term, 'REF-2', 'Grow'));
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'b@example.test', 'role' => 'junior_lawyer'])->assertRedirect();

        // Cancelling an invitation frees its seat, after which the plan may be reduced to match.
        $invitation = DB::table('team_invitations')->where('email', 'a@example.test')->value('id');
        $this->actingAs($owner)->post("/practices/$practice/team/invitations/$invitation/cancel")->assertRedirect();
        $this->assertSame('downgraded', Entitlements::record($admin, $practice, 2, $term, 'REF-3', 'Match usage'));
        $this->assertSame(0, Entitlements::capacity($practice)['available']);
        $this->assertSame(['upgraded', 'downgraded'], DB::table('practice_entitlement_history')->where('practice_id', $practice)->orderBy('id')->pluck('action')->all());
    }

    public function test_an_expired_term_blocks_new_writes_until_a_term_is_recorded(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner, 2);
        DB::table('practice_entitlements')->where('practice_id', $practice)->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($owner)->post("/practices/$practice/clients", ['name' => 'Blocked'])->assertForbidden();

        Entitlements::record($this->account('admin'), $practice, 2, now()->addMonth(), 'REF-RENEW', 'Renewed after verified payment');
        $this->actingAs($owner)->post("/practices/$practice/clients", ['name' => 'Allowed'])->assertRedirect();
    }

    public function test_a_hand_recorded_term_without_the_switch_is_not_trusted(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner, 2);
        Entitlements::record($this->account('admin'), $practice, 2, now()->addMonth(), 'REF-X', 'Recorded');
        DB::table('practice_entitlements')->where('practice_id', $practice)->update(['source' => 'admin_recorded']);
        config(['workspace.admin_plan_assignment' => false]);
        $this->actingAs($owner)->post("/practices/$practice/clients", ['name' => 'Refused'])->assertForbidden();
    }

    private function expectsAdminRefusal(callable $call): void
    {
        try {
            $call();
            $this->fail('The change should have been refused.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }
}
