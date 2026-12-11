<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Api\Api;
use HighEpsilon\Platform\Jobs\ScanStoredFile;
use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Support\Health;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** SEC-01: when the scanner or the queue misbehaves the system degrades safely: files stay unreadable, nothing is lost, the problem is visible. */
class WorkerFailureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['workspace.payments_driver' => 'simulated']);
        $this->artisan('platform:demo-data')->assertSuccessful();
    }

    private function owner(): User
    {
        return User::where('account_type', 'lawyer')->where('email', 'like', '%@demo.highepsilon.test')->firstOrFail();
    }

    private function file(string $status, ?string $age = null): int
    {
        $owner = $this->owner();
        $path = 'private/test-'.uniqid().'.pdf';
        \Storage::disk('local')->put($path, '%PDF-1.4 test');

        return DB::table('stored_files')->insertGetId(['owner_id' => $owner->id, 'scope' => 'personal', 'path' => $path, 'original_name' => 'a.pdf', 'mime' => 'application/pdf', 'size' => 13,
            'sha256' => str_repeat('a', 64), 'scan_status' => $status, 'created_at' => $age ?? now(), 'updated_at' => $age ?? now()]);
    }

    private function headers(): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$this->owner()->createToken('t')->plainTextToken, Api::PAGE_HEADER => '1'];
    }

    public function test_missing_scanner_leaves_the_file_unreadable(): void
    {
        config(['credentials.scanner_binary' => null]);
        $id = $this->file('pending_scan');
        (new ScanStoredFile($id))->handle();
        $this->assertSame('scanner_unavailable', DB::table('stored_files')->where('id', $id)->value('scan_status'));
        $this->get('/api/v1/files/'.$id, $this->headers())->assertStatus(409);
    }

    public function test_job_that_keeps_failing_ends_unreadable_not_clean_and_retries_slowly(): void
    {
        $id = $this->file('pending_scan');
        $job = new ScanStoredFile($id);
        $this->assertSame(3, $job->tries);
        $this->assertSame([10, 60], $job->backoff());
        $job->failed(new \RuntimeException('scanner crashed'));
        $this->assertSame('scanner_unavailable', DB::table('stored_files')->where('id', $id)->value('scan_status'));
        $this->get('/api/v1/files/'.$id, $this->headers())->assertStatus(409);
    }

    public function test_a_failure_never_downgrades_a_finished_verdict(): void
    {
        $clean = $this->file('clean');
        $rejected = $this->file('rejected');
        (new ScanStoredFile($clean))->failed(new \RuntimeException('x'));
        (new ScanStoredFile($rejected))->failed(new \RuntimeException('x'));
        $this->assertSame('clean', DB::table('stored_files')->where('id', $clean)->value('scan_status'));
        $this->assertSame('rejected', DB::table('stored_files')->where('id', $rejected)->value('scan_status'));
        config(['credentials.scanner_binary' => '/does/not/exist']);
        (new ScanStoredFile($clean))->handle(); // already decided: not scanned again
        $this->assertSame('clean', DB::table('stored_files')->where('id', $clean)->value('scan_status'));
    }

    public function test_rescan_command_requeues_only_old_waiting_files_and_does_not_storm(): void
    {
        Queue::fake();
        $old = $this->file('pending_scan', now()->subHour()->toDateTimeString());
        $this->file('pending_scan'); // just uploaded: left alone
        $this->file('clean', now()->subHour()->toDateTimeString());
        $stuck = $this->file('scanner_unavailable', now()->subHour()->toDateTimeString());
        $this->artisan('platform:rescan-files')->expectsOutputToContain('2 file(s) queued')->assertSuccessful();
        Queue::assertPushed(ScanStoredFile::class, 2);
        $this->artisan('platform:rescan-files')->expectsOutputToContain('0 file(s) queued')->assertSuccessful(); // timestamps pushed forward
        $this->assertNotSame(now()->subHour()->format('Y-m-d H'), substr((string) DB::table('stored_files')->where('id', $old)->value('updated_at'), 0, 13));
        $this->assertContains($stuck, DB::table('stored_files')->pluck('id')->all());
    }

    public function test_health_shows_a_stalled_queue_failed_jobs_and_the_scan_backlog(): void
    {
        config(['queue.default' => 'database']);
        $this->file('pending_scan', now()->subHours(2)->toDateTimeString());
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time() - 3600]);
        DB::table('failed_jobs')->insert(['uuid' => (string) \Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'X']), 'exception' => 'x', 'failed_at' => now()]);
        $checks = collect(Health::checks(false))->keyBy('name');
        $this->assertSame('warn', $checks['Queue worker']['status']);
        $this->assertStringContainsString('waited over 15 minutes', $checks['Queue worker']['detail']);
        $this->assertStringContainsString('failed in the last 24 hours', $checks['Queue worker']['detail']);
        $this->assertSame('warn', $checks['File scan backlog']['status']);
        $this->assertArrayHasKey('Push notifications', $checks);
        $this->assertArrayHasKey('Payments', $checks);
    }

    public function test_dashboard_status_panel_is_for_staff_who_can_see_health(): void
    {
        $admin = User::where('account_type', 'admin')->first() ?? tap(new User(['name' => 'Ops', 'email' => 'ops@highepsilon.test', 'password' => 'Abcdefgh1234']), fn ($u) => $u->forceFill(['account_type' => 'admin', 'admin_role' => 'super_admin', 'account_status' => 'active', 'email_verified_at' => now()])->save());
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('System status')->assertSee('Open system health');
    }
}
