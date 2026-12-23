<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

class UserRequestsVerificationTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
        Notification::fake();
    }

    public function test_lawyer_phone_is_hidden_publicly_and_shown_only_after_paid_consultation(): void
    {
        $lawyer = $this->approvedLawyer();
        $client = $this->account('client');
        $published = [
            'display_name' => 'Adv. Privacy Test',
            'city' => 'Delhi',
            'district' => 'Central',
            'legal_areas' => ['Civil'],
            'courts' => ['High Court'],
            'languages' => ['English', 'Hindi'],
            'qualifications' => 'LLB',
            'experience_years' => 8,
            'consultation_modes' => ['online'],
            'consultation_fee_minor' => 50000,
            'practice_summary' => 'Summary',
            'public_phone' => '98765 43210',
            'office_address' => 'Chamber 12',
        ];
        DB::table('lawyer_profiles')->updateOrInsert(
            ['user_id' => $lawyer->id],
            ['draft' => '{}', 'published' => json_encode($published), 'visible' => true, 'status' => 'published', 'consented_at' => now(), 'created_at' => now(), 'updated_at' => now()]
        );

        // Public directory and profile must NOT expose the lawyer's phone number.
        $this->get('/lawyers')->assertOk()->assertDontSee('98765 43210');
        $this->get('/lawyers/'.$lawyer->public_id)->assertOk()
            ->assertSee('Adv. Privacy Test')
            ->assertDontSee('98765 43210')
            ->assertDontSee('wa.me/');

        // Unpaid booking must NOT expose the lawyer's phone number.
        $slot1 = DB::table('availability_slots')->insertGetId([
            'user_id' => $lawyer->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(),
            'mode' => 'online', 'fee_minor' => 50000, 'status' => 'reserved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('bookings')->insert([
            'availability_slot_id' => $slot1, 'client_id' => $client->id, 'lawyer_id' => $lawyer->id,
            'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(), 'mode' => 'online',
            'fee_minor' => 50000, 'tax_minor' => 0, 'platform_fee_minor' => 0, 'lawyer_net_minor' => 50000,
            'terms' => '{}', 'status' => 'pending_payment', 'reservation_expires_at' => now()->addHour(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($client)->get('/bookings')->assertOk()->assertDontSee('98765 43210')->assertDontSee('wa.me/');

        // Paid/confirmed booking DOES show the lawyer's phone number to the client.
        DB::table('bookings')->where('availability_slot_id', $slot1)->update(['status' => 'confirmed']);
        $this->actingAs($client)->get('/bookings')->assertOk()
            ->assertSee('98765 43210')
            ->assertSee('wa.me/919876543210');
    }

    public function test_dictation_pages_include_hindi_keyboard_and_targetable_title(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $this->actingAs($owner)->post("/practices/$practice/drafts", ['kind' => 'custom', 'title' => 'Draft Title'])->assertRedirect();
        $draft = DB::table('drafts')->value('id');

        $this->actingAs($owner)->get("/practices/$practice/drafts/$draft")->assertOk()
            ->assertSee('hindi-kb-toggle', false)
            ->assertSee('hindi-kb', false)
            ->assertSee('name="title" value="Draft Title" required maxlength="200" data-dictation-target', false);

        $client = $this->account('client');
        $this->actingAs($client)->post('/my-documents', ['title' => 'Client Doc'])->assertRedirect();
        $doc = DB::table('drafts')->where('owner_id', $client->id)->value('id');

        $this->actingAs($client)->get("/my-documents/$doc")->assertOk()
            ->assertSee('hindi-kb-toggle', false)
            ->assertSee('hindi-kb', false)
            ->assertSee('name="title" value="Client Doc" required maxlength="200" data-dictation-target', false);
    }

    public function test_lawyer_can_share_final_output_pdf_directly_with_client_and_client_sees_it_in_inbox(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $client = $this->account('client');
        $case = $this->caseFor($practice, $this->clientRecord($practice, $client), [$owner]);

        $this->actingAs($owner)->post("/practices/$practice/drafts", [
            'kind' => 'custom', 'title' => 'Bail Application', 'legal_case_id' => $case,
        ])->assertRedirect();
        $draft = DB::table('drafts')->value('id');

        // Save body and produce final PDF.
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft", [
            'title' => 'Bail Application', 'body' => '<p>Application body</p>',
            'base_revision' => 1, 'change_key' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertRedirect();
        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft/revisions/2/finalise")->assertRedirect();
        $output = DB::table('draft_outputs')->value('id');

        $this->actingAs($owner)->post("/practices/$practice/drafts/$draft/outputs/$output/share", ['confirm_recipient' => '1'])
            ->assertRedirect();

        $fileId = DB::table('stored_files')->value('id');
        $this->actingAs($client)->get('/shared-with-me')->assertOk()->assertSee("draft-$draft-r2.pdf");
        $this->actingAs($client)->get("/files/$fileId")->assertOk();
        $this->actingAs($owner)->get("/practices/$practice/cases/$case")->assertOk()->assertSee('Shared with Client');
    }

    public function test_gps_photo_stores_and_displays_location_name_and_pincode(): void
    {
        $lawyer = $this->approvedLawyer();
        $photo = UploadedFile::fake()->image('evidence.jpg');
        $this->actingAs($lawyer)->post('/files', [
            'file' => $photo,
            'capture_source' => 'gps_photo',
            'captured_at' => '2026-12-22T10:00:00+05:30',
            'latitude' => 28.669156,
            'longitude' => 77.213456,
            'accuracy_m' => 8.5,
            'location_name' => 'Tis Hazari Court Complex',
            'pincode' => '110054',
        ])->assertRedirect();

        $row = DB::table('stored_files')->first();
        $meta = json_decode($row->capture_meta, true);
        $this->assertSame('Tis Hazari Court Complex', $meta['location_name']);
        $this->assertSame('110054', $meta['pincode']);

        $this->actingAs($lawyer)->get('/files')->assertOk()
            ->assertSee('28.669156')
            ->assertSee('77.213456')
            ->assertSee('Tis Hazari Court Complex')
            ->assertSee('110054');
    }

    public function test_lawyer_can_add_bulk_time_slots_for_60_days_and_skip_overlaps(): void
    {
        $lawyer = $this->approvedLawyer();
        $start = now('Asia/Kolkata')->addDays(2)->format('Y-m-d');
        $end = now('Asia/Kolkata')->addDays(61)->format('Y-m-d');

        // Pre-existing single slot on the first day at 10:00-10:30.
        $this->actingAs($lawyer)->post('/availability', [
            'date' => $start, 'start' => '10:00', 'duration' => 30, 'mode' => 'online', 'fee' => '500',
        ])->assertRedirect();

        // Bulk add 60 days, 10:00-11:00 (2 slots/day = 120 slots, 1 overlaps -> 119 created).
        $this->actingAs($lawyer)->post('/availability/bulk', [
            'start_date' => $start,
            'end_date' => $end,
            'window_start' => '10:00',
            'window_end' => '11:00',
            'duration' => 30,
            'days' => [0, 1, 2, 3, 4, 5, 6],
            'mode' => 'online',
            'fee' => '500',
        ])->assertRedirect();

        $this->assertSame(120, DB::table('availability_slots')->where('user_id', $lawyer->id)->where('status', 'open')->count());
    }

    public function test_lawyer_can_filter_upcoming_slots_by_date_or_range_and_edit_slot_time(): void
    {
        $lawyer = $this->approvedLawyer();
        $d1 = now('Asia/Kolkata')->addDays(3)->format('Y-m-d');
        $d2 = now('Asia/Kolkata')->addDays(5)->format('Y-m-d');
        $d3 = now('Asia/Kolkata')->addDays(10)->format('Y-m-d');

        foreach ([$d1, $d2, $d3] as $d) {
            $this->actingAs($lawyer)->post('/availability', [
                'date' => $d, 'start' => '10:00', 'duration' => 30, 'mode' => 'online', 'fee' => '500',
            ])->assertRedirect();
        }

        $l1 = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $d1, 'Asia/Kolkata')->format('D d M Y');
        $l2 = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $d2, 'Asia/Kolkata')->format('D d M Y');
        $l3 = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $d3, 'Asia/Kolkata')->format('D d M Y');

        // Single day via range filter.
        $this->actingAs($lawyer)->get("/availability?from_date=$d2&to_date=$d2")->assertOk()
            ->assertSee($l2)->assertDontSee($l1)->assertDontSee($l3);

        // Date range filter.
        $this->actingAs($lawyer)->get("/availability?from_date=$d1&to_date=$d2")->assertOk()
            ->assertSee($l1)->assertSee($l2)->assertDontSee($l3);

        // Edit slot date & time.
        $slotId = DB::table('availability_slots')->where('user_id', $lawyer->id)->orderBy('starts_at')->value('id');
        $newDate = now('Asia/Kolkata')->addDays(7)->format('Y-m-d');
        $newLabel = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $newDate, 'Asia/Kolkata')->format('D d M Y');
        $this->actingAs($lawyer)->post("/availability/$slotId/edit", [
            'date' => $newDate, 'start' => '14:30', 'duration' => 45,
        ])->assertRedirect();

        $this->actingAs($lawyer)->get("/availability?from_date=$newDate&to_date=$newDate")->assertOk()
            ->assertSee($newLabel.' · 14:30–15:15 IST');
    }

    public function test_client_and_lawyer_dashboards_show_3_day_hearings_and_today_hearing_notifications(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $client = $this->account('client');
        $case = $this->caseFor($practice, $this->clientRecord($practice, $client), [$owner]);

        $todayAt = now('Asia/Kolkata')->addMinutes(30);
        // Ensure todayAt stays on today's IST date even near midnight in tests.
        if (! $todayAt->isSameDay(now('Asia/Kolkata'))) {
            $todayAt = now('Asia/Kolkata')->endOfDay()->subMinutes(5);
        }
        $todayInput = $todayAt->format('Y-m-d\TH:i');
        $todayTime = $todayAt->format('H:i');

        $this->actingAs($owner)->post("/practices/$practice/cases/$case/events", [
            'type' => 'hearing',
            'title' => 'Urgent Stay Hearing',
            'starts_at' => $todayInput,
            'venue' => 'Courtroom 4',
        ])->assertRedirect();

        // Both lawyer and client dashboards show the compact 3-day hearings card with date & time.
        $this->actingAs($owner)->get('/dashboard')->assertOk()
            ->assertSee('Hearings (next 3 days)')
            ->assertSee('Urgent Stay Hearing')
            ->assertSee($todayTime.' IST');

        $this->actingAs($client)->get('/dashboard')->assertOk()
            ->assertSee('Hearings (next 3 days)')
            ->assertSee('Urgent Stay Hearing')
            ->assertSee($todayTime.' IST');

        // Both lawyer and client received today's hearing notification with date & time.
        $lawyerNotice = DB::table('platform_notices')->where('user_id', $owner->id)->where('event_key', 'like', 'hearing.today.%')->value('title');
        $clientNotice = DB::table('platform_notices')->where('user_id', $client->id)->where('event_key', 'like', 'hearing.today.%')->value('title');
        $this->assertNotNull($lawyerNotice);
        $this->assertNotNull($clientNotice);
        $this->assertStringContainsString($todayTime.' IST', $lawyerNotice);
        $this->assertStringContainsString($todayTime.' IST', $clientNotice);
        $this->assertStringContainsString("Today's hearing", $clientNotice);
    }
}
