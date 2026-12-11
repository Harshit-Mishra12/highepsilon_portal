<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Support\Chat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** RT-02: a private chat channel is authorised with a bearer token, only for current members, and a revoked member loses it at once. */
class BroadcastAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['workspace.payments_driver' => 'simulated', 'broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'test-key', 'broadcasting.connections.reverb.secret' => 'test-secret', 'broadcasting.connections.reverb.app_id' => '1']);
        require base_path('routes/channels.php'); // channels are registered on the driver that is default at boot; register them on reverb too
        $this->artisan('platform:demo-data')->assertSuccessful();
    }

    private function bearer(User $u): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$u->createToken('t')->plainTextToken];
    }

    /** @return array{0: object, 1: User} a client conversation and an account that is eligible for it today */
    private function member(): array
    {
        $record = DB::table('practice_clients')->whereNotNull('portal_user_id')->whereNotNull('linked_at')->first();
        $this->assertNotNull($record, 'Demo data has no linked client.');
        $conversation = Chat::forClient($record->id, $record->portal_user_id);
        $ids = Chat::eligible($conversation);
        $this->assertNotEmpty($ids);

        return [$conversation, User::findOrFail($record->portal_user_id)];
    }

    private function auth(User $u, int $conversation)
    {
        return $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-conversation.'.$conversation], $this->bearer($u));
    }

    public function test_members_get_a_signature_outsiders_and_anonymous_do_not(): void
    {
        [$conversation, $user] = $this->member();
        $this->auth($user, $conversation->id)->assertOk()->assertJsonStructure(['auth']);

        $outsider = User::where('account_type', 'client')->where('email', 'like', '%@demo.highepsilon.test')->get()
            ->first(fn ($u) => ! in_array($u->id, Chat::eligible($conversation)));
        $this->assertNotNull($outsider);
        $this->auth($outsider, $conversation->id)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-conversation.'.$conversation->id])->assertUnauthorized();
    }

    public function test_a_removed_member_is_refused_immediately(): void
    {
        [$conversation, $user] = $this->member();
        $this->auth($user, $conversation->id)->assertOk();
        DB::table('users')->where('id', $user->id)->update(['account_status' => 'suspended']);
        $this->auth($user->fresh(), $conversation->id)->assertStatus(403);
    }
}
