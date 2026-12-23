<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Support\Reminders;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

class ProfileCalendarTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function profilePayload(array $extra = []): array
    {
        return [...['display_name' => 'Adv. Test', 'city' => 'Lucknow', 'district' => 'Lucknow', 'languages' => 'Hindi, English', 'legal_areas' => 'Property, Civil',
            'courts' => 'District Court', 'qualifications' => 'LLB', 'experience_years' => 8, 'consultation_modes' => ['online', 'in_person'], 'consultation_fee' => '500'], ...$extra];
    }

    public function test_profile_publishes_only_after_consent_and_admin_review(): void
    {
        $lawyer = $this->approvedLawyer();
        $this->actingAs($lawyer)->post('/profile', $this->profilePayload())->assertRedirect();
        $this->get('/lawyers')->assertOk()->assertDontSee('Adv. Test');
        $this->actingAs($lawyer)->post('/profile/submit', ['revision' => 1])->assertSessionHasErrors('publication_consent');
        $this->actingAs($lawyer)->post('/profile/submit', ['revision' => 1, 'publication_consent' => '1'])->assertRedirect();
        $this->actingAs($lawyer)->post('/profile', $this->profilePayload(['revision' => 1]))->assertConflict();

        $profile = DB::table('lawyer_profiles')->first();
        DB::table('lawyer_profiles')->where('id', $profile->id)->update(['status' => 'published', 'published' => $profile->draft, 'published_revision' => 1, 'city' => 'Lucknow', 'district' => 'Lucknow']);
        $this->get('/lawyers?area=property')->assertOk()->assertSee('Adv. Test')->assertSee('self-declared');
        // Name search is partial and ignores case; it combines with the other filters.
        $this->get('/lawyers?name=adv.+te')->assertOk()->assertSee('Adv. Test');
        $this->get('/lawyers?name=test&area=property')->assertOk()->assertSee('Adv. Test');
        $this->get('/lawyers?name=nobody')->assertOk()->assertDontSee('Adv. Test');
        $this->get('/lawyers/'.$lawyer->public_id)->assertOk()->assertSee('Property');

        // A later edit stays private; the published snapshot remains until reviewed.
        $this->actingAs($lawyer)->post('/profile', $this->profilePayload(['display_name' => 'Renamed', 'revision' => 1]))->assertRedirect();
        $this->get('/lawyers/'.$lawyer->public_id)->assertSee('Adv. Test')->assertDontSee('Renamed');

        $this->actingAs($lawyer)->post('/profile/visibility', ['visible' => 0]);
        $this->get('/lawyers/'.$lawyer->public_id)->assertNotFound();
        $this->actingAs($lawyer)->post('/profile/visibility', ['visible' => 1]);
        DB::table('users')->where('id', $lawyer->id)->update(['account_status' => 'suspended']);
        $this->get('/lawyers/'.$lawyer->public_id)->assertNotFound();
    }

    public function test_portal_label_follows_the_signed_in_account(): void
    {
        $this->get('/lawyers')->assertOk()->assertSee('<small>Lawyer &amp; Client Portal</small>', false);
        $this->actingAs($this->account('client'))->get('/dashboard')->assertOk()
            ->assertSee('<small>Client Portal</small>', false)->assertSee('<span class="topbar-title">Client Portal</span>', false);
        $this->actingAs($this->approvedLawyer())->get('/dashboard')->assertOk()
            ->assertSee('<small>Lawyer Portal</small>', false)->assertSee('<span class="topbar-title">Lawyer Portal</span>', false);
    }

    public function test_unapproved_lawyer_cannot_submit_or_add_availability(): void
    {
        $lawyer = $this->account('lawyer');
        $this->application($lawyer);
        $this->actingAs($lawyer)->post('/profile', $this->profilePayload())->assertRedirect();
        $this->actingAs($lawyer)->post('/profile/submit', ['revision' => 1, 'publication_consent' => '1'])->assertForbidden();
        $this->actingAs($lawyer)->post('/availability', ['date' => now()->addDays(2)->format('Y-m-d'), 'start' => '10:00', 'duration' => 30, 'mode' => 'online', 'fee' => '500'])->assertForbidden();
        $this->actingAs($this->account('client'))->get('/profile')->assertForbidden();
    }

    public function test_overlapping_availability_is_rejected_and_fee_is_snapshotted(): void
    {
        $lawyer = $this->approvedLawyer();
        $date = now()->addDays(3)->format('Y-m-d');
        $this->actingAs($lawyer)->post('/availability', ['date' => $date, 'start' => '10:00', 'duration' => 60, 'mode' => 'online', 'fee' => '500'])->assertRedirect();
        $this->actingAs($lawyer)->post('/availability', ['date' => $date, 'start' => '10:30', 'duration' => 30, 'mode' => 'online', 'fee' => '500'])->assertConflict();
        $this->actingAs($lawyer)->post('/availability', ['date' => $date, 'start' => '11:00', 'duration' => 30, 'mode' => 'phone', 'fee' => '700'])->assertRedirect();
        $this->assertSame(2, DB::table('availability_slots')->count());
        $this->assertSame('04:30:00', substr(DB::table('availability_slots')->orderBy('id')->value('starts_at'), 11), 'IST 10:00 is stored as 04:30 UTC');
        $this->actingAs($lawyer)->post('/profile', $this->profilePayload(['consultation_fee' => '900']));
        $this->assertSame(50000, (int) DB::table('availability_slots')->orderBy('id')->value('fee_minor'));
        $slot = DB::table('availability_slots')->value('id');
        $this->actingAs($this->approvedLawyer())->post("/availability/$slot/cancel")->assertConflict();
        $this->actingAs($lawyer)->post("/availability/$slot/cancel")->assertRedirect();
    }

    public function test_reminders_are_superseded_on_reschedule_and_sent_once(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $junior = $this->member($practice, 'junior_lawyer');
        $case = $this->caseFor($practice, $this->clientRecord($practice), [$owner, $junior]);
        $when = now()->addDays(3)->timezone('Asia/Kolkata')->format('Y-m-d\TH:i');
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/events", ['type' => 'hearing', 'title' => 'First hearing', 'starts_at' => $when])->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/events", ['type' => 'meeting', 'title' => 'Clash', 'starts_at' => $when])->assertConflict();
        $event = DB::table('calendar_events')->value('id');
        $this->assertSame(4, DB::table('scheduled_reminders')->where('status', 'pending')->count());

        $later = now()->addDays(4)->timezone('Asia/Kolkata')->format('Y-m-d\TH:i');
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/events/$event", ['revision' => 1, 'title' => 'Moved', 'starts_at' => $later])->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/events/$event", ['revision' => 1, 'title' => 'Stale', 'starts_at' => $later])->assertConflict();
        $this->assertSame(4, DB::table('scheduled_reminders')->where('status', 'superseded')->count());
        $this->assertSame(4, DB::table('scheduled_reminders')->where(['status' => 'pending', 'event_revision' => 2])->count());

        // Junior loses assignment: their due reminder is skipped, owner's is sent exactly once.
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/assignments", ['user_id' => $junior->id, 'active' => 0]);
        DB::table('scheduled_reminders')->where('status', 'pending')->update(['remind_at' => DB::raw('DATE_SUB(remind_at, INTERVAL 10 DAY)')]);
        $this->assertSame(2, Reminders::dispatchDue());
        $this->assertSame(0, Reminders::dispatchDue());
        $this->assertSame(0, DB::table('platform_notices')->where('user_id', $junior->id)->where('event_key', 'like', 'reminder.%')->count());

        $this->actingAs($owner)->post("/practices/$practice/cases/$case/events/$event/cancel", ['revision' => 2])->assertRedirect();
        $this->assertSame(0, DB::table('scheduled_reminders')->where('status', 'pending')->count());
    }

    public function test_dashboard_lists_and_filters_permitted_hearings(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $junior = $this->member($practice, 'junior_lawyer');
        $case = $this->caseFor($practice, $this->clientRecord($practice), [$owner]);
        foreach (['Past-Matter' => now()->subDays(5), 'Soon-Matter' => now()->addDays(2), 'Later-Matter' => now()->addDays(60)] as $title => $at) {
            DB::table('calendar_events')->insert(['legal_case_id' => $case, 'created_by' => $owner->id, 'type' => 'hearing', 'title' => $title, 'starts_at' => $at, 'venue' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertSee('Soon-Matter')->assertDontSee('Later-Matter')->assertDontSee('Past-Matter')->assertSee('/hearings');
        $this->actingAs($owner)->get('/hearings')->assertOk()->assertSeeInOrder(['Soon-Matter', 'Later-Matter'])->assertDontSee('Past-Matter');
        $this->actingAs($owner)->get('/hearings?when=week')->assertOk()->assertSee('Soon-Matter')->assertDontSee('Later-Matter');
        $this->actingAs($owner)->get('/hearings?when=past')->assertOk()->assertSee('Past-Matter')->assertDontSee('Soon-Matter');
        $this->actingAs($owner)->get('/hearings?q=later-mat')->assertOk()->assertSee('Later-Matter')->assertDontSee('Soon-Matter');
        $this->actingAs($owner)->get('/hearings?q=%25')->assertOk()->assertSee('No hearings match');
        $this->actingAs($owner)->get('/hearings?practice='.($practice + 999))->assertOk()->assertSee('No hearings match');
        // A member who is not assigned to the case sees none of its hearings.
        $this->actingAs($junior)->get('/hearings')->assertOk()->assertSee('No hearings match')->assertDontSee('Soon-Matter');
    }

    public function test_dashboard_and_notifications(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $this->caseFor($practice, $this->clientRecord($practice), [$owner]);
        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertSee('HEARINGS (7 DAYS)');
        DB::table('platform_notices')->insert(['user_id' => $owner->id, 'event_key' => 'x.1', 'title' => 'Hello notice', 'url' => '//evil.example', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($owner)->get('/notifications')->assertOk()->assertSee('Hello notice');
        $id = DB::table('platform_notices')->value('id');
        $this->actingAs($owner)->get("/notifications/$id")->assertRedirect('/notifications');
        $this->actingAs($this->account('client'))->get("/notifications/$id")->assertNotFound();
        $this->actingAs($this->account('client'))->get('/dashboard')->assertOk()->assertSee('DOCUMENTS TO CONFIRM');
    }
}
