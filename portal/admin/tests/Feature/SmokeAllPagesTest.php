<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Api\Api;
use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Every parameterless page must render (no 5xx) for each role, against the full demo cast. */
class SmokeAllPagesTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    private const PAGES = ['account', 'account-deletion', 'availability', 'bookings', 'dashboard', 'earnings', 'files', 'lawyers', 'messages', 'notifications', 'my-documents', 'my-documents/create', 'practices', 'profile', 'security', 'shared-with-me', 'signatures', 'support'];

    public function test_every_page_renders_for_each_role(): void
    {
        Notification::fake();
        config(['workspace.payments_driver' => 'simulated']);
        $this->artisan('platform:demo-data')->assertSuccessful();
        $failures = [];
        foreach (['lawyer', 'client'] as $type) {
            $user = User::where('account_type', $type)->where('email', 'like', '%@demo.highepsilon.test')->firstOrFail();
            foreach (self::PAGES as $page) {
                $this->app['auth']->forgetGuards();
                $status = $this->getJson('/api/v1/'.$page, ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken, Api::PAGE_HEADER => '1'])->getStatusCode();
                if ($status >= 500) {
                    $failures[] = "$type /$page => $status";
                }
            }
        }
        $this->assertSame([], $failures);
    }
}
