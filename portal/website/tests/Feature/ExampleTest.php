<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_returns_a_successful_response(): void
    {
        Http::fake(['*/chrome' => Http::response(['settings' => [], 'notices' => 0, 'messages' => 0, 'demo_practices' => []])]);
        $this->get('/')->assertOk()->assertSee('Legal work,')->assertSee('thoughtfully organised.')->assertSee('Register as a lawyer');
        $this->get('/up')->assertOk();
    }

    public function test_password_screens_offer_a_show_hide_control(): void
    {
        foreach (['/login', '/register/lawyer', '/register/client'] as $path) {
            $this->get($path)->assertOk()->assertSee('type="password"', false)->assertSee('data-password-toggle', false)->assertSee('Show password', false);
        }
    }
}
