<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Support\PasswordPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Passwords need only a configurable minimum length (6 by owner request for testing). */
class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function register(string $password, string $email)
    {
        return $this->postJson('/api/v1/auth/register', ['name' => 'Test Person', 'email' => $email, 'mobile' => '+919999999999', 'password' => $password,
            'password_confirmation' => $password, 'account_type' => 'client']);
    }

    public function test_a_plain_six_character_password_is_accepted_and_shorter_is_not(): void
    {
        $this->assertSame(6, PasswordPolicy::min());
        $this->register('12345', 'short@example.test')->assertStatus(422)->assertJsonValidationErrors('password');
        $this->register('123456', 'six@example.test')->assertSuccessful();
        $this->assertTrue(DB::table('users')->where('email', 'six@example.test')->exists());
        $this->assertFalse(DB::table('users')->where('email', 'short@example.test')->exists());
    }

    public function test_the_minimum_can_be_raised_by_configuration_but_never_below_six(): void
    {
        config(['workspace.password_min' => 12]);
        $this->register('123456', 'raised@example.test')->assertStatus(422);
        $this->register('abcdefghijkl', 'twelve@example.test')->assertSuccessful();
        config(['workspace.password_min' => 2]);
        $this->assertSame(6, PasswordPolicy::min());
    }
}
