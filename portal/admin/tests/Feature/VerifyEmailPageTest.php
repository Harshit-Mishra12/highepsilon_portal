<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Api\Api;
use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerifyEmailPageTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    private function token(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_unverified_user_gets_a_verify_page_not_a_403_for_page_requests(): void
    {
        $user = $this->account('lawyer', false);
        $headers = $this->token($user) + [Api::PAGE_HEADER => '1'];
        $this->getJson('/api/v1/practices', $headers)->assertOk()->assertJsonPath('__page', 'view')->assertJsonPath('view', 'platform::verify-required');
        // API clients without the page header and write requests are still refused.
        $this->getJson('/api/v1/practices', $this->token($user))->assertForbidden();
    }

    public function test_testing_link_is_shown_only_when_enabled_and_only_for_unverified(): void
    {
        $user = $this->account('lawyer', false);
        $headers = $this->token($user) + [Api::PAGE_HEADER => '1'];
        $this->getJson('/api/v1/dashboard', $headers)->assertOk()->assertJsonPath('chrome.verify_link', null);
        config(['workspace.show_verify_link' => true]);
        $link = $this->getJson('/api/v1/dashboard', $headers)->assertOk()->json('chrome.verify_link');
        $this->assertStringContainsString('/email/verify/'.$user->id.'/', $link);
        $this->assertStringContainsString('signature=', $link);
        $verified = $this->account('client');
        $this->getJson('/api/v1/dashboard', $this->token($verified) + [Api::PAGE_HEADER => '1'])->assertJsonPath('chrome.verify_link', null);
    }
}
