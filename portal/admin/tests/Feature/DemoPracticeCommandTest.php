<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoPracticeCommandTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    public function test_demo_plan_needs_an_approved_lawyer_with_a_practice_and_is_marked_demo(): void
    {
        $pending = $this->account('lawyer');
        $this->application($pending);
        $this->artisan('platform:demo-practice', ['email' => $pending->email])->assertFailed();

        $lawyer = $this->approvedLawyer();
        $this->artisan('platform:demo-practice', ['email' => $lawyer->email])->assertFailed(); // no practice yet
        $practice = DB::table('practices')->insertGetId(['name' => 'Own practice', 'owner_id' => $lawyer->id, 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->artisan('platform:demo-practice', ['email' => $lawyer->email, '--seats' => 2])->assertSuccessful();
        $this->assertDatabaseHas('practices', ['id' => $practice, 'is_demo' => true]);
        $this->assertDatabaseHas('practice_entitlements', ['practice_id' => $practice, 'source' => 'local_demo', 'verified_payment_reference' => null, 'lawyer_seats' => 2]);
    }

    public function test_demo_plan_is_refused_outside_local_and_testing(): void
    {
        $lawyer = $this->approvedLawyer();
        $this->app['env'] = 'production';
        $this->artisan('platform:demo-practice', ['email' => $lawyer->email])->assertFailed();
        $this->assertDatabaseCount('practice_entitlements', 0);
    }
}
