<?php

namespace Tests\Feature;

use App\Jobs\ScanCredential;
use App\Models\User;
use App\Notifications\VerifyAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $type = 'lawyer', bool $verified = true): User
    {
        $user = User::factory()->create();
        $user->forceFill(['account_type' => $type, 'account_status' => $verified ? 'active' : 'unverified',
            'email_verified_at' => $verified ? now() : null])->save();

        return $user;
    }

    private function application(User $user): int
    {
        return DB::table('lawyer_applications')->insertGetId(['user_id' => $user->id, 'reference' => fake()->uuid(),
            'status' => 'submitted', 'revision' => 1, 'bar_council' => 'Test council', 'enrolment_number' => 'TEST123',
            'practice_name' => 'Test practice', 'city' => 'Lucknow', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_registration_cannot_self_assign_admin_or_active_status(): void
    {
        Notification::fake();
        $payload = ['name' => 'Test User', 'email' => 'test@example.test', 'mobile' => '1234567890',
            'password' => 'Foundation12345', 'password_confirmation' => 'Foundation12345', 'account_type' => 'admin'];
        $this->postJson('/api/v1/register', $payload)->assertUnprocessable();
        $this->postJson('/api/v1/register', [...$payload, 'account_type' => 'client', 'account_status' => 'active', 'public_id' => 'FAKE'])
            ->assertCreated()->assertJsonPath('user.account_status', 'unverified')->assertJsonPath('user.public_id', null);
        Notification::assertSentTo(User::first(), VerifyAccount::class);
    }

    public function test_verification_activates_once_without_client_admin_approval(): void
    {
        $user = $this->account('client', false);
        $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->getJson($link)->assertOk();
        $identity = $user->fresh()->public_id;
        $this->assertStringStartsWith('CLI-', $identity);
        $this->assertSame('active', $user->fresh()->account_status);
        $this->getJson($link)->assertConflict();
        $this->assertSame($identity, $user->fresh()->public_id);
        $this->assertDatabaseCount('lawyer_applications', 0);
    }

    public function test_expired_or_tampered_link_cannot_activate(): void
    {
        $user = $this->account('lawyer', false);
        $link = URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->getJson($link)->assertForbidden();
        $this->getJson($link.'&modified=1')->assertForbidden();
        $this->assertNull($user->fresh()->public_id);
    }

    public function test_unverified_users_cannot_submit_professional_details(): void
    {
        $this->actingAs($this->account('lawyer', false))->postJson('/api/v1/lawyer/application', [])->assertForbidden();
    }

    public function test_clients_cannot_submit_lawyer_applications_or_review(): void
    {
        $this->actingAs($this->account('client'))->postJson('/api/v1/lawyer/application', [])->assertForbidden();
        $this->getJson('/api/v1/admin/applications')->assertForbidden();
    }

    public function test_correction_keeps_reference_identity_and_review_history(): void
    {
        $lawyer = $this->account();
        $id = $this->application($lawyer);
        $reference = DB::table('lawyer_applications')->find($id)->reference;
        $this->actingAs($this->account('admin'))->postJson("/api/v1/admin/applications/$id/decision",
            ['decision' => 'more_information', 'reason' => 'Please correct the council details.', 'revision' => 1])->assertOk();
        $this->actingAs($lawyer)->postJson('/api/v1/lawyer/application', ['bar_council' => 'Corrected council',
            'enrolment_number' => 'NEW123', 'practice_name' => 'Test practice', 'city' => 'Lucknow'])->assertCreated();
        $this->assertDatabaseHas('lawyer_applications', ['id' => $id, 'reference' => $reference, 'revision' => 2, 'status' => 'submitted']);
        $this->assertDatabaseCount('application_reviews', 1);
        $this->assertDatabaseCount('lawyer_applications', 1);
    }

    public function test_incomplete_credential_review_cannot_be_approved(): void
    {
        $id = $this->application($this->account());
        $this->actingAs($this->account('admin'))->postJson("/api/v1/admin/applications/$id/decision",
            ['decision' => 'approved', 'reason' => 'Attempt premature approval.', 'revision' => 1])->assertConflict();
        $this->assertDatabaseHas('lawyer_applications', ['id' => $id, 'status' => 'submitted']);
    }

    public function test_stale_decision_does_not_overwrite_a_previous_review(): void
    {
        $id = $this->application($this->account());
        $this->actingAs($this->account('admin'));
        $payload = ['decision' => 'rejected', 'reason' => 'The supplied information needs verification.', 'revision' => 1];
        $this->postJson("/api/v1/admin/applications/$id/decision", $payload)->assertOk();
        $this->postJson("/api/v1/admin/applications/$id/decision", $payload)->assertConflict();
        $this->assertDatabaseCount('application_reviews', 1);
    }

    public function test_practice_data_requires_membership_approval_and_verified_entitlement(): void
    {
        $lawyer = $this->account();
        $practice = DB::table('practices')->insertGetId(['name' => 'Practice A']);
        $other = DB::table('practices')->insertGetId(['name' => 'Practice B']);
        $this->actingAs($lawyer)->getJson("/api/v1/practices/$practice")->assertNotFound();
        DB::table('memberships')->insert(['practice_id' => $practice, 'user_id' => $lawyer->id, 'role' => 'firm_administrator', 'status' => 'active']);
        $this->getJson("/api/v1/practices/$practice")->assertForbidden();
        $id = $this->application($lawyer);
        DB::table('lawyer_applications')->where('id', $id)->update(['status' => 'approved']); // Isolated test fixture, not a production approval API.
        $this->getJson("/api/v1/practices/$practice")->assertForbidden();
        DB::table('practice_entitlements')->insert(['practice_id' => $practice, 'lawyer_seats' => 1,
            'verified_payment_reference' => 'TEST-ONLY-PAYMENT', 'starts_at' => now()->subDay(), 'expires_at' => now()->addDay()]);
        $this->getJson("/api/v1/practices/$practice")->assertOk()->assertJsonPath('practice.name', 'Practice A');
        $this->getJson("/api/v1/practices/$other")->assertNotFound();
        $lawyer->forceFill(['account_status' => 'suspended'])->save();
        $this->getJson("/api/v1/practices/$practice")->assertForbidden();
    }

    public function test_login_and_logout_do_not_expose_password(): void
    {
        $user = $this->account('client');
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonMissingPath('user.password');
        $this->postJson('/api/v1/logout')->assertOk();
        $this->getJson('/api/v1/admin/applications')->assertUnauthorized();
    }

    public function test_anonymous_request_cannot_access_practice_or_admin(): void
    {
        $this->getJson('/api/v1/practices/1')->assertUnauthorized();
        $this->getJson('/api/v1/admin/applications')->assertUnauthorized();
    }

    public function test_credential_upload_is_private_and_unscanned_content_cannot_be_read_or_approved(): void
    {
        Storage::fake('local');
        Queue::fake();
        $lawyer = $this->account();
        $id = $this->application($lawyer);
        $response = $this->actingAs($lawyer)->post('/api/v1/lawyer/credentials', ['credential' => UploadedFile::fake()->image('credential.png')], ['Accept' => 'application/json'])->assertCreated();
        $file = DB::table('credential_files')->find($response->json('id'));
        Storage::disk('local')->assertExists($file->path);
        $this->getJson('/api/v1/credentials/'.$file->id.'/download')->assertConflict();
        $this->actingAs($this->account())->getJson('/api/v1/applications/'.$id.'/credentials')->assertNotFound();
        $this->actingAs($this->account('admin'))->postJson("/api/v1/admin/applications/$id/decision",
            ['decision' => 'approved', 'reason' => 'Credentials checked.', 'revision' => 1])->assertConflict();
    }

    public function test_clean_credentials_allow_audited_approval_without_issuing_a_second_identity(): void
    {
        Storage::fake('local');
        $lawyer = $this->account();
        $lawyer->forceFill(['public_id' => 'LAW-TEST-IDENTITY'])->save();
        $id = $this->application($lawyer);
        Storage::disk('local')->put('credentials/test.pdf', '%PDF-test-only');
        DB::table('credential_files')->insert(['lawyer_application_id' => $id, 'revision' => 1,
            'path' => 'credentials/test.pdf', 'original_name' => 'test.pdf', 'scan_status' => 'clean']); // Explicit scanner-result fixture.
        $this->actingAs($this->account('admin'))->postJson("/api/v1/admin/applications/$id/decision",
            ['decision' => 'approved', 'reason' => 'Verified supporting documents under test checklist.', 'revision' => 1])->assertOk();
        $this->assertDatabaseHas('lawyer_applications', ['id' => $id, 'status' => 'approved']);
        $this->assertSame('LAW-TEST-IDENTITY', $lawyer->fresh()->public_id);
        $this->assertDatabaseHas('audit_events', ['action' => 'lawyer.approved', 'subject_id' => (string) $id]);
    }

    public function test_missing_scanner_fails_closed(): void
    {
        config(['credentials.scanner_binary' => null]);
        $id = $this->application($this->account());
        $file = DB::table('credential_files')->insertGetId(['lawyer_application_id' => $id, 'revision' => 1,
            'path' => 'credentials/pending.pdf', 'original_name' => 'pending.pdf', 'scan_status' => 'pending_scan']);
        (new ScanCredential($file))->handle();
        $this->assertDatabaseHas('credential_files', ['id' => $file, 'scan_status' => 'scanner_unavailable']);
    }

    public function test_password_reset_revokes_sessions_and_cannot_be_replayed(): void
    {
        $user = $this->account('client');
        DB::table('sessions')->insert(['id' => 'synthetic-old-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $token = Password::createToken($user);
        $data = ['email' => $user->email, 'token' => $token, 'password' => 'NewFoundation12345', 'password_confirmation' => 'NewFoundation12345'];
        $this->postJson('/api/v1/reset-password', $data)->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => 'synthetic-old-session']);
        $this->assertTrue(Hash::check($data['password'], $user->fresh()->password));
        $this->postJson('/api/v1/reset-password', $data)->assertUnprocessable();
    }
}
