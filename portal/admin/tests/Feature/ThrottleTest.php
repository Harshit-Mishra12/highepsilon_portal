<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_route_has_its_own_rate_limit(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.test', 'password' => 'wrong'])->assertStatus(422);
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.test', 'password' => 'wrong'])->assertStatus(429);

        // Using up sign-in attempts must not block password recovery (its own limit is 3 a minute).
        $this->assertNotSame(429, $this->postJson('/api/v1/forgot-password', ['email' => 'nobody@example.test'])->status());
    }
}
