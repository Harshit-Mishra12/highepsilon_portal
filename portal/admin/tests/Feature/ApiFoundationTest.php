<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Api\Links;
use HighEpsilon\Platform\Jobs\ScanCredential;
use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Notifications\VerifyAccount;
use HighEpsilon\Platform\Testing\FoundationFixtures;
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

/** Public REST API (/api/v1): token sign-in, registration, verification, recovery and access boundaries. */
class ApiFoundationTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    private function token(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    private function verifyLink(User $user, $expires): string
    {
        return URL::temporarySignedRoute('verification.verify', $expires, ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false);
    }

    public function test_registration_issues_a_token_and_cannot_self_assign_admin_or_active_status(): void
    {
        Notification::fake();
        $payload = ['name' => 'Test User', 'email' => 'test@example.test', 'mobile' => '1234567890',
            'password' => 'Foundation12345', 'password_confirmation' => 'Foundation12345', 'account_type' => 'admin'];
        $this->postJson('/api/v1/auth/register', $payload)->assertUnprocessable();
        $response = $this->postJson('/api/v1/auth/register', [...$payload, 'account_type' => 'client', 'account_status' => 'active', 'public_id' => 'FAKE'])
            ->assertCreated()->assertJsonPath('user.account_status', 'unverified')->assertJsonPath('user.public_id', null);
        $this->assertNotEmpty($response->json('token'));
        Notification::assertSentTo(User::first(), VerifyAccount::class);
        // The emailed link points at the Website, which forwards the same path to the API.
        $link = (new VerifyAccount)->toMail(User::first())->actionUrl;
        $this->assertStringStartsWith(rtrim(config('platform.website_url'), '/').'/email/verify/', $link);
    }

    public function test_verification_activates_once_and_expired_or_tampered_links_fail(): void
    {
        $user = $this->account('client', false);
        $link = $this->verifyLink($user, now()->addMinutes(30));
        $this->assertStringStartsWith('/api/v1/email/verify/', $link);
        $this->getJson($link)->assertOk();
        $this->assertStringStartsWith('CLI-', $user->fresh()->public_id);
        $this->getJson($link)->assertConflict();
        $other = $this->account('lawyer', false);
        $this->getJson($this->verifyLink($other, now()->subMinute()))->assertForbidden();
        $this->getJson($this->verifyLink($other, now()->addMinute()).'&modified=1')->assertForbidden();
        $this->assertNull($other->fresh()->public_id);
        $this->assertSame('/email/verify/1/x', Links::websitePath('/api/v1/email/verify/1/x'));
    }

    public function test_token_login_logout_and_closed_or_admin_accounts(): void
    {
        $user = $this->account('client');
        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertJsonMissingPath('user.password');
        $headers = ['Authorization' => 'Bearer '.$login->json('token')];
        $this->getJson('/api/v1/auth/me', $headers)->assertOk()->assertJsonPath('user.email', $user->email);
        $this->postJson('/api/v1/auth/logout', [], $headers)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me', $headers)->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
        $admin = $this->account('admin');
        $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'password'])->assertUnprocessable();
        $this->getJson('/api/v1/dashboard', $this->token($admin))->assertForbidden();
    }

    public function test_anonymous_and_unverified_access_is_refused(): void
    {
        $this->getJson('/api/v1/practices/1')->assertUnauthorized();
        $this->getJson('/api/v1/admin/applications')->assertNotFound();
        $this->postJson('/api/v1/lawyer/application', [], $this->token($this->account('lawyer', false)))->assertForbidden();
        $this->postJson('/api/v1/lawyer/application', [], $this->token($this->account('client')))->assertForbidden();
    }

    public function test_page_results_are_envelopes_with_user_and_layout_data(): void
    {
        $user = $this->account('client');
        $this->getJson('/api/v1/dashboard', $this->token($user))->assertOk()
            ->assertJsonPath('__page', 'view')->assertJsonPath('view', 'platform::portal-dashboard')
            ->assertJsonPath('user.id', $user->id)->assertJsonStructure(['data', 'chrome' => ['settings', 'notices', 'messages']]);
        $this->getJson('/api/v1/lawyers')->assertOk()->assertJsonPath('__page', 'view');
        $this->getJson('/api/v1/chrome')->assertOk()->assertJsonStructure(['settings', 'notices']);
    }

    public function test_credential_upload_is_private_and_unscanned_content_cannot_be_read(): void
    {
        Storage::fake('local');
        Queue::fake();
        $lawyer = $this->account();
        $id = $this->application($lawyer);
        $headers = $this->token($lawyer);
        $this->post('/api/v1/lawyer/credentials', ['credential' => UploadedFile::fake()->image('credential.png')], $headers + ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('__page', 'redirect')->assertJsonPath('to', '/dashboard');
        $file = DB::table('credential_files')->first();
        Storage::disk('local')->assertExists($file->path);
        Queue::assertPushed(ScanCredential::class);
        $this->getJson('/api/v1/credentials/'.$file->id.'/download', $headers)->assertConflict();
        $this->getJson('/api/v1/applications/'.$id.'/credentials', $this->token($this->account()))->assertNotFound();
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

    public function test_password_reset_revokes_sessions_and_tokens_and_cannot_be_replayed(): void
    {
        $user = $this->account('client');
        DB::table('sessions')->insert(['id' => 'synthetic-old-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $user->createToken('old-device');
        $token = Password::createToken($user);
        $data = ['email' => $user->email, 'token' => $token, 'password' => 'NewFoundation12345', 'password_confirmation' => 'NewFoundation12345'];
        $this->postJson('/api/v1/reset-password', $data)->assertOk()->assertJsonPath('to', '/login');
        $this->assertDatabaseMissing('sessions', ['id' => 'synthetic-old-session']);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertTrue(Hash::check($data['password'], $user->fresh()->password));
        $this->postJson('/api/v1/reset-password', $data)->assertUnprocessable();
    }
}
