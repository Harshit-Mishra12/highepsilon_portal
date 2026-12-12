<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Events\MessagePosted;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

/** PL-05 case alerts, PL-06 booking chat and the CL-02 / LW-06 WhatsApp contact. */
class PrdAlertsBookingChatTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Event::fake([MessagePosted::class]);
    }

    private function notices(int $user): array
    {
        return DB::table('platform_notices')->where('user_id', $user)->orderBy('id')->pluck('title')->all();
    }

    private function booking(object $lawyer, object $client, string $status): int
    {
        DB::table('lawyer_profiles')->updateOrInsert(['user_id' => $lawyer->id], ['draft' => '{}', 'published' => json_encode(['public_phone' => '98765 43210']), 'visible' => true, 'status' => 'published', 'consented_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $slot = DB::table('availability_slots')->insertGetId(['user_id' => $lawyer->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(), 'mode' => 'online', 'fee_minor' => 50000, 'status' => 'booked', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('bookings')->insertGetId(['availability_slot_id' => $slot, 'client_id' => $client->id, 'lawyer_id' => $lawyer->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(),
            'mode' => 'online', 'fee_minor' => 50000, 'tax_minor' => 0, 'platform_fee_minor' => 0, 'lawyer_net_minor' => 50000, 'terms' => '{}', 'status' => $status,
            'reservation_expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_confirmed_booking_opens_a_private_chat_without_a_practice(): void
    {
        $lawyer = $this->approvedLawyer();
        $client = $this->account('client');
        $client->forceFill(['mobile' => '+91 91234 56789'])->save();
        $unpaid = $this->booking($lawyer, $client, 'pending_payment');
        $this->actingAs($client)->post("/messages/booking/$unpaid")->assertNotFound();

        $booking = $this->booking($lawyer, $client, 'confirmed');
        $this->actingAs($this->account('client'))->post("/messages/booking/$booking")->assertNotFound();
        $this->actingAs($client)->post("/messages/booking/$booking")->assertRedirect();
        $this->actingAs($lawyer)->post("/messages/booking/$booking")->assertRedirect();
        $this->assertSame(1, DB::table('conversations')->count());
        $id = DB::table('conversations')->value('id');

        // No practice and no plan: both sides of a paid booking can still write.
        $this->actingAs($client)->postJson("/messages/$id", ['body' => 'Hello', 'client_message_id' => (string) Str::uuid()])->assertOk();
        $this->actingAs($lawyer)->postJson("/messages/$id", ['body' => 'Hi', 'client_message_id' => (string) Str::uuid()])->assertOk();
        $this->actingAs($lawyer)->get("/messages/$id")->assertOk()->assertSee($client->name)->assertSee('Consultation booking');
        $this->actingAs($client)->get('/messages')->assertOk()->assertSee($lawyer->name);
        $this->actingAs($this->account('client'))->get("/messages/$id")->assertNotFound();

        // WhatsApp: each side gets only the permitted number.
        $this->actingAs($client)->get('/bookings')->assertOk()->assertSee('wa.me/919876543210')->assertDontSee('919123456789');
        $this->actingAs($lawyer)->get('/bookings')->assertOk()->assertSee('wa.me/919123456789');

        // Cancelling every booking removes access.
        DB::table('bookings')->update(['status' => 'cancelled']);
        $this->actingAs($client)->get("/messages/$id")->assertNotFound();
        $this->actingAs($client)->get('/bookings')->assertDontSee('wa.me/');
    }

    public function test_case_work_alerts_the_assigned_member_but_not_the_person_who_did_it(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $record = $this->clientRecord($practice);
        $case = $this->caseFor($practice, $record, [$owner]);
        $junior = $this->member($practice, 'junior_lawyer');
        $base = "/practices/$practice/cases/$case";

        $this->actingAs($owner)->post("$base/assignments", ['user_id' => $junior->id, 'active' => 1])->assertRedirect();
        $this->actingAs($owner)->post("$base/tasks", ['title' => 'File reply', 'assigned_to' => $junior->id, 'priority' => 'normal', 'deadline' => now()->addWeek()->format('Y-m-d\TH:i')])->assertRedirect();
        $this->actingAs($owner)->post("$base/events", ['title' => 'First hearing', 'type' => 'hearing', 'starts_at' => now()->addWeek()->format('Y-m-d\TH:i')])->assertRedirect();

        $this->assertSame(['A case has been assigned to you.', 'A task has been assigned to you.', 'A hearing was scheduled on your case.'], $this->notices($junior->id));
        $this->assertSame([], $this->notices($owner->id));
    }
}
