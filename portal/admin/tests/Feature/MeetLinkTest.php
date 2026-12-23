<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Jobs\CreateMeetLink;
use HighEpsilon\Platform\Meet\GoogleMeet;
use HighEpsilon\Platform\Meet\MeetLinks;
use HighEpsilon\Platform\Support\Chat;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

/** ADR-005: one automatic Google Meet link per lawyer and client, never shared with another pair. */
class MeetLinkTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['workspace.payments_driver' => 'simulated', 'workspace.simulator_autopay' => false, 'meet.driver' => 'simulator']);
    }

    private function google(): void
    {
        config(['meet.driver' => 'google', 'meet.client_id' => 'test-id', 'meet.client_secret' => 'test-secret', 'meet.refresh_token' => 'test-refresh']);
    }

    private function fakeGoogle(array $urls, int $status = 200): void
    {
        Http::preventStrayRequests();
        $spaces = Http::sequence();
        foreach ($urls as $i => $url) {
            $spaces->push($status === 200 ? ['name' => "spaces/s$i", 'meetingUri' => $url] : ['error' => ['status' => 'PERMISSION_DENIED']], $status);
        }
        Http::fake([GoogleMeet::TOKEN_URL => Http::response(['access_token' => 'access-1', 'expires_in' => 3600]), GoogleMeet::SPACES_URL => $spaces]);
    }

    private function lawyer(): object
    {
        $lawyer = $this->approvedLawyer();
        DB::table('lawyer_profiles')->insert(['user_id' => $lawyer->id, 'draft' => '{}', 'published' => '{}', 'visible' => true, 'status' => 'published', 'consented_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        return $lawyer;
    }

    private function booking(object $lawyer, object $client, string $status = 'confirmed', string $mode = 'online'): int
    {
        static $day = 2;
        $start = now()->addDays($day++);
        $slot = DB::table('availability_slots')->insertGetId(['user_id' => $lawyer->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addHour(), 'mode' => $mode, 'fee_minor' => 50000, 'status' => 'booked', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('bookings')->insertGetId(['availability_slot_id' => $slot, 'client_id' => $client->id, 'lawyer_id' => $lawyer->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addHour(),
            'mode' => $mode, 'fee_minor' => 50000, 'tax_minor' => 0, 'platform_fee_minor' => 0, 'lawyer_net_minor' => 50000, 'terms' => '{}', 'status' => $status,
            'reservation_expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Books and pays through the real endpoints with the payment simulator. */
    private function paidBooking(object $lawyer, object $client, string $mode = 'online'): int
    {
        static $day = 20;
        $start = now()->addDays($day++);
        $slot = DB::table('availability_slots')->insertGetId(['user_id' => $lawyer->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addHour(), 'mode' => $mode, 'fee_minor' => 50000, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $ref = basename($this->actingAs($client)->post("/slots/$slot/book")->assertRedirect()->headers->get('Location'));
        $this->actingAs($client)->post("/payments/$ref/simulate", ['outcome' => 'success'])->assertRedirect();

        return (int) DB::table('payment_orders')->where('provider_ref', $ref)->value('subject_id');
    }

    private function url(object $lawyer, object $client): ?string
    {
        return MeetLinks::current($lawyer->id, $client->id)?->url;
    }

    public function test_payment_creates_one_link_that_both_sides_see_and_later_bookings_reuse(): void
    {
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        $this->paidBooking($lawyer, $client);
        $url = $this->url($lawyer, $client);
        $this->assertNotNull($url);

        $this->actingAs($client)->get('/bookings')->assertOk()->assertSee($url)->assertSee('Join Google Meet')->assertDontSee('Get a new link');
        $this->actingAs($lawyer)->get('/bookings')->assertOk()->assertSee($url)->assertSee('Get a new link');

        $this->paidBooking($lawyer, $client);
        $this->assertSame(1, DB::table('meet_links')->count());
        $this->assertSame($url, $this->url($lawyer, $client));
        foreach ([$lawyer, $client] as $user) {
            $this->assertSame(1, DB::table('platform_notices')->where('user_id', $user->id)->where('title', "Your private Google Meet link is ready: $url")->count());
        }
    }

    public function test_every_pair_gets_its_own_link_and_sees_no_other(): void
    {
        [$a, $b] = [$this->lawyer(), $this->lawyer()];
        [$one, $two] = [$this->account('client'), $this->account('client')];
        $this->paidBooking($a, $one);
        $this->paidBooking($a, $two);
        $this->paidBooking($b, $one);
        $urls = [$this->url($a, $one), $this->url($a, $two), $this->url($b, $one)];
        $this->assertCount(3, array_unique(array_filter($urls)));

        $this->actingAs($two)->get('/bookings')->assertSee($urls[1])->assertDontSee($urls[0])->assertDontSee($urls[2]);
        $this->actingAs($b)->get('/bookings')->assertSee($urls[2])->assertDontSee($urls[0])->assertDontSee($urls[1]);
    }

    public function test_in_person_bookings_get_no_link(): void
    {
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        $this->paidBooking($lawyer, $client, 'in_person');
        $visit = $this->booking($lawyer, $client, 'confirmed', 'in_person');

        $this->assertSame(0, DB::table('meet_links')->count());
        $this->actingAs($client)->get('/bookings')->assertDontSee('Google Meet');
        $this->actingAs($client)->post("/bookings/$visit/meet-link")->assertStatus(409);
        $this->assertSame(0, DB::table('meet_links')->count());
    }

    public function test_unpaid_cancelled_and_refunded_bookings_neither_show_nor_create_a_link(): void
    {
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        MeetLinks::ensure($lawyer->id, $client->id);
        foreach (['pending_payment', 'cancelled', 'refunded', 'expired'] as $status) {
            $booking = $this->booking($lawyer, $client, $status);
            $this->actingAs($client)->post("/bookings/$booking/meet-link")->assertStatus(409);
        }
        $this->actingAs($client)->get('/bookings')->assertDontSee($this->url($lawyer, $client))->assertDontSee('Create Google Meet link');
        $this->actingAs($lawyer)->get('/bookings')->assertDontSee($this->url($lawyer, $client));
    }

    public function test_the_link_stays_on_completed_consultations_months_later(): void
    {
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        $this->booking($lawyer, $client, 'completed');
        $url = MeetLinks::ensure($lawyer->id, $client->id)->url;
        $this->travel(8)->months();

        $this->actingAs($client)->get('/bookings')->assertOk()->assertSee($url);
    }

    public function test_only_the_two_people_on_the_booking_can_use_it(): void
    {
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        $booking = $this->booking($lawyer, $client);

        $this->post("/bookings/$booking/meet-link")->assertUnauthorized();
        foreach ([$this->account('client'), $this->lawyer()] as $stranger) {
            $this->actingAs($stranger)->post("/bookings/$booking/meet-link")->assertNotFound();
        }
        $this->assertSame(0, DB::table('meet_links')->count());
    }

    public function test_pressing_create_twice_gives_one_link_and_only_the_lawyer_can_replace_it(): void
    {
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        $booking = $this->booking($lawyer, $client);
        $this->actingAs($client)->post("/bookings/$booking/meet-link")->assertRedirect()->assertSessionHas('status');
        $this->actingAs($lawyer)->post("/bookings/$booking/meet-link")->assertRedirect();
        $this->assertSame(1, DB::table('meet_links')->count());
        $old = $this->url($lawyer, $client);

        $this->actingAs($client)->post("/bookings/$booking/meet-link", ['replace' => 1])->assertForbidden();
        $this->assertSame($old, $this->url($lawyer, $client));
        $this->actingAs($lawyer)->post("/bookings/$booking/meet-link", ['replace' => 1])->assertRedirect();
        $new = $this->url($lawyer, $client);

        $this->assertNotSame($old, $new);
        $this->assertSame(1, DB::table('meet_links')->where('current', true)->count());
        $this->assertSame(1, DB::table('meet_links')->where('url', $old)->whereNotNull('replaced_at')->count());
        $this->actingAs($client)->get('/bookings')->assertSee($new)->assertDontSee($old);
    }

    public function test_a_suspended_account_hides_the_link(): void
    {
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        $booking = $this->booking($lawyer, $client);
        $url = MeetLinks::ensure($lawyer->id, $client->id)->url;
        $lawyer->forceFill(['account_status' => 'suspended'])->save();

        $this->actingAs($client)->get('/bookings')->assertOk()->assertDontSee($url);
        $this->actingAs($client)->post("/bookings/$booking/meet-link")->assertStatus(409);
    }

    public function test_switched_off_or_simulator_in_production_offers_nothing(): void
    {
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        config(['meet.driver' => 'none']);
        $booking = $this->paidBooking($lawyer, $client);
        $this->actingAs($client)->get('/bookings')->assertDontSee('Google Meet');
        $this->actingAs($client)->post("/bookings/$booking/meet-link")->assertStatus(503);
        $this->assertSame(0, DB::table('meet_links')->count());

        config(['meet.driver' => 'google', 'meet.client_id' => null]);
        $this->assertFalse(MeetLinks::enabled());
        config(['meet.driver' => 'simulator']);
        $this->app['env'] = 'production';
        $this->assertFalse(MeetLinks::enabled());
    }

    public function test_google_is_asked_for_an_open_space_with_the_platform_token(): void
    {
        $this->google();
        $this->fakeGoogle(['https://meet.google.com/aaa-bbbb-ccc', 'https://meet.google.com/ddd-eeee-fff']);
        $lawyer = $this->lawyer();
        [$one, $two] = [$this->account('client'), $this->account('client')];

        $this->paidBooking($lawyer, $one);
        $this->paidBooking($lawyer, $two);
        $this->paidBooking($lawyer, $one); // reuse: no third space

        $this->assertSame('https://meet.google.com/aaa-bbbb-ccc', $this->url($lawyer, $one));
        $this->assertSame('https://meet.google.com/ddd-eeee-fff', $this->url($lawyer, $two));
        Http::assertSentCount(3); // one token, two spaces
        Http::assertSent(fn ($r) => $r->url() === GoogleMeet::TOKEN_URL && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'test-refresh');
        Http::assertSent(fn ($r) => $r->url() === GoogleMeet::SPACES_URL && $r->hasHeader('Authorization', 'Bearer access-1') && $r['config']['accessType'] === 'OPEN');
    }

    public function test_a_google_failure_never_breaks_payment_and_create_recovers_later(): void
    {
        $this->google();
        $this->fakeGoogle(['x'], 403);
        $lawyer = $this->lawyer();
        $client = $this->account('client');

        $booking = $this->paidBooking($lawyer, $client);
        $this->assertSame('confirmed', DB::table('bookings')->find($booking)->status);
        $this->assertSame(0, DB::table('meet_links')->count());
        $this->actingAs($client)->post("/bookings/$booking/meet-link")->assertStatus(409);

        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstances();
        $this->fakeGoogle(['https://meet.google.com/ggg-hhhh-iii']);
        $this->actingAs($client)->post("/bookings/$booking/meet-link")->assertSessionHas('status');
        $this->assertSame('https://meet.google.com/ggg-hhhh-iii', $this->url($lawyer, $client));
    }

    public function test_a_consultation_without_a_link_gets_one_when_the_page_is_opened(): void
    {
        $lawyer = $this->lawyer();
        [$one, $two] = [$this->account('client'), $this->account('client')];
        $this->booking($lawyer, $one); // confirmed without the payment job, as before the switch-on
        $this->booking($lawyer, $two);

        $this->actingAs($lawyer)->get('/bookings')->assertOk()->assertSee('Join Google Meet')->assertDontSee('Create Google Meet link');

        $this->assertNotNull($this->url($lawyer, $one));
        $this->assertNotSame($this->url($lawyer, $one), $this->url($lawyer, $two));
        $this->actingAs($one)->get('/bookings')->assertSee($this->url($lawyer, $one))->assertDontSee($this->url($lawyer, $two));
        $this->assertSame(2, DB::table('meet_links')->count());
    }

    public function test_a_failed_attempt_is_queued_again(): void
    {
        $this->google();
        $this->fakeGoogle(['x'], 429);
        $lawyer = $this->lawyer();
        $booking = $this->booking($lawyer, $this->account('client'));

        $job = (new CreateMeetLink($booking))->withFakeQueueInteractions();
        $job->handle();

        $job->assertReleased(60);
        $this->assertSame(0, DB::table('meet_links')->count());
    }

    public function test_a_lawyer_sends_the_pair_link_in_the_consultation_chat(): void
    {
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        $conversation = Chat::forBooking(DB::table('bookings')->find($this->booking($lawyer, $client)), $lawyer->id)->id;

        $this->actingAs($lawyer)->get("/messages/$conversation")->assertOk()->assertSee('Send Google Meet link');
        $this->actingAs($client)->get("/messages/$conversation")->assertOk()->assertSee('Send Google Meet link')->assertDontSee('Send a new link');
        // Both lawyer and client can send the pair's Google Meet link in chat; only the lawyer can replace it.
        $this->actingAs($client)->post("/messages/$conversation/meet", ['client_message_id' => (string) Str::uuid(), 'replace' => 1])->assertForbidden();
        $this->actingAs($client)->post("/messages/$conversation/meet", ['client_message_id' => (string) Str::uuid()])->assertRedirect();

        $key = (string) Str::uuid();
        $this->actingAs($lawyer)->post("/messages/$conversation/meet", ['client_message_id' => $key])->assertRedirect();
        $this->actingAs($lawyer)->post("/messages/$conversation/meet", ['client_message_id' => $key])->assertRedirect();
        $url = $this->url($lawyer, $client);
        $this->assertSame(['Join our Google Meet: '.$url, 'Join our Google Meet: '.$url], DB::table('messages')->pluck('body')->all());
        $this->actingAs($client)->get("/messages/$conversation")->assertSee('href="'.$url.'"', false);
    }

    public function test_a_team_group_and_a_multi_person_client_chat_get_their_own_links(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $client = $this->account('client');
        $record = $this->clientRecord($practice, $client);
        $junior = $this->member($practice, 'junior_lawyer');
        $clerk = $this->member($practice, 'clerk');
        $this->caseFor($practice, $record, [$junior]);
        $this->actingAs($owner)->post("/practices/$practice/groups", ['title' => 'Litigation', 'members' => [$junior->id, $clerk->id]])->assertRedirect();
        $group = (int) DB::table('conversations')->where('type', 'firm_group')->value('id');
        $shared = Chat::forClient($record, $owner->id)->id;
        $send = fn ($who, $conversation) => $this->actingAs($who)->post("/messages/$conversation/meet", ['client_message_id' => (string) Str::uuid()]);

        $send($clerk, $group)->assertForbidden();
        $send($junior, $group)->assertRedirect();
        $send($owner, $group)->assertRedirect();
        $room = DB::table('conversations')->where('id', $group)->value('meet_url');
        $this->assertNotNull($room);
        $this->actingAs($clerk)->get("/messages/$group")->assertSee($room)->assertDontSee('Send Google Meet link');
        $this->assertSame(2, DB::table('messages')->where('body', 'Join our Google Meet: '.$room)->count());

        $send($junior, $shared)->assertRedirect(); // owner, junior and client: not a private pair
        $other = DB::table('conversations')->where('id', $shared)->value('meet_url');
        $this->assertNotNull($other);
        $this->assertNotSame($room, $other);
        $this->assertNull($this->url($junior, $client));
    }

    public function test_a_phone_booking_shows_the_link_on_the_dashboard_and_in_notifications(): void
    {
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        $this->paidBooking($lawyer, $client, 'phone');
        $url = $this->url($lawyer, $client);
        $this->assertNotNull($url);
        $this->paidBooking($lawyer, $client, 'phone'); // same link, announced again

        foreach ([$lawyer, $client] as $user) {
            $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Your next calls')->assertSee('href="'.$url.'"', false);
            $this->actingAs($user)->get('/notifications')->assertSee('href="'.$url.'"', false);
            $this->assertSame(2, DB::table('platform_notices')->where('user_id', $user->id)->where('title', 'like', "%$url")->count());
        }
    }

    public function test_the_first_page_load_shows_the_link_even_with_a_background_queue(): void
    {
        config(['queue.default' => 'database']); // as on the live site
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        $this->booking($lawyer, $client, 'confirmed', 'phone');

        $this->actingAs($lawyer)->get('/bookings')->assertOk()->assertSee('Join Google Meet')->assertDontSee('Create Google Meet link');
    }

    public function test_a_url_already_given_to_one_pair_is_never_given_to_another(): void
    {
        $this->google();
        $same = 'https://meet.google.com/aaa-bbbb-ccc';
        $this->fakeGoogle([$same, $same, 'https://meet.google.com/ddd-eeee-fff']);
        $lawyer = $this->lawyer();
        [$one, $two] = [$this->account('client'), $this->account('client')];

        MeetLinks::ensure($lawyer->id, $one->id);
        MeetLinks::ensure($lawyer->id, $two->id);

        $this->assertSame($same, $this->url($lawyer, $one));
        $this->assertSame('https://meet.google.com/ddd-eeee-fff', $this->url($lawyer, $two));
    }

    public function test_a_failed_replacement_keeps_the_old_link(): void
    {
        $this->google();
        Http::preventStrayRequests();
        Http::fake([GoogleMeet::TOKEN_URL => Http::response(['access_token' => 'access-1']),
            GoogleMeet::SPACES_URL => Http::sequence()->push(['name' => 'spaces/a', 'meetingUri' => 'https://meet.google.com/aaa-bbbb-ccc'])->push([], 500)]);
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        $booking = $this->booking($lawyer, $client);
        MeetLinks::ensure($lawyer->id, $client->id);

        $this->actingAs($lawyer)->post("/bookings/$booking/meet-link", ['replace' => 1])->assertStatus(409);
        $this->assertSame('https://meet.google.com/aaa-bbbb-ccc', $this->url($lawyer, $client));
    }

    public function test_the_raw_api_gives_the_mobile_apps_the_link(): void
    {
        $lawyer = $this->lawyer();
        $client = $this->account('client');
        $this->booking($lawyer, $client);
        $url = MeetLinks::ensure($lawyer->id, $client->id)->url;

        $body = $this->actingAs($client)->getJson('/api/v1/bookings')->assertOk()->getContent();
        $this->assertStringContainsString(str_replace('/', '\/', $url), $body);
    }
}
