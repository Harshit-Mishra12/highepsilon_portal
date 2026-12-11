<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Payments\Reconciliation;
use HighEpsilon\Platform\Payments\Settlement;
use HighEpsilon\Platform\Payments\SimulatedGateway;
use HighEpsilon\Platform\Support\Entitlements;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

/** TX-01..03 with the clearly labelled payment simulator: plans, booking, completion, refunds, payouts and their safety rules. */
class PaymentSimulationTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    /** The Admin panel's own routes are not API paths, so tests address them by absolute URL (the round-trip helper only rewrites Website paths). */
    private const ADMIN = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['workspace.payments_driver' => 'simulated', 'workspace.simulator_autopay' => false]);
    }

    private function bareFirm(): array
    {
        $owner = $this->approvedLawyer();
        $practice = DB::table('practices')->insertGetId(['name' => 'Bare firm', 'owner_id' => $owner->id, 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('memberships')->insert(['practice_id' => $practice, 'user_id' => $owner->id, 'role' => 'firm_administrator', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        return [$owner, $practice];
    }

    private function plan(int $seats = 3, int $price = 100000, string $term = 'monthly'): int
    {
        return DB::table('subscription_plans')->insertGetId(['name' => 'Plan '.$seats, 'term' => $term, 'price_minor' => $price, 'currency' => 'INR', 'lawyer_seats' => $seats, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function ref(string $location): string
    {
        return basename(parse_url($location, PHP_URL_PATH));
    }

    private function pay($user, string $ref, string $outcome = 'success')
    {
        return $this->actingAs($user)->post("/payments/$ref/simulate", ['outcome' => $outcome]);
    }

    /** @return array{0:object,1:object,2:int} lawyer, client, slot id */
    private function consultation(int $fee = 50000): array
    {
        $lawyer = $this->approvedLawyer();
        DB::table('lawyer_profiles')->insert(['user_id' => $lawyer->id, 'draft' => json_encode([]), 'published' => json_encode([]), 'visible' => true, 'status' => 'published', 'consented_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $slot = DB::table('availability_slots')->insertGetId(['user_id' => $lawyer->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(), 'mode' => 'online', 'fee_minor' => $fee, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        return [$lawyer, $this->account('client'), $slot];
    }

    private function book($client, int $slot): array
    {
        $response = $this->actingAs($client)->post("/slots/$slot/book")->assertRedirect();
        $ref = $this->ref($response->headers->get('Location'));
        $order = DB::table('payment_orders')->where('provider_ref', $ref)->first();

        return [$ref, $order, DB::table('bookings')->where('id', $order->subject_id)->first()];
    }

    private function finished(int $booking): void
    {
        DB::table('bookings')->where('id', $booking)->update(['starts_at' => now()->subHours(3), 'ends_at' => now()->subHours(2)]);
    }

    // ---- switches and signatures ---------------------------------------------

    public function test_payments_are_off_by_default_and_never_outside_local_or_testing(): void
    {
        config(['workspace.payments_driver' => 'none']);
        [$owner, $practice] = $this->bareFirm();
        $this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $this->plan()])->assertStatus(503);
        [, $client, $slot] = $this->consultation();
        $this->actingAs($client)->post("/slots/$slot/book")->assertStatus(503);

        config(['workspace.payments_driver' => 'simulated']);
        $this->assertTrue(Payments::simulated());
        $this->app['env'] = 'production';
        $this->assertFalse(Payments::simulated());
    }

    public function test_events_need_a_valid_signature_matching_amount_and_are_applied_once(): void
    {
        [$owner, $practice] = $this->bareFirm();
        $ref = $this->ref($this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $this->plan()])->headers->get('Location'));
        $order = DB::table('payment_orders')->where('provider_ref', $ref)->first();
        [$payload, $signature] = Payments::simulatedEvent($order, 'success');

        $this->postJson('/api/v1/payments/webhook', json_decode($payload, true), ['X-Signature' => 'bad'])->assertStatus(400);
        $this->call('POST', '/api/v1/payments/webhook', [], [], [], ['HTTP_X_SIGNATURE' => 'bad'], $payload)->assertStatus(400);
        $this->assertSame('created', DB::table('payment_orders')->find($order->id)->status);

        $this->call('POST', '/api/v1/payments/webhook', [], [], [], ['HTTP_X_SIGNATURE' => $signature], $payload)->assertOk()->assertJson(['result' => 'applied']);
        $this->call('POST', '/api/v1/payments/webhook', [], [], [], ['HTTP_X_SIGNATURE' => $signature], $payload)->assertOk()->assertJson(['result' => 'duplicate']);
        $this->assertSame(1, DB::table('practice_entitlement_history')->where('practice_id', $practice)->count());

        $wrong = json_encode(['event_id' => 'SIM-EVT-X', 'type' => 'payment.succeeded', 'order_ref' => $ref, 'amount_minor' => 1, 'currency' => 'INR']);
        $other = $this->ref($this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $this->plan(5, 200000)])->headers->get('Location'));
        $wrong = json_encode(['event_id' => 'SIM-EVT-Y', 'type' => 'payment.succeeded', 'order_ref' => $other, 'amount_minor' => 1, 'currency' => 'INR']);
        $this->call('POST', '/api/v1/payments/webhook', [], [], [], ['HTTP_X_SIGNATURE' => SimulatedGateway::sign($wrong)], $wrong)->assertOk()->assertJson(['result' => 'rejected_amount']);
        $this->assertSame('exception', DB::table('payment_orders')->where('provider_ref', $other)->value('status'));
    }

    // ---- plans ---------------------------------------------------------------

    public function test_paying_for_a_plan_activates_seats_and_unlocks_the_practice(): void
    {
        [$owner, $practice] = $this->bareFirm();
        $plan = $this->plan(3, 100000);
        $this->actingAs($owner)->post("/practices/$practice/clients", ['name' => 'Locked'])->assertForbidden();

        $first = $this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $plan])->assertRedirect();
        $again = $this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $plan])->assertRedirect();
        $this->assertSame($first->headers->get('Location'), $again->headers->get('Location'));
        $this->assertSame(1, DB::table('payment_orders')->count());
        $ref = $this->ref($first->headers->get('Location'));
        $order = DB::table('payment_orders')->where('provider_ref', $ref)->first();
        $this->assertSame([100000, 18000, 118000], [(int) $order->base_minor, (int) $order->tax_minor, (int) $order->amount_minor]);

        $this->pay($owner, $ref, 'failure')->assertRedirect();
        $this->assertSame('failed', DB::table('payment_orders')->find($order->id)->status);
        $this->assertFalse(DB::table('practice_entitlements')->where('practice_id', $practice)->exists());

        $retry = $this->ref($this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $plan])->headers->get('Location'));
        $this->assertNotSame($ref, $retry);
        $this->pay($owner, $retry)->assertRedirect();
        $entitlement = DB::table('practice_entitlements')->where('practice_id', $practice)->first();
        $this->assertSame(['simulated', 3, $retry], [$entitlement->source, (int) $entitlement->lawyer_seats, $entitlement->verified_payment_reference]);
        $this->assertSame('assigned', DB::table('practice_entitlement_history')->where('practice_id', $practice)->value('action'));
        $this->actingAs($owner)->post("/practices/$practice/clients", ['name' => 'Unlocked'])->assertRedirect();
        $this->actingAs($owner)->get("/practices/$practice/billing")->assertOk()->assertSee('PAYMENT SIMULATOR');
    }

    public function test_renewing_extends_the_active_term_and_a_too_small_plan_cannot_be_bought(): void
    {
        [$owner, $practice] = $this->bareFirm();
        $big = $this->plan(3);
        $this->pay($owner, $this->ref($this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $big])->headers->get('Location')));
        $firstEnd = DB::table('practice_entitlements')->where('practice_id', $practice)->value('expires_at');
        $this->pay($owner, $this->ref($this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $big])->headers->get('Location')));
        $this->assertGreaterThan(strtotime($firstEnd) + 25 * 86400, strtotime(DB::table('practice_entitlements')->where('practice_id', $practice)->value('expires_at')));
        $this->assertSame('renewed', DB::table('practice_entitlement_history')->where('practice_id', $practice)->orderByDesc('id')->value('action'));

        // A checkout opened while the team still fitted, then the team grew before payment: paid exception, plan unchanged.
        $small = $this->plan(1);
        $ref = $this->ref($this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $small])->headers->get('Location'));
        $this->member($practice, 'junior_lawyer');
        $this->member($practice, 'senior_lawyer');
        $this->pay($owner, $ref)->assertRedirect();
        $this->assertSame('exception', DB::table('payment_orders')->where('provider_ref', $ref)->value('status'));
        $this->assertSame(3, (int) DB::table('practice_entitlements')->where('practice_id', $practice)->value('lawyer_seats'));

        // Now the team is too big: no new order is created and nothing is charged.
        $orders = DB::table('payment_orders')->count();
        $this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $small])->assertStatus(409)
            ->assertJsonPath('message', 'This plan has 1 lawyer seat, but your practice has 3 lawyers. Choose a plan with at least 3 seats, or free a seat under Team & seats. You have not been charged.');
        $this->assertSame($orders, DB::table('payment_orders')->count());
        $this->actingAs($owner)->get("/practices/$practice/billing")->assertOk()->assertSee('<button disabled>Not enough seats</button>', false)->assertSee('Pay for this plan');

        // A plan that fits still goes through.
        $fits = $this->ref($this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $big])->headers->get('Location'));
        $this->pay($owner, $fits)->assertRedirect();
        $this->assertSame('paid', DB::table('payment_orders')->where('provider_ref', $fits)->value('status'));
    }

    public function test_only_the_firm_administrator_can_buy_a_plan(): void
    {
        [$owner, $practice] = $this->bareFirm();
        $senior = $this->member($practice, 'senior_lawyer');
        $this->actingAs($senior)->post("/practices/$practice/billing/checkout", ['plan_id' => $this->plan()])->assertForbidden();
        $this->actingAs($this->approvedLawyer())->get("/practices/$practice/billing")->assertStatus(404);
    }

    // ---- booking, completion, earnings -----------------------------------------

    public function test_a_slot_is_never_sold_twice_and_an_unpaid_reservation_expires(): void
    {
        [$lawyer, $client, $slot] = $this->consultation();
        [$ref, $order, $booking] = $this->book($client, $slot);
        $this->assertSame('reserved', DB::table('availability_slots')->find($slot)->status);
        $this->actingAs($this->account('client'))->post("/slots/$slot/book")->assertStatus(409);
        $this->actingAs($client)->post("/slots/$slot/book")->assertStatus(409);
        $this->actingAs($lawyer)->post("/slots/$slot/book")->assertForbidden();
        $this->actingAs($this->approvedLawyer())->post("/slots/$slot/book")->assertForbidden();

        DB::table('bookings')->where('id', $booking->id)->update(['reservation_expires_at' => now()->subMinute()]);
        $this->artisan('platform:expire-reservations')->assertSuccessful();
        $this->assertSame('open', DB::table('availability_slots')->find($slot)->status);
        $this->assertSame(['expired', 'expired'], [DB::table('bookings')->find($booking->id)->status, DB::table('payment_orders')->find($order->id)->status]);

        $this->pay($client, $ref)->assertRedirect();
        $this->assertSame('exception', DB::table('payment_orders')->find($order->id)->status);
        $this->assertSame('expired', DB::table('bookings')->find($booking->id)->status);
        $this->assertSame(0, Settlement::balances($lawyer->id)['held']);
    }

    public function test_late_success_after_a_slot_was_resold_is_a_paid_exception_that_can_be_refunded(): void
    {
        [$lawyer, $client, $slot] = $this->consultation();
        [$ref, $order, $booking] = $this->book($client, $slot);
        DB::table('bookings')->where('id', $booking->id)->update(['reservation_expires_at' => now()->subMinute()]);
        $this->artisan('platform:expire-reservations')->assertSuccessful();
        $second = $this->account('client');
        [$ref2] = $this->book($second, $slot);
        $this->pay($second, $ref2)->assertRedirect();
        $this->assertSame('confirmed', DB::table('bookings')->where('payment_order_id', DB::table('payment_orders')->where('provider_ref', $ref2)->value('id'))->value('status'));

        $this->pay($client, $ref)->assertRedirect();
        $this->assertSame('exception', DB::table('payment_orders')->find($order->id)->status);

        $admin = $this->account('admin');
        $this->actingAs($admin)->post(self::ADMIN."/transactions/{$order->id}/refund", ['reason' => 'Slot was sold to someone else'])->assertRedirect();
        $refund = DB::table('refunds')->where('payment_order_id', $order->id)->first();
        $this->actingAs($admin)->post(self::ADMIN."/refunds/{$refund->id}/process")->assertStatus(409);
        $this->actingAs($admin)->post(self::ADMIN."/refunds/{$refund->id}/approve")->assertRedirect();
        $this->actingAs($admin)->post(self::ADMIN."/refunds/{$refund->id}/process")->assertRedirect();
        $this->assertSame('refunded', DB::table('payment_orders')->find($order->id)->status);
        $this->actingAs($admin)->post(self::ADMIN."/refunds/{$refund->id}/process")->assertStatus(409);
    }

    public function test_paid_booking_completes_releases_earnings_and_pays_out_once(): void
    {
        [$lawyer, $client, $slot] = $this->consultation(50000);
        [$ref, $order, $booking] = $this->book($client, $slot);
        $this->assertSame([5000, 59000], [(int) $booking->platform_fee_minor, (int) $order->amount_minor]);
        $this->pay($client, $ref)->assertRedirect();
        $this->assertSame(['confirmed', 'booked'], [DB::table('bookings')->find($booking->id)->status, DB::table('availability_slots')->find($slot)->status]);
        $this->assertSame(['held' => 45000, 'available' => 0, 'reserved' => 0, 'paid_out' => 0], Settlement::balances($lawyer->id));

        $this->actingAs($client)->post("/bookings/{$booking->id}/respond", ['response' => 'completed'])->assertStatus(409); // not finished yet
        $this->finished($booking->id);
        $this->actingAs($client)->post("/bookings/{$booking->id}/respond", ['response' => 'completed'])->assertRedirect();
        $this->actingAs($client)->post("/bookings/{$booking->id}/respond", ['response' => 'dispute'])->assertStatus(409); // cannot change
        $this->assertSame(45000, Settlement::balances($lawyer->id)['held']);
        $this->actingAs($lawyer)->post("/bookings/{$booking->id}/respond", ['response' => 'completed'])->assertRedirect();
        $this->assertSame(['held' => 0, 'available' => 45000, 'reserved' => 0, 'paid_out' => 0], Settlement::balances($lawyer->id));
        $this->assertSame(1, DB::table('ledger_entries')->where('reference', "booking:{$booking->id}:release-in")->count());

        $this->actingAs($lawyer)->post('/earnings/withdraw', ['amount' => '100', 'token' => (string) Str::uuid()])->assertStatus(409); // no bank account
        $this->actingAs($lawyer)->post('/earnings/beneficiary', ['holder_name' => 'A Lawyer', 'account_number' => '123456789012', 'ifsc' => 'ICIC0000001'])->assertRedirect();
        $this->assertSame('••••••••9012', DB::table('beneficiaries')->value('account_masked'));
        $this->assertStringNotContainsString('123456789012', (string) DB::table('beneficiaries')->value('account_encrypted'));
        $token = (string) Str::uuid();
        $this->actingAs($lawyer)->post('/earnings/withdraw', ['amount' => '99999', 'token' => $token])->assertStatus(409); // more than available
        $this->actingAs($lawyer)->post('/earnings/withdraw', ['amount' => '200', 'token' => $token])->assertRedirect();
        $this->actingAs($lawyer)->post('/earnings/withdraw', ['amount' => '200', 'token' => $token])->assertRedirect(); // same click again
        $this->assertSame(1, DB::table('payouts')->count());
        $this->assertSame(['held' => 0, 'available' => 25000, 'reserved' => 0, 'paid_out' => 20000], Settlement::balances($lawyer->id));
        $this->actingAs($lawyer)->get('/earnings')->assertOk()->assertSee('PAYMENT SIMULATOR');
    }

    public function test_failed_and_unknown_payouts_keep_the_money_safe_until_reconciled(): void
    {
        [$lawyer, $client, $slot] = $this->consultation(50000);
        [$ref, , $booking] = $this->book($client, $slot);
        $this->pay($client, $ref);
        $this->finished($booking->id);
        $this->actingAs($client)->post("/bookings/{$booking->id}/respond", ['response' => 'completed']);
        $this->actingAs($lawyer)->post("/bookings/{$booking->id}/respond", ['response' => 'completed']);

        $this->actingAs($lawyer)->post('/earnings/beneficiary', ['holder_name' => 'A Lawyer', 'account_number' => '123456780000', 'ifsc' => 'ICIC0000001']);
        $this->actingAs($lawyer)->post('/earnings/withdraw', ['amount' => '100', 'token' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame(['failed', 45000, 0], [DB::table('payouts')->value('status'), Settlement::balances($lawyer->id)['available'], Settlement::balances($lawyer->id)['reserved']]);

        $this->actingAs($lawyer)->post('/earnings/beneficiary', ['holder_name' => 'A Lawyer', 'account_number' => '123456789999', 'ifsc' => 'ICIC0000001']);
        $this->actingAs($lawyer)->post('/earnings/withdraw', ['amount' => '100', 'token' => (string) Str::uuid()])->assertRedirect();
        $unknown = DB::table('payouts')->where('status', 'unknown')->first();
        $this->assertSame([35000, 10000], [Settlement::balances($lawyer->id)['available'], Settlement::balances($lawyer->id)['reserved']]);

        $admin = $this->account('admin');
        $this->actingAs($admin)->get(self::ADMIN.'/transactions')->assertOk()->assertSee('Payout outcome unknown');
        $this->actingAs($admin)->post(self::ADMIN."/payouts/{$unknown->id}/reconcile", ['outcome' => 'paid'])->assertRedirect();
        $this->assertSame(['available' => 35000, 'reserved' => 0, 'paid_out' => 10000], collect(Settlement::balances($lawyer->id))->only(['available', 'reserved', 'paid_out'])->all());
        $this->actingAs($admin)->post(self::ADMIN."/payouts/{$unknown->id}/reconcile", ['outcome' => 'failed'])->assertStatus(409);
    }

    public function test_disagreement_freezes_release_until_an_administrator_decides(): void
    {
        [$lawyer, $client, $slot] = $this->consultation(50000);
        [$ref, $order, $booking] = $this->book($client, $slot);
        $this->pay($client, $ref);
        $this->finished($booking->id);
        $this->actingAs($client)->post("/bookings/{$booking->id}/respond", ['response' => 'no_show'])->assertRedirect();
        $this->actingAs($lawyer)->post("/bookings/{$booking->id}/respond", ['response' => 'completed'])->assertRedirect();
        $row = DB::table('bookings')->find($booking->id);
        $this->assertSame(['needs_resolution', 'frozen'], [$row->status, $row->release_state]);
        $this->assertSame(['held' => 45000, 'available' => 0], collect(Settlement::balances($lawyer->id))->only(['held', 'available'])->all());

        $admin = $this->account('admin');
        $this->actingAs($admin)->get(self::ADMIN.'/transactions')->assertOk()->assertSee('Booking needs a decision');
        $this->actingAs($admin)->get(self::ADMIN."/transactions/{$order->id}")->assertOk()->assertSee('Refund the client');
        $this->actingAs($admin)->post(self::ADMIN."/bookings/{$booking->id}/resolve", ['decision' => 'release', 'note' => 'Recording shows it happened'])->assertRedirect();
        $this->assertSame(['completed', 'released', 45000], [DB::table('bookings')->find($booking->id)->status, DB::table('bookings')->find($booking->id)->release_state, Settlement::balances($lawyer->id)['available']]);
        $this->actingAs($admin)->post(self::ADMIN."/bookings/{$booking->id}/resolve", ['decision' => 'release', 'note' => 'Again'])->assertStatus(409);
    }

    public function test_cancellation_goes_to_refund_approval_and_reverses_held_earnings(): void
    {
        [$lawyer, $client, $slot] = $this->consultation(50000);
        [$ref, $order, $booking] = $this->book($client, $slot);
        $this->pay($client, $ref);
        $this->actingAs($this->account('client'))->post("/bookings/{$booking->id}/cancel", ['reason' => 'Not mine to cancel'])->assertStatus(404);
        $this->actingAs($client)->post("/bookings/{$booking->id}/cancel", ['reason' => 'Plans changed'])->assertRedirect();
        $this->assertSame(['cancelled', 'frozen', 45000], [DB::table('bookings')->find($booking->id)->status, DB::table('bookings')->find($booking->id)->release_state, Settlement::balances($lawyer->id)['held']]);

        $refund = DB::table('refunds')->where('payment_order_id', $order->id)->first();
        $this->assertSame('requested', $refund->status);
        $support = $this->account('admin');
        $support->forceFill(['admin_role' => 'support_executive', 'admin_capabilities' => json_encode(['support'])])->save();
        $this->actingAs($support)->post(self::ADMIN."/refunds/{$refund->id}/approve")->assertForbidden();
        $this->actingAs($support)->get(self::ADMIN.'/transactions')->assertForbidden();

        $admin = $this->account('admin');
        $this->actingAs($admin)->post(self::ADMIN."/refunds/{$refund->id}/approve")->assertRedirect();
        $this->assertSame(45000, Settlement::balances($lawyer->id)['held']); // approval alone moves nothing
        $this->actingAs($admin)->post(self::ADMIN."/refunds/{$refund->id}/process")->assertRedirect();
        $this->assertSame(['refunded', 'refunded', 'refunded', 0], [DB::table('bookings')->find($booking->id)->status, DB::table('bookings')->find($booking->id)->release_state, DB::table('payment_orders')->find($order->id)->status, Settlement::balances($lawyer->id)['held']]);
        $this->actingAs($client)->get("/payments/$ref/receipt")->assertOk()->assertSee('SIMULATED PAYMENT');
    }

    public function test_a_refund_after_release_reverses_available_earnings_or_asks_for_reconciliation(): void
    {
        [$lawyer, $client, $slot] = $this->consultation(50000);
        [$ref, $order, $booking] = $this->book($client, $slot);
        $this->pay($client, $ref);
        $this->finished($booking->id);
        $this->actingAs($client)->post("/bookings/{$booking->id}/respond", ['response' => 'completed']);
        $this->actingAs($lawyer)->post("/bookings/{$booking->id}/respond", ['response' => 'completed']);
        $this->actingAs($lawyer)->post('/earnings/beneficiary', ['holder_name' => 'A Lawyer', 'account_number' => '123456781234', 'ifsc' => 'ICIC0000001']);
        $this->actingAs($lawyer)->post('/earnings/withdraw', ['amount' => '300', 'token' => (string) Str::uuid()]);

        $admin = $this->account('admin');
        $this->actingAs($admin)->post(self::ADMIN."/transactions/{$order->id}/refund", ['reason' => 'Goodwill after the event'])->assertRedirect();
        $refund = DB::table('refunds')->where('payment_order_id', $order->id)->first();
        $this->actingAs($admin)->post(self::ADMIN."/refunds/{$refund->id}/approve");
        $this->actingAs($admin)->post(self::ADMIN."/refunds/{$refund->id}/process")->assertStatus(409); // already partly paid out
        $this->assertSame('paid', DB::table('payment_orders')->find($order->id)->status);
        $this->assertSame(15000, Settlement::balances($lawyer->id)['available']);
    }

    // ---- visibility and pages -----------------------------------------------------

    public function test_receipts_and_checkout_are_private_and_pages_render(): void
    {
        [$lawyer, $client, $slot] = $this->consultation();
        [$ref, $order] = $this->book($client, $slot);
        $this->actingAs($this->account('client'))->get("/payments/$ref")->assertStatus(404);
        $this->actingAs($this->account('client'))->get("/payments/$ref/receipt")->assertStatus(404);
        $this->actingAs($client)->get("/payments/$ref")->assertOk()->assertSee('PAYMENT SIMULATOR')->assertSee('Pay INR')->assertSee('Payment successful');
        $this->pay($client, $ref);
        $this->actingAs($lawyer)->get("/payments/$ref/receipt")->assertOk();
        $this->actingAs($lawyer)->get("/payments/$ref")->assertStatus(404); // only the payer pays
        $this->actingAs($client)->get('/bookings')->assertOk()->assertSee('My bookings');
        $this->actingAs($lawyer)->get('/bookings')->assertOk()->assertSee('Consultation desk');
        $this->actingAs($client)->get('/earnings')->assertForbidden();

        $admin = $this->account('admin');
        $this->actingAs($admin)->get(self::ADMIN.'/transactions')->assertOk()->assertSee($ref);
        $this->actingAs($admin)->get(self::ADMIN.'/transactions?purpose=booking&status=paid')->assertOk()->assertSee($ref);
        $this->actingAs($admin)->get(self::ADMIN.'/transactions?purpose=plan')->assertOk()->assertDontSee($ref);
        $this->actingAs($admin)->get(self::ADMIN."/transactions/{$order->id}")->assertOk()->assertSee('Provider events');
    }

    public function test_autopay_completes_a_plan_purchase_and_a_booking_without_clicking(): void
    {
        config(['workspace.simulator_autopay' => true]);
        [$owner, $practice] = $this->bareFirm();
        $follow = fn ($user, $location) => $this->actingAs($user)->get(parse_url($location, PHP_URL_PATH))->assertRedirect()->headers->get('Location');

        $checkout = $this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $this->plan()])->headers->get('Location');
        $this->assertStringContainsString('/receipt', $follow($owner, $checkout));
        $this->assertSame('active', Entitlements::capacity($practice)['state']);
        $this->assertSame('paid', DB::table('payment_orders')->where('purpose', 'plan')->value('status'));

        [$lawyer, $client, $slot] = $this->consultation();
        $location = $this->actingAs($client)->post("/slots/$slot/book")->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/receipt', $follow($client, $location));
        $this->assertSame(['confirmed', 'booked', 45000], [DB::table('bookings')->value('status'), DB::table('availability_slots')->find($slot)->status, Settlement::balances($lawyer->id)['held']]);
        $this->actingAs($client)->get(parse_url($location, PHP_URL_PATH))->assertOk()->assertSee('View receipt'); // revisiting a paid order never charges again
        $this->assertSame(1, DB::table('payment_events')->where('type', 'payment.succeeded')->where('payment_order_id', DB::table('payment_orders')->where('purpose', 'booking')->value('id'))->count());
    }

    public function test_lawyer_filters_bookings_and_adds_the_booker_as_a_client(): void
    {
        [$lawyer, $client, $slot] = $this->consultation();
        [$ref] = $this->book($client, $slot);
        $this->pay($client, $ref);
        $booking = DB::table('bookings')->value('id');

        $this->actingAs($lawyer)->get('/bookings')->assertOk()->assertSee($client->name)->assertSee('Create your practice');
        $this->actingAs($lawyer)->get('/bookings?when=upcoming&status=confirmed&mode=online')->assertOk()->assertSee($client->name);
        $this->actingAs($lawyer)->get('/bookings?when=past')->assertOk()->assertSee('No bookings match these filters.');
        $day = now()->addDays(2)->timezone(config('workspace.display_timezone'))->toDateString();
        $this->actingAs($lawyer)->get("/bookings?date=$day")->assertOk()->assertSee($client->name);

        $practice = DB::table('practices')->insertGetId(['name' => 'Desk firm', 'owner_id' => $lawyer->id, 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('memberships')->insert(['practice_id' => $practice, 'user_id' => $lawyer->id, 'role' => 'firm_administrator', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($lawyer)->post("/bookings/$booking/add-client")->assertStatus(403); // no plan yet
        $order = $this->ref($this->actingAs($lawyer)->post("/practices/$practice/billing/checkout", ['plan_id' => $this->plan()])->headers->get('Location'));
        $this->pay($lawyer, $order);

        $this->actingAs($this->approvedLawyer())->post("/bookings/$booking/add-client")->assertStatus(404); // someone else's booking
        $this->actingAs($client)->post("/bookings/$booking/add-client")->assertStatus(404);
        $this->actingAs($lawyer)->post("/bookings/$booking/add-client")->assertRedirect();
        $this->actingAs($lawyer)->post("/bookings/$booking/add-client")->assertRedirect();
        $records = DB::table('practice_clients')->where('practice_id', $practice)->get();
        $this->assertCount(1, $records);
        $this->assertNull($records[0]->portal_user_id); // the Client has not confirmed yet
        $this->actingAs($lawyer)->get('/bookings')->assertSee('waiting for them to confirm');

        $this->actingAs($client)->post("/client-links/{$records[0]->id}/confirm")->assertRedirect();
        $this->actingAs($lawyer)->get('/bookings')->assertSee('Already your client');
    }

    public function test_only_publicly_listed_lawyers_can_be_booked(): void
    {
        [$lawyer, $client, $slot] = $this->consultation();
        DB::table('lawyer_profiles')->where('user_id', $lawyer->id)->update(['visible' => false]);
        $this->actingAs($client)->post("/slots/$slot/book")->assertStatus(404);
        DB::table('lawyer_profiles')->where('user_id', $lawyer->id)->update(['visible' => true]);
        $this->actingAs($this->account('client', false))->post("/slots/$slot/book")->assertStatus(403);
        $this->actingAs($client)->post("/slots/$slot/book")->assertRedirect();
    }

    public function test_demo_consultation_command_is_local_only_and_opens_a_bookable_slot(): void
    {
        $lawyer = $this->approvedLawyer();
        $this->artisan('platform:demo-consultation', ['email' => $lawyer->email, '--fee' => 750])->assertSuccessful();
        $slot = DB::table('availability_slots')->where('user_id', $lawyer->id)->first();
        $this->assertSame(75000, (int) $slot->fee_minor);
        $this->actingAs($this->account('client'))->post("/slots/{$slot->id}/book")->assertRedirect();

        config(['workspace.payments_driver' => 'none']);
        $this->artisan('platform:demo-consultation', ['email' => $lawyer->email])->assertFailed();
    }

    public function test_admin_decides_which_plan_versions_are_offered(): void
    {
        [$owner, $practice] = $this->bareFirm();
        $plan = DB::table('subscription_plans')->insertGetId(['name' => 'Draft plan', 'term' => 'monthly', 'price_minor' => 100000, 'currency' => 'INR', 'lawyer_seats' => 2, 'active' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($owner)->get("/practices/$practice/billing")->assertOk()->assertDontSee('Draft plan');
        $this->actingAs($owner)->post("/practices/$practice/billing/checkout", ['plan_id' => $plan])->assertStatus(404);

        $admin = $this->account('admin');
        $this->actingAs($admin)->post(self::ADMIN."/plans/$plan/activate")->assertRedirect();
        $this->actingAs($owner)->get("/practices/$practice/billing")->assertOk()->assertSee('Draft plan')->assertSee('Pay for this plan');
        $this->actingAs($admin)->post(self::ADMIN."/plans/$plan/deactivate")->assertRedirect();
        $this->actingAs($owner)->get("/practices/$practice/billing")->assertDontSee('Pay for this plan');
        $this->assertSame(2, DB::table('audit_events')->whereIn('action', ['plan.activated', 'plan.deactivated'])->count());
    }

    // ---- PAY-20..22 and ADM-02: finance screens ---------------------------------

    /** A lawyer who completed a consultation and has a verified account with money available. */
    private function earner(): array
    {
        [$lawyer, $client, $slot] = $this->consultation(50000);
        [$ref, , $booking] = $this->book($client, $slot);
        $this->pay($client, $ref);
        $this->finished($booking->id);
        $this->actingAs($client)->post("/bookings/{$booking->id}/respond", ['response' => 'completed']);
        $this->actingAs($lawyer)->post("/bookings/{$booking->id}/respond", ['response' => 'completed']);
        $this->actingAs($lawyer)->post('/earnings/beneficiary', ['holder_name' => 'A Lawyer', 'account_number' => '123456780000', 'ifsc' => 'ICIC0000001']);

        return [$lawyer, $client, $booking];
    }

    public function test_payout_screen_reconcile_retry_and_hold_are_audited_and_safe(): void
    {
        [$lawyer] = $this->earner();
        $admin = $this->account('admin');
        $this->actingAs($lawyer)->post('/earnings/withdraw', ['amount' => '100', 'token' => (string) Str::uuid()])->assertRedirect();
        $failed = DB::table('payouts')->where('status', 'failed')->first();
        $this->assertNotNull($failed);

        $this->actingAs($admin)->get(self::ADMIN.'/payouts')->assertOk()->assertSee('Retry payout');
        $this->actingAs($admin)->post(self::ADMIN."/payouts/{$failed->id}/retry")->assertRedirect();
        $count = DB::table('payouts')->count();
        $this->assertSame(2, $count);
        $this->actingAs($admin)->post(self::ADMIN."/payouts/{$failed->id}/retry")->assertRedirect(); // same click again: same retry, no second payout
        $this->assertSame($count, DB::table('payouts')->count());
        $this->assertSame(2, DB::table('audit_events')->where('action', 'payout.retried')->count()); // each click is audited

        // unknown outcome -> manual resolution needs an administrator, keeps who and why
        $this->actingAs($lawyer)->post('/earnings/beneficiary', ['holder_name' => 'A Lawyer', 'account_number' => '123456789999', 'ifsc' => 'ICIC0000001']);
        $this->actingAs($lawyer)->post('/earnings/withdraw', ['amount' => '100', 'token' => (string) Str::uuid()])->assertRedirect();
        $unknown = DB::table('payouts')->where('status', 'unknown')->first();
        $this->assertNotNull($unknown);
        $this->actingAs($lawyer)->post(self::ADMIN."/payouts/{$unknown->id}/reconcile", ['outcome' => 'paid'])->assertStatus(403);
        $this->actingAs($admin)->post(self::ADMIN."/payouts/{$unknown->id}/reconcile", ['outcome' => 'paid', 'note' => 'Bank statement line 42'])->assertRedirect();
        $row = DB::table('payouts')->find($unknown->id);
        $this->assertSame(['paid', 'Bank statement line 42', $admin->id], [$row->status, $row->resolution_note, (int) $row->resolved_by]);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'payout.reconciled_paid')->count());

        // hold stops withdrawals; releasing restores them
        $this->actingAs($admin)->post(self::ADMIN."/payout-holds/{$lawyer->id}", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(self::ADMIN."/payout-holds/{$lawyer->id}", ['reason' => 'Dispute under review'])->assertRedirect();
        $this->actingAs($lawyer)->post('/earnings/withdraw', ['amount' => '100', 'token' => (string) Str::uuid()])->assertStatus(409);
        $this->actingAs($admin)->get(self::ADMIN.'/payouts')->assertSee('Dispute under review');
        $this->actingAs($admin)->post(self::ADMIN."/payout-holds/{$lawyer->id}/release")->assertRedirect();
        $this->actingAs($admin)->post(self::ADMIN."/payout-holds/{$lawyer->id}/release")->assertStatus(409);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'payout.hold_released')->count());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'payout.hold_set')->count());
    }

    public function test_refund_queue_lists_and_drives_the_two_step_refund(): void
    {
        [$lawyer, $client, $slot] = $this->consultation(50000);
        [$ref, $order, $booking] = $this->book($client, $slot);
        $this->pay($client, $ref);
        $this->actingAs($client)->post("/bookings/{$booking->id}/cancel", ['reason' => 'Cannot attend this consultation'])->assertRedirect();
        $refund = DB::table('refunds')->first();
        $this->assertSame('requested', $refund->status);
        $admin = $this->account('admin');
        $this->actingAs($admin)->get(self::ADMIN.'/refunds')->assertOk()->assertSee($ref)->assertSee('Approve');
        $this->actingAs($admin)->get(self::ADMIN.'/refunds?status=processed')->assertOk()->assertDontSee($ref);
        $this->actingAs($admin)->post(self::ADMIN."/refunds/{$refund->id}/approve")->assertRedirect();
        $this->actingAs($admin)->get(self::ADMIN.'/refunds')->assertSee('Send to provider');
        $this->actingAs($admin)->post(self::ADMIN."/refunds/{$refund->id}/process")->assertRedirect();
        $this->assertSame('processed', DB::table('refunds')->value('status'));
    }

    public function test_reconciliation_is_clean_after_normal_flows_and_flags_damage(): void
    {
        [$lawyer, , $booking] = $this->earner();
        $admin = $this->account('admin');
        $this->actingAs($admin)->get(self::ADMIN.'/reconciliation')->assertOk()->assertSee('All internal checks agree')->assertSee('not proof that the bank agrees');
        $this->assertSame(0, Reconciliation::problems(Reconciliation::run()));

        DB::table('ledger_entries')->where('reference', "booking:{$booking->id}:release-in")->delete(); // damage: release without its posting
        DB::table('payment_orders')->where('id', $booking->payment_order_id)->update(['tax_minor' => 1]); // damage: amount no longer base + tax
        $report = collect(Reconciliation::run())->keyBy('check');
        $this->assertSame(1, $report['Released booking has release postings']['count']);
        $this->assertSame(1, $report['Order amount is base plus tax']['count']);
        $this->actingAs($admin)->get(self::ADMIN.'/reconciliation')->assertSee('need attention')->assertSee("booking #{$booking->id}");
    }

    public function test_csv_reports_are_capability_gated_audited_and_formula_safe(): void
    {
        [$lawyer, $client, $booking] = $this->earner();
        DB::table('users')->where('id', $client->id)->update(['name' => '=HYPERLINK("http://evil")']);
        $admin = $this->account('admin');
        $r = $this->actingAs($admin)->get(self::ADMIN.'/reports/orders.csv');
        $r->assertOk();
        $this->assertStringContainsString('text/csv', $r->headers->get('Content-Type'));
        $body = $r->streamedContent();
        $this->assertStringContainsString('reference,purpose,status,payer_id,payer_email,base_inr', $body);
        $this->assertStringContainsString('500.00', $body);
        $accounts = $this->actingAs($admin)->get(self::ADMIN.'/reports/accounts.csv')->streamedContent();
        $this->assertStringContainsString("\"'=HYPERLINK", $accounts);
        $this->assertStringNotContainsString(',=HYPERLINK', $accounts);
        $ledger = $this->actingAs($admin)->get(self::ADMIN.'/reports/ledger.csv?from=2000-01-01&to=2100-01-01')->streamedContent();
        $this->assertStringContainsString('booking_paid', $ledger);
        $this->assertStringContainsString('-', $ledger); // negative amounts stay numbers
        $this->assertStringNotContainsString("'-", $ledger);
        $this->actingAs($admin)->get(self::ADMIN.'/reports/nothing.csv')->assertForbidden();
        $this->assertSame(3, DB::table('audit_events')->where('action', 'report.exported')->count());

        $support = $this->account('admin');
        DB::table('users')->where('id', $support->id)->update(['admin_role' => 'support_executive', 'admin_capabilities' => json_encode(['manage_accounts'])]);
        $this->actingAs($support->fresh())->get(self::ADMIN.'/reports/orders.csv')->assertForbidden();
        $this->actingAs($support->fresh())->get(self::ADMIN.'/reports/accounts.csv')->assertOk();
        $this->actingAs($support->fresh())->get(self::ADMIN.'/refunds')->assertForbidden();
        $this->actingAs($client)->get(self::ADMIN.'/reports')->assertForbidden();
    }
}
