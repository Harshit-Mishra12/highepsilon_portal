<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Payments\Settlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** The local demo cast must be complete, repeatable and refused when the payment simulator is off. */
class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_demo_cast_covers_lawyers_clients_and_booking_states(): void
    {
        config(['workspace.payments_driver' => 'simulated']);
        $this->artisan('platform:demo-data')->assertSuccessful();

        $this->assertSame(6, DB::table('users')->where('account_type', 'lawyer')->where('email', 'like', '%@demo.highepsilon.test')->count());
        $this->assertSame(6, DB::table('users')->where('account_type', 'client')->where('email', 'like', '%@demo.highepsilon.test')->count());
        $this->assertSame(6, DB::table('lawyer_applications')->where('status', 'approved')->count());
        $this->assertSame(6, DB::table('lawyer_profiles')->where(['status' => 'published', 'visible' => true])->count());
        $this->assertGreaterThanOrEqual(18, DB::table('availability_slots')->where('status', 'open')->count());
        $this->assertEqualsCanonicalizing(['confirmed' => 1, 'completed' => 1, 'needs_resolution' => 1, 'pending_payment' => 1], DB::table('bookings')->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->all());
        $released = DB::table('bookings')->where('status', 'completed')->first();
        $this->assertSame((int) $released->lawyer_net_minor, Settlement::balances($released->lawyer_id)['available']);
        $this->assertSame(1, DB::table('legal_cases')->where('reference', 'DEMO-100')->count());

        $before = DB::table('users')->count();
        $this->artisan('platform:demo-data')->assertSuccessful();
        $this->assertSame($before, DB::table('users')->count());
        $this->assertSame(4, DB::table('bookings')->count());
    }

    public function test_demo_cast_is_refused_without_the_simulator(): void
    {
        config(['workspace.payments_driver' => 'none']);
        $this->artisan('platform:demo-data')->assertFailed();
        $this->assertSame(0, DB::table('users')->count());
    }
}
