<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

/** Multi-seat (Chambers and Firm) practices, matching the manual walkthroughs in docs/testing/TEST-SCENARIOS-PLANS.md. */
class ChambersFirmScenariosTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['workspace.payments_driver' => 'simulated', 'workspace.simulator_autopay' => false]);
    }

    private function owner(): array
    {
        $owner = $this->approvedLawyer();
        $practice = DB::table('practices')->insertGetId(['name' => 'Chambers', 'owner_id' => $owner->id, 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('memberships')->insert(['practice_id' => $practice, 'user_id' => $owner->id, 'role' => 'firm_administrator', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        return [$owner, $practice];
    }

    private function plan(string $name, int $price, int $seats, string $term = 'monthly'): int
    {
        return DB::table('subscription_plans')->insertGetId(['name' => $name, 'term' => $term, 'price_minor' => $price, 'currency' => 'INR', 'lawyer_seats' => $seats, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function buy($owner, int $practice, int $plan, string $outcome = 'success'): object
    {
        $location = $this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $plan])->assertRedirect()->headers->get('Location');
        $ref = basename(parse_url($location, PHP_URL_PATH));
        $this->actingAs($owner)->post("/payments/$ref/simulate", ['outcome' => $outcome])->assertRedirect();

        return DB::table('payment_orders')->where('provider_ref', $ref)->first();
    }

    private function invite($owner, int $practice, $user, string $role)
    {
        return $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => $user->email, 'role' => $role]);
    }

    private function accept($user)
    {
        $id = DB::table('team_invitations')->where('email', $user->email)->orderByDesc('id')->value('id');

        return $this->actingAs($user)->post("/team-invitations/$id/accept");
    }

    private function entitlement(int $practice): ?object
    {
        return DB::table('practice_entitlements')->where('practice_id', $practice)->first();
    }

    public function test_chambers_seats_invitations_and_approval_waiting(): void
    {
        [$owner, $practice] = $this->owner();
        $chambers = $this->plan('Chambers', 249900, 3);
        $solo = $this->plan('Solo', 99900, 1);
        $senior = $this->approvedLawyer();
        $junior = $this->account('lawyer');
        $this->application($junior, 'submitted');
        $extra = $this->approvedLawyer();
        $clerk = $this->account('staff');

        // Nothing can be done before a plan is paid, and a failed payment buys nothing.
        $this->invite($owner, $practice, $senior, 'senior_lawyer')->assertForbidden();
        $this->assertSame('failed', $this->buy($owner, $practice, $chambers, 'failure')->status);
        $this->assertNull($this->entitlement($practice));

        $this->assertSame(294882, (int) $this->buy($owner, $practice, $chambers)->amount_minor);
        $this->invite($owner, $practice, $senior, 'senior_lawyer')->assertRedirect();
        $this->invite($owner, $practice, $junior, 'junior_lawyer')->assertRedirect();
        $this->invite($owner, $practice, $extra, 'junior_lawyer')->assertStatus(409)->assertJsonPath('message', 'No lawyer seats available.');
        $this->invite($owner, $practice, $clerk, 'clerk')->assertRedirect();

        // Pending invitations hold seats, so the one-seat plan is refused.
        $this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $solo])->assertStatus(409);

        $this->accept($senior)->assertRedirect();
        $this->accept($clerk)->assertRedirect();
        $this->accept($junior)->assertRedirect();
        $this->assertSame('awaiting_approval', DB::table('team_invitations')->where('email', $junior->email)->value('status'));
        DB::table('lawyer_applications')->where('user_id', $junior->id)->update(['status' => 'approved']);
        $this->accept($junior)->assertRedirect();
        $this->assertSame(4, DB::table('memberships')->where(['practice_id' => $practice, 'status' => 'active'])->count());

        // Members other than the firm administrator cannot manage the team or billing.
        foreach ([$senior, $junior, $clerk] as $person) {
            $this->actingAs($person)->get("/practices/$practice/team")->assertForbidden();
            $this->actingAs($person)->get("/practices/$practice/billing")->assertForbidden();
        }

        // Deactivating frees a seat; once it is re-used the old member cannot come back.
        $this->actingAs($owner)->post("/practices/$practice/team/members/{$junior->id}", ['status' => 'inactive'])->assertRedirect();
        $this->actingAs($junior)->get("/practices/$practice")->assertStatus(404);
        $this->invite($owner, $practice, $extra, 'junior_lawyer')->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/team/members/{$junior->id}", ['status' => 'active'])->assertStatus(409);
    }

    public function test_case_access_follows_role_and_assignment(): void
    {
        [$owner, $practice] = $this->owner();
        $this->buy($owner, $practice, $this->plan('Chambers', 249900, 3));
        $senior = $this->member($practice, 'senior_lawyer');
        $junior = $this->member($practice, 'junior_lawyer');
        $clerk = $this->member($practice, 'clerk');
        $client = $this->clientRecord($practice);
        $case = $this->caseFor($practice, $client, [$owner]);
        $url = "/practices/$practice/cases/$case";

        foreach ([$senior, $junior, $clerk] as $person) {
            $this->actingAs($person)->get($url)->assertStatus(404);
        }
        $this->actingAs($owner)->post("$url/assignments", ['user_id' => $senior->id, 'active' => 1])->assertRedirect();
        $this->actingAs($senior)->get($url)->assertOk();
        $this->actingAs($senior)->post("$url/assignments", ['user_id' => $junior->id, 'active' => 1])->assertRedirect();
        $this->actingAs($senior)->post("$url/assignments", ['user_id' => $clerk->id, 'active' => 1])->assertRedirect();
        $this->actingAs($junior)->get($url)->assertOk();
        $this->actingAs($clerk)->get($url)->assertOk();

        $this->actingAs($junior)->post("$url/assignments", ['user_id' => $clerk->id, 'active' => 0])->assertForbidden();
        $this->actingAs($senior)->get("$url/fees")->assertOk();
        $this->actingAs($junior)->get("$url/fees")->assertForbidden();
        $this->actingAs($clerk)->get("$url/fees")->assertForbidden();
        $this->actingAs($junior)->get("/practices/$practice/drafts")->assertOk();
        $this->actingAs($clerk)->get("/practices/$practice/drafts")->assertForbidden();
    }

    public function test_firm_upgrade_downgrade_and_expiry(): void
    {
        [$owner, $practice] = $this->owner();
        $chambers = $this->plan('Chambers', 249900, 3);
        $firm = $this->plan('Firm', 2499900, 10, 'yearly');
        $this->buy($owner, $practice, $chambers);
        $chambersEnd = $this->entitlement($practice)->expires_at;

        $this->assertSame(2949882, (int) $this->buy($owner, $practice, $firm)->amount_minor);
        $this->assertSame(10, (int) $this->entitlement($practice)->lawyer_seats);
        $firmEnd = $this->entitlement($practice)->expires_at;
        $this->assertGreaterThan(strtotime($chambersEnd) + 360 * 86400, strtotime($firmEnd));

        foreach (range(1, 3) as $i) {
            $this->member($practice, 'junior_lawyer');
        }
        $this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $chambers])->assertStatus(409);

        // Current behaviour, pending an owner decision on downgrades: fewer seats apply at once and the month is added to the far end date.
        DB::table('memberships')->where(['practice_id' => $practice, 'role' => 'junior_lawyer'])->limit(1)->update(['status' => 'inactive']);
        $this->buy($owner, $practice, $chambers);
        $this->assertSame(3, (int) $this->entitlement($practice)->lawyer_seats);
        $this->assertGreaterThan(strtotime($firmEnd) + 25 * 86400, strtotime($this->entitlement($practice)->expires_at));

        // An expired plan keeps records readable but blocks new work.
        $this->travel(2)->years();
        $this->actingAs($owner)->get("/practices/$practice")->assertOk();
        $this->actingAs($owner)->post("/practices/$practice/clients", ['name' => 'Late'])->assertForbidden();
    }
}
