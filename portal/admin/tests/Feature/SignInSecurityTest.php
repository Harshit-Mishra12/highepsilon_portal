<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Support\Mfa;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** PL-01: optional two-step sign-in, recovery codes, attempt limits and signing out other devices. */
class SignInSecurityTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['workspace.mfa_enabled' => true]);
    }

    private function bearer(User $user, string $name = 'test'): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken($name)->plainTextToken];
    }

    /** Enrols through the API exactly as the Website does and returns the secret. */
    private function enrol(User $user): string
    {
        $headers = $this->bearer($user);
        $this->postJson('/api/v1/security/mfa/start', ['current_password' => 'password'], $headers)->assertOk();
        $secret = Mfa::secret($user->fresh());
        $this->postJson('/api/v1/security/mfa/confirm', ['code' => Mfa::code($secret, intdiv(time(), 30))], $headers)->assertOk();

        return $secret;
    }

    private function login(User $user, array $extra = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', ...$extra]);
    }

    public function test_enrolment_needs_the_password_and_a_valid_code_and_issues_hashed_recovery_codes(): void
    {
        $user = $this->account('lawyer');
        $headers = $this->bearer($user);
        $this->postJson('/api/v1/security/mfa/start', ['current_password' => 'wrong'], $headers)->assertUnprocessable();
        $this->postJson('/api/v1/security/mfa/start', ['current_password' => 'password'], $headers)->assertOk();
        $user->refresh();
        $this->assertTrue(Mfa::pending($user));
        $this->assertStringNotContainsString(Mfa::secret($user), (string) $user->mfa_secret, 'the secret is stored encrypted');
        $this->postJson('/api/v1/security/mfa/confirm', ['code' => '000000'], $headers)->assertUnprocessable();
        $this->assertFalse(Mfa::active($user->fresh()));
        $this->postJson('/api/v1/security/mfa/confirm', ['code' => Mfa::code(Mfa::secret($user), intdiv(time(), 30))], $headers)->assertOk();
        $user->refresh();
        $this->assertTrue(Mfa::active($user));
        $this->assertSame(8, Mfa::recoveryCodesLeft($user));
        $this->assertStringNotContainsString('-', (string) $user->mfa_recovery_codes, 'recovery codes are stored only as hashes');
        $this->assertDatabaseHas('audit_events', ['action' => 'account.mfa_enabled', 'actor_id' => $user->id]);
        $this->assertArrayNotHasKey('mfa_secret', $user->toArray());
    }

    public function test_sign_in_asks_for_the_code_and_never_accepts_a_reused_or_wrong_one(): void
    {
        $user = $this->account('lawyer');
        $secret = $this->enrol($user);
        $this->login($user)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->login($user, ['code' => '123456'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $next = Mfa::code($secret, intdiv(time(), 30) + 1);
        $this->login($user, ['code' => $next])->assertOk()->assertJsonStructure(['token']);
        $this->login($user, ['code' => $next])->assertUnprocessable(); // the same step cannot be replayed
        $this->assertDatabaseHas('audit_events', ['action' => 'account.signed_in', 'actor_id' => $user->id]);
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->account('lawyer');
        $this->enrol($user);
        $codes = Mfa::issueRecoveryCodes($user->fresh());
        $this->login($user, ['code' => $codes[0]])->assertOk();
        $this->login($user, ['code' => $codes[0]])->assertUnprocessable();
        $this->assertSame(7, Mfa::recoveryCodesLeft($user->fresh()));
        $this->assertDatabaseHas('audit_events', ['action' => 'account.mfa_recovery_code_used']);
    }

    public function test_repeated_wrong_codes_lock_further_guesses_for_that_account(): void
    {
        $user = $this->account('lawyer');
        $secret = $this->enrol($user);
        RateLimiter::clear('mfa:'.$user->id);
        for ($i = 0; $i < 6; $i++) {
            $this->assertFalse(Mfa::consume($user->fresh(), '00000'.$i));
        }
        $this->expectException(ValidationException::class);
        Mfa::consume($user->fresh(), Mfa::code($secret, intdiv(time(), 30) + 1));
    }

    public function test_enrolment_is_unavailable_when_off_but_enrolled_accounts_stay_protected(): void
    {
        $user = $this->account('lawyer');
        $this->enrol($user);
        config(['workspace.mfa_enabled' => false]);
        $this->login($user)->assertUnprocessable()->assertJsonValidationErrors('code');
        $other = $this->account('client');
        $this->postJson('/api/v1/security/mfa/start', ['current_password' => 'password'], $this->bearer($other))->assertForbidden();
    }

    public function test_turning_it_off_needs_the_password_and_a_valid_code(): void
    {
        $user = $this->account('lawyer');
        $secret = $this->enrol($user);
        $headers = $this->bearer($user);
        $this->postJson('/api/v1/security/mfa/disable', ['current_password' => 'wrong', 'code' => Mfa::code($secret, intdiv(time(), 30) + 1)], $headers)->assertUnprocessable();
        $this->postJson('/api/v1/security/mfa/disable', ['current_password' => 'password', 'code' => '999999'], $headers)->assertUnprocessable();
        $this->assertTrue(Mfa::active($user->fresh()));
        $this->postJson('/api/v1/security/mfa/disable', ['current_password' => 'password', 'code' => Mfa::code($secret, intdiv(time(), 30) + 1)], $headers)->assertOk();
        $this->assertFalse(Mfa::active($user->fresh()));
        $this->assertNull($user->fresh()->mfa_secret);
        $this->login($user)->assertOk();
    }

    public function test_admin_panel_sign_in_also_asks_for_the_code(): void
    {
        $admin = $this->account('admin');
        $admin->forceFill(['mfa_secret' => Crypt::encryptString($secret = Mfa::newSecret()), 'mfa_confirmed_at' => now()])->save();
        $this->from('/login')->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/login', ['email' => $admin->email, 'password' => 'password', 'code' => Mfa::code($secret, intdiv(time(), 30))])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($admin);
        $this->get('/security')->assertOk()->assertSee('Two-step sign-in')->assertSee('Signed-in devices');
    }

    public function test_signing_out_other_devices_keeps_this_one(): void
    {
        $user = $this->account('lawyer');
        $current = $this->bearer($user, 'this device');
        $user->createToken('old phone');
        $this->assertSame(2, $user->tokens()->count());
        $this->postJson('/api/v1/security/sessions/others', ['current_password' => 'wrong'], $current)->assertUnprocessable();
        $this->assertSame(2, $user->tokens()->count());
        $this->postJson('/api/v1/security/sessions/others', ['current_password' => 'password'], $current)->assertOk();
        $this->assertSame(['this device'], $user->tokens()->pluck('name')->all());
        $this->getJson('/api/v1/security', $current)->assertOk();
        $this->postJson('/api/v1/security/sessions/all', ['current_password' => 'password'], $current)->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseHas('audit_events', ['action' => 'account.all_sessions_revoked']);
    }

    public function test_attempts_for_one_email_are_limited_even_across_throttle_windows(): void
    {
        $user = $this->account('lawyer');
        $key = 'signin:'.sha1(strtolower($user->email).'|127.0.0.1');
        for ($i = 0; $i < 8; $i++) {
            RateLimiter::hit($key, 900);
        }
        $this->login($user)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(0, $user->tokens()->count());
    }
}
