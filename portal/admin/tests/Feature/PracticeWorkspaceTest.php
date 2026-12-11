<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

class PracticeWorkspaceTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_practice_creation_requires_approved_credentials_and_writes_require_verified_plan(): void
    {
        $pending = $this->account('lawyer');
        $this->application($pending);
        $this->actingAs($pending)->post('/practices', ['name' => 'Pending'])->assertForbidden();

        $lawyer = $this->approvedLawyer();
        $this->actingAs($lawyer)->post('/practices', ['name' => 'Mine'])->assertRedirect();
        $practice = DB::table('practices')->where('owner_id', $lawyer->id)->value('id');
        $this->actingAs($lawyer)->post("/practices/$practice/clients", ['name' => 'Internal'])->assertForbidden();
        $this->actingAs($lawyer)->post('/practices', ['name' => 'Second'])->assertConflict();
    }

    public function test_lawyer_invitations_reserve_seats_and_staff_do_not(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner, 2);
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'senior@example.test', 'role' => 'senior_lawyer'])->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'junior@example.test', 'role' => 'junior_lawyer'])->assertConflict();
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'clerk@example.test', 'role' => 'clerk'])->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'senior@example.test', 'role' => 'senior_lawyer'])->assertConflict();

        $invitation = DB::table('team_invitations')->where('email', 'senior@example.test')->value('id');
        $this->actingAs($owner)->post("/practices/$practice/team/invitations/$invitation/cancel")->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'junior@example.test', 'role' => 'junior_lawyer'])->assertRedirect();
    }

    public function test_team_page_data_carries_seat_counts_for_the_mobile_screen(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner, 2);
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'senior@example.test', 'role' => 'senior_lawyer'])->assertRedirect();
        $page = $this->actingAs($owner)->getJson("/practices/$practice/team")->assertOk();
        $page->assertJsonPath('view', 'platform::team')->assertJsonPath('data.v.seats.v.used', 1)->assertJsonPath('data.v.seats.v.reserved', 1)->assertJsonPath('data.v.seats.v.capacity', 2);
    }

    public function test_unapproved_junior_cannot_become_member_by_accepting(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $junior = $this->account('lawyer');
        $this->application($junior);
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => $junior->email, 'role' => 'junior_lawyer']);
        $invitation = DB::table('team_invitations')->value('id');

        $this->actingAs($junior)->post("/team-invitations/$invitation/accept")->assertRedirect();
        $this->assertSame('awaiting_approval', DB::table('team_invitations')->value('status'));
        $this->assertDatabaseMissing('memberships', ['user_id' => $junior->id]);

        DB::table('lawyer_applications')->where('user_id', $junior->id)->update(['status' => 'approved']);
        $this->actingAs($junior)->post("/team-invitations/$invitation/accept")->assertRedirect();
        $this->assertDatabaseHas('memberships', ['user_id' => $junior->id, 'role' => 'junior_lawyer', 'status' => 'active']);
    }

    public function test_role_label_cannot_bypass_account_type(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $staff = $this->account('staff');
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => $staff->email, 'role' => 'senior_lawyer']);
        $invitation = DB::table('team_invitations')->value('id');
        $this->actingAs($staff)->post("/team-invitations/$invitation/accept")->assertForbidden();
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'x@example.test', 'role' => 'firm_administrator'])->assertSessionHasErrors('role');
    }

    public function test_clerk_and_accountant_financial_boundaries(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $clerk = $this->member($practice, 'clerk');
        $accountant = $this->member($practice, 'accountant');
        $grantedAccountant = $this->member($practice, 'accountant', ['fees']);
        $case = $this->caseFor($practice, $this->clientRecord($practice), [$clerk, $accountant, $grantedAccountant]);

        $this->actingAs($clerk)->get("/practices/$practice/cases/$case/fees")->assertForbidden();
        $this->actingAs($clerk)->post("/practices/$practice/cases/$case/fees", ['kind' => 'receipt', 'amount' => '10', 'description' => 'x', 'entry_date' => '2026-12-01'])->assertForbidden();
        $this->actingAs($accountant)->get("/practices/$practice/cases/$case/fees")->assertForbidden();
        $this->actingAs($grantedAccountant)->get("/practices/$practice/cases/$case/fees")->assertOk();
        $this->actingAs($clerk)->get("/practices/$practice/team")->assertForbidden();
    }

    public function test_cross_practice_and_unassigned_access_is_denied(): void
    {
        $ownerA = $this->approvedLawyer();
        $practiceA = $this->practiceFor($ownerA);
        $caseA = $this->caseFor($practiceA, $this->clientRecord($practiceA), [$ownerA]);
        $ownerB = $this->approvedLawyer();
        $practiceB = $this->practiceFor($ownerB);
        $junior = $this->member($practiceA, 'junior_lawyer');

        $this->actingAs($ownerB)->get("/practices/$practiceA/cases/$caseA")->assertNotFound();
        $this->actingAs($ownerB)->get("/practices/$practiceB/cases/$caseA")->assertNotFound();
        $this->actingAs($junior)->get("/practices/$practiceA/cases/$caseA")->assertNotFound();

        DB::table('case_assignments')->insert(['legal_case_id' => $caseA, 'user_id' => $junior->id, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($junior)->get("/practices/$practiceA/cases/$caseA")->assertOk()->assertSee('PRIVATE-NOTE-TEXT');
        $this->actingAs($ownerA)->post("/practices/$practiceA/cases/$caseA/assignments", ['user_id' => $junior->id, 'active' => 0])->assertRedirect();
        $this->actingAs($junior)->get("/practices/$practiceA/cases/$caseA")->assertNotFound();
    }

    public function test_clerk_does_not_see_private_notes(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $clerk = $this->member($practice, 'clerk');
        $case = $this->caseFor($practice, $this->clientRecord($practice), [$clerk]);
        $this->actingAs($clerk)->get("/practices/$practice/cases/$case")->assertOk()->assertDontSee('PRIVATE-NOTE-TEXT');
    }

    public function test_client_linking_requires_confirmation_and_shares_are_selective(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $client = $this->account('client');
        $other = $this->account('client');
        $record = $this->clientRecord($practice);
        $case = $this->caseFor($practice, $record, [$owner]);

        $this->actingAs($owner)->post("/practices/$practice/clients/$record/link", ['client_id' => 'CLI-NOPE', 'confirm_recipient' => '1'])->assertStatus(422);
        $this->actingAs($owner)->post("/practices/$practice/clients/$record/link", ['client_id' => $client->public_id, 'confirm_recipient' => '1'])->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/updates", ['title' => 'Early', 'body' => 'x', 'confirm_recipient' => '1'])->assertConflict();
        $this->actingAs($other)->post("/client-links/$record/confirm")->assertNotFound();
        $this->actingAs($client)->post("/client-links/$record/confirm")->assertRedirect();

        $this->actingAs($owner)->post("/practices/$practice/cases/$case/updates", ['title' => 'Hearing moved', 'body' => 'SELECTED-TEXT', 'confirm_recipient' => '1'])->assertRedirect();
        $this->actingAs($client)->get('/shared-with-me')->assertOk()->assertSee('SELECTED-TEXT')->assertDontSee('PRIVATE-NOTE-TEXT');
        $this->actingAs($other)->get('/shared-with-me')->assertOk()->assertDontSee('SELECTED-TEXT');
        $this->actingAs($client)->get("/practices/$practice/cases/$case")->assertNotFound();

        $update = DB::table('case_updates')->value('id');
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/updates/$update/revoke")->assertRedirect();
        $this->actingAs($client)->get('/shared-with-me')->assertDontSee('SELECTED-TEXT');
    }

    public function test_manual_fees_are_labelled_and_stale_case_revisions_conflict(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $case = $this->caseFor($practice, $this->clientRecord($practice), [$owner]);
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/fees", ['kind' => 'charge', 'amount' => '1500.50', 'description' => 'Drafting', 'entry_date' => '2026-12-01'])->assertRedirect();
        $this->assertDatabaseHas('case_fee_entries', ['legal_case_id' => $case, 'amount_minor' => 150050, 'source' => 'manual']);

        $payload = ['revision' => 1, 'practice_client_id' => DB::table('legal_cases')->value('practice_client_id'), 'reference' => 'NEW-REF', 'title' => 'T', 'case_type' => 'Civil',
            'court' => 'C', 'parties' => 'P', 'status' => 'active'];
        $this->actingAs($owner)->post("/practices/$practice/cases/$case", $payload)->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/cases/$case", $payload)->assertConflict();
    }

    public function test_case_data_exposes_permissions_and_events_can_be_scheduled_moved_and_cancelled(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner, 2);
        $clerk = $this->member($practice, 'clerk');
        $case = $this->caseFor($practice, $this->clientRecord($practice), [$owner, $clerk]);
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/events", ['type' => 'hearing', 'title' => 'Hearing', 'starts_at' => '2026-12-20 10:30', 'venue' => 'Court 4'])->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/events", ['type' => 'hearing', 'title' => 'Clash', 'starts_at' => '2026-12-20 10:30'])->assertConflict();
        $event = DB::table('calendar_events')->value('id');
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/events/$event", ['revision' => 1, 'title' => 'Hearing', 'starts_at' => '2026-12-21 11:00'])->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/events/$event/cancel", ['revision' => 2])->assertRedirect();
        $this->assertNotNull(DB::table('calendar_events')->where('id', $event)->value('cancelled_at'));
        $this->actingAs($owner)->getJson("/practices/$practice/cases/$case")->assertOk()->assertJsonPath('data.v.perms.v.fees', true)->assertJsonPath('data.v.perms.v.legal', true);
        $this->actingAs($clerk)->getJson("/practices/$practice/cases/$case")->assertOk()->assertJsonPath('data.v.perms.v.fees', false)->assertJsonPath('data.v.perms.v.legal', false);
    }

    public function test_deactivation_removes_assignments_and_reactivation_checks_capacity(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner, 2);
        $senior = $this->member($practice, 'senior_lawyer');
        $case = $this->caseFor($practice, $this->clientRecord($practice), [$senior]);
        $this->actingAs($owner)->post("/practices/$practice/team/members/{$senior->id}", ['status' => 'inactive'])->assertRedirect();
        $this->assertDatabaseHas('case_assignments', ['legal_case_id' => $case, 'user_id' => $senior->id, 'active' => false]);
        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'next@example.test', 'role' => 'junior_lawyer'])->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/team/members/{$senior->id}", ['status' => 'active'])->assertConflict();
        $this->actingAs($owner)->post("/practices/$practice/team/members/{$owner->id}", ['status' => 'inactive'])->assertConflict();
    }

    public function test_workspace_pages_render_for_owner(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $case = $this->caseFor($practice, $this->clientRecord($practice), [$owner]);
        foreach (['/practices', "/practices/$practice", "/practices/$practice/cases", "/practices/$practice/clients", "/practices/$practice/calendar",
            "/practices/$practice/team", "/practices/$practice/cases/$case", "/practices/$practice/cases/$case/fees"] as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
        }
    }
}
