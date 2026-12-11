<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Api\Api;
use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Push\FakeSender;
use HighEpsilon\Platform\Support\Notices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** PUSH-01/02: device tokens and the privacy-safe push payload. */
class PushDevicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        FakeSender::reset();
        config(['workspace.push_driver' => 'fake', 'workspace.payments_driver' => 'simulated']);
        $this->artisan('platform:demo-data')->assertSuccessful();
    }

    private function user(string $type = 'lawyer'): User
    {
        return User::where('account_type', $type)->where('email', 'like', '%@demo.highepsilon.test')->firstOrFail();
    }

    private function h(User $u): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$u->createToken('t')->plainTextToken, Api::PAGE_HEADER => '1'];
    }

    public function test_register_is_idempotent_and_moves_a_token_to_the_latest_user(): void
    {
        $a = $this->user('lawyer');
        $b = $this->user('client');
        $this->postJson('/api/v1/devices', ['token' => 'abcdefgh1234', 'platform' => 'android'], $this->h($a))->assertCreated();
        $this->postJson('/api/v1/devices', ['token' => 'abcdefgh1234', 'platform' => 'android', 'app_version' => '1.0.0'], $this->h($a))->assertCreated();
        $this->assertSame(1, DB::table('device_tokens')->count());
        $this->postJson('/api/v1/devices', ['token' => 'abcdefgh1234', 'platform' => 'ios'], $this->h($b))->assertCreated();
        $this->assertSame($b->id, (int) DB::table('device_tokens')->value('user_id'));
    }

    public function test_validation_and_auth(): void
    {
        $this->postJson('/api/v1/devices', ['token' => 'abcdefgh1234', 'platform' => 'android'])->assertUnauthorized();
        $this->postJson('/api/v1/devices', ['token' => 'x', 'platform' => 'windows'], $this->h($this->user()))->assertUnprocessable();
    }

    public function test_notice_pushes_reference_only_to_active_devices(): void
    {
        $u = $this->user();
        $this->postJson('/api/v1/devices', ['token' => 'abcdefgh1234', 'platform' => 'android'], $this->h($u))->assertCreated();
        Notices::send($u->id, 'push-test-1', 'Client Ramesh Gupta signed the sale deed', '/notifications', false);
        $this->assertCount(1, FakeSender::$sent);
        $msg = FakeSender::$sent[0]['message'];
        $this->assertSame('notice', $msg['data']['type']);
        $this->assertArrayHasKey('notice_id', $msg['data']);
        $this->assertStringNotContainsString('Ramesh', json_encode($msg));
        $this->assertStringNotContainsString('deed', json_encode($msg));
        Notices::send($u->id, 'push-test-1', 'again', null, false); // deduplicated notice: no second push
        $this->assertCount(1, FakeSender::$sent);
    }

    public function test_revoke_and_sign_out_stop_pushes(): void
    {
        $u = $this->user();
        $h = $this->h($u);
        $this->postJson('/api/v1/devices', ['token' => 'abcdefgh1234', 'platform' => 'android'], $h)->assertCreated();
        $this->postJson('/api/v1/devices/revoke', ['token' => 'abcdefgh1234'], $h)->assertOk()->assertJson(['revoked' => true]);
        Notices::send($u->id, 'push-test-2', 'x', null, false);
        $this->assertCount(0, FakeSender::$sent);

        $this->postJson('/api/v1/devices', ['token' => 'abcdefgh1234', 'platform' => 'android'], $h)->assertCreated();
        $this->postJson('/api/v1/auth/logout', [], $h)->assertOk();
        $this->assertSame(0, DB::table('device_tokens')->count());
    }

    public function test_expired_token_is_revoked_and_driver_none_sends_nothing(): void
    {
        $u = $this->user();
        $this->postJson('/api/v1/devices', ['token' => 'expired-token-1', 'platform' => 'ios'], $this->h($u))->assertCreated();
        FakeSender::$invalid = ['expired-token-1'];
        Notices::send($u->id, 'push-test-3', 'x', null, false);
        $this->assertNotNull(DB::table('device_tokens')->value('revoked_at'));

        config(['workspace.push_driver' => 'none']);
        DB::table('device_tokens')->update(['revoked_at' => null]);
        FakeSender::reset();
        Notices::send($u->id, 'push-test-4', 'x', null, false);
        $this->assertCount(0, FakeSender::$sent);
    }
}
