<?php

namespace Tests\Feature;

use App\Http\Controllers\OperationsController;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Entitlements;
use HighEpsilon\Platform\Support\Health;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** SA-03 plan terms and seat capacity, SA-05 audit log and system health, SA-02 page rates. */
class OperationsControlsTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function planAdmin()
    {
        return $this->account('admin');
    }

    // ---- SA-03 ---------------------------------------------------------------

    public function test_recording_a_plan_is_off_until_the_owner_approves_it(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $admin = $this->planAdmin();
        $payload = ['lawyer_seats' => 5, 'expires_on' => now()->addMonth()->toDateString(), 'payment_reference' => 'BANK-REF-1', 'reason' => 'Verified bank receipt', 'confirm_verified' => 1];

        $this->actingAs($admin)->post("/practices/$practice/plan", $payload)->assertForbidden();
        $this->assertSame(3, (int) DB::table('practice_entitlements')->where('practice_id', $practice)->value('lawyer_seats'));
    }

    public function test_recorded_terms_keep_history_and_audit_and_need_a_reference(): void
    {
        config(['workspace.admin_plan_assignment' => true]);
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $admin = $this->planAdmin();
        $payload = ['lawyer_seats' => 5, 'expires_on' => now()->addMonth()->toDateString(), 'payment_reference' => 'BANK-REF-1', 'reason' => 'Verified bank receipt', 'confirm_verified' => 1];

        $this->actingAs($admin)->post("/practices/$practice/plan", array_merge($payload, ['payment_reference' => '']))->assertSessionHasErrors('payment_reference');
        $this->actingAs($admin)->post("/practices/$practice/plan", array_merge($payload, ['confirm_verified' => 0]))->assertSessionHasErrors('confirm_verified');
        $this->actingAs($admin)->post("/practices/$practice/plan", array_merge($payload, ['expires_on' => now()->subDay()->toDateString()]))->assertSessionHasErrors('expires_on');
        $this->actingAs($admin)->post("/practices/$practice/plan", $payload)->assertRedirect();

        $this->assertSame(5, Entitlements::capacity($practice)['seats']);
        $history = DB::table('practice_entitlement_history')->where('practice_id', $practice)->first();
        $this->assertSame('upgraded', $history->action);
        $this->assertSame('BANK-REF-1', $history->payment_reference);
        $this->assertSame($admin->id, (int) $history->actor_id);
        $this->assertTrue(DB::table('audit_events')->where(['action' => 'plan.upgraded', 'practice_id' => $practice])->exists());
        $this->actingAs($admin)->get('/practices')->assertOk();
    }

    public function test_a_downgrade_cannot_go_below_seats_in_use_plus_reserved(): void
    {
        config(['workspace.admin_plan_assignment' => true]);
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner, 3);
        $this->member($practice, 'junior_lawyer');
        $admin = $this->planAdmin();
        $term = now()->addMonth()->endOfDay();

        $this->actingAs($admin)->post("/practices/$practice/plan", ['lawyer_seats' => 1, 'expires_on' => $term->toDateString(), 'payment_reference' => 'REF-DOWN', 'reason' => 'Attempt to shrink', 'confirm_verified' => 1])
            ->assertStatus(409);
        $this->assertSame(3, Entitlements::capacity($practice)['seats']);
        $this->assertSame(0, DB::table('practice_entitlement_history')->where('practice_id', $practice)->count());

        $this->assertSame('downgraded', Entitlements::record($admin, $practice, 2, $term, 'REF-OK', 'Two seats are enough'));
        $this->assertSame(0, Entitlements::capacity($practice)['available']);
    }

    public function test_pending_invitations_count_against_a_downgrade(): void
    {
        config(['workspace.admin_plan_assignment' => true]);
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner, 3);
        DB::table('team_invitations')->insert(['practice_id' => $practice, 'invited_by' => $owner->id, 'email' => 'junior@example.test', 'role' => 'junior_lawyer', 'status' => 'pending',
            'reserves_seat' => true, 'expires_at' => now()->addDays(3), 'created_at' => now(), 'updated_at' => now()]);
        $admin = $this->planAdmin();
        $payload = ['lawyer_seats' => 1, 'expires_on' => now()->addMonth()->toDateString(), 'payment_reference' => 'REF-LOW', 'reason' => 'Attempt below committed', 'confirm_verified' => 1];

        $this->actingAs($admin)->post("/practices/$practice/plan", $payload)->assertStatus(409);
        $this->assertSame('upgraded', Entitlements::record($admin, $practice, 4, now()->addMonth(), 'REF-UP', 'Add a seat'));
        $this->assertSame(2, Entitlements::capacity($practice)['available']);
        $this->assertSame('downgraded', Entitlements::record($admin, $practice, 2, now()->addMonth(), 'REF-DN', 'Back to two'));
        $this->assertSame(0, Entitlements::capacity($practice)['available']);
    }

    public function test_the_term_must_end_in_the_future(): void
    {
        config(['workspace.admin_plan_assignment' => true]);
        $practice = $this->practiceFor($this->approvedLawyer());
        $this->expectException(HttpException::class);
        Entitlements::record($this->planAdmin(), $practice, 3, now()->subDay(), 'REF', 'Past term');
    }

    public function test_capacity_reports_states_and_missing_terms(): void
    {
        $owner = $this->approvedLawyer();
        $practice = DB::table('practices')->insertGetId(['name' => 'Bare', 'owner_id' => $owner->id, 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('none', Entitlements::capacity($practice)['state']);
        $withTerm = $this->practiceFor($owner);
        $this->assertSame('active', Entitlements::capacity($withTerm)['state']);
        DB::table('practice_entitlements')->where('practice_id', $withTerm)->update(['expires_at' => now()->subHour()]);
        $this->assertSame('expired', Entitlements::capacity($withTerm)['state']);
    }

    // ---- SA-05 ---------------------------------------------------------------

    public function test_audit_events_cannot_be_changed_or_deleted(): void
    {
        if (DB::getDriverName() !== 'mysql' || count(DB::select("SHOW TRIGGERS WHERE `Table` = 'audit_events'")) < 2) {
            $this->markTestSkipped('Append-only triggers are not installed on this database.');
        }
        Audit::record(null, 'test.event', 'thing', 1);
        $id = DB::table('audit_events')->value('id');
        foreach ([fn () => DB::table('audit_events')->where('id', $id)->update(['action' => 'changed']), fn () => DB::table('audit_events')->where('id', $id)->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('The audit log accepted a change.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }
        $this->assertSame('test.event', DB::table('audit_events')->where('id', $id)->value('action'));
    }

    public function test_audit_records_role_and_infers_the_practice(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        Audit::record($owner->id, 'practice.thing', 'practice', $practice);
        Audit::record($owner->id, 'other.thing', 'case', 'x');
        $admin = $this->planAdmin();
        Audit::record($admin->id, 'admin.thing', 'setting', 'k');
        $first = DB::table('audit_events')->where('action', 'practice.thing')->first();
        $this->assertSame('lawyer', $first->actor_role);
        $this->assertSame($practice, (int) $first->practice_id);
        $this->assertNull(DB::table('audit_events')->where('action', 'other.thing')->value('practice_id'));
        $this->assertNotNull(DB::table('audit_events')->where('action', 'admin.thing')->value('actor_role'));
    }

    public function test_audit_page_filters_and_exports_csv_with_an_audit_trail(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        Audit::record($owner->id, 'practice.alpha', 'practice', $practice);
        Audit::record($owner->id, 'file.beta', 'file', 5);
        $admin = $this->planAdmin();

        $this->actingAs($admin)->get('/audit')->assertOk()->assertSee('practice.alpha')->assertSee('file.beta');
        $this->actingAs($admin)->get('/audit?action=practice.')->assertOk()->assertSee('practice.alpha')->assertDontSee('file.beta');
        $this->actingAs($admin)->get('/audit?practice='.$practice)->assertOk()->assertSee('practice.alpha');

        $csv = $this->actingAs($admin)->get('/audit?format=csv&action=file.&from='.now()->subDay()->toDateString().'&to='.now()->addDay()->toDateString());
        $csv->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringContainsString('file.beta', $body);
        $this->assertStringNotContainsString('practice.alpha', $body);
        $this->assertStringContainsString('time_ist', $body);
        $this->assertTrue(DB::table('audit_events')->where(['action' => 'audit.exported', 'actor_id' => $admin->id])->exists());
    }

    public function test_audit_page_needs_the_audit_capability(): void
    {
        $user = $this->account('admin');
        $user->forceFill(['admin_role' => 'support_executive', 'admin_capabilities' => json_encode(['support'])])->save();
        $this->actingAs($user)->get('/audit')->assertForbidden();
        $this->actingAs($user)->get('/health')->assertForbidden();
        $this->actingAs($user)->get('/rates')->assertForbidden();
        $this->actingAs($this->approvedLawyer())->get('/audit')->assertStatus(403);
    }

    public function test_health_checks_never_report_unconfigured_services_as_healthy(): void
    {
        config(['credentials.scanner_binary' => null, 'mail.default' => 'log', 'broadcasting.default' => 'log']);
        $checks = collect(Health::checks(false))->keyBy('name');
        $this->assertSame('ok', $checks['Database']['status']);
        $this->assertSame('fail', $checks['Malware scanner']['status']);
        $this->assertSame('warn', $checks['Email']['status']);
        $this->assertSame('warn', $checks['Live chat']['status']);
        $this->assertSame('warn', $checks['Backup']['status']);
        $this->assertSame('warn', $checks['Scheduler']['status']);
        $this->assertSame('fail', Health::worst(Health::checks(false)));
    }

    public function test_backup_and_scheduler_heartbeats_drive_status(): void
    {
        $this->artisan('platform:record-backup', ['--note' => 'nightly'])->assertSuccessful();
        $this->assertSame('ok', collect(Health::checks(false))->firstWhere('name', 'Backup')['status']);
        DB::table('operations_heartbeats')->where('name', 'backup')->update(['recorded_at' => now()->subHours(40)]);
        $this->assertSame('warn', collect(Health::checks(false))->firstWhere('name', 'Backup')['status']);
        $this->artisan('platform:record-backup', ['--failed' => true, '--note' => 'disk full'])->assertSuccessful();
        $this->assertSame('fail', collect(Health::checks(false))->firstWhere('name', 'Backup')['status']);

        $this->artisan('platform:send-reminders')->assertSuccessful();
        $this->assertSame('ok', collect(Health::checks(false))->firstWhere('name', 'Scheduler')['status']);
        DB::table('operations_heartbeats')->where('name', 'scheduler')->update(['recorded_at' => now()->subMinutes(30)]);
        $this->assertSame('warn', collect(Health::checks(false))->firstWhere('name', 'Scheduler')['status']);
    }

    public function test_health_page_renders_without_leaking_secrets(): void
    {
        $this->actingAs($this->planAdmin())->get('/health')->assertOk()->assertSee('Database')->assertSee('Backup')
            ->assertDontSee(config('app.key'))->assertDontSee((string) config('database.connections.mysql.password'));
    }

    // ---- SA-02 page rates ----------------------------------------------------

    public function test_rates_are_versioned_validated_and_audited(): void
    {
        $admin = $this->planAdmin();
        $category = array_key_first(OperationsController::RATE_CATEGORIES);
        $good = ['category' => $category, 'amount' => '12.50', 'tax_percent' => 18, 'effective_from' => now()->toDateString(), 'note' => 'Draft rate'];

        $this->actingAs($admin)->post('/rates', array_merge($good, ['amount' => 'abc']))->assertSessionHasErrors('amount');
        $this->actingAs($admin)->post('/rates', array_merge($good, ['category' => 'nonsense']))->assertSessionHasErrors('category');
        $this->actingAs($admin)->post('/rates', array_merge($good, ['effective_from' => now()->subDay()->toDateString()]))->assertSessionHasErrors('effective_from');
        $this->actingAs($admin)->post('/rates', $good)->assertRedirect();
        $this->actingAs($admin)->post('/rates', array_merge($good, ['amount' => '15']))->assertRedirect();

        $this->assertSame(2, DB::table('category_rates')->where('category', $category)->count());
        $this->assertSame([1250, 1500], DB::table('category_rates')->orderBy('id')->pluck('rate_minor')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(2, DB::table('audit_events')->where('action', 'rate.version_created')->count());
        $this->actingAs($admin)->get('/rates')->assertOk();
    }
}
