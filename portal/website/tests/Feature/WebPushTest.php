<?php

namespace Tests\Feature;

use Tests\TestCase;

class WebPushTest extends TestCase
{
    public function test_service_worker_is_served_only_when_firebase_is_configured(): void
    {
        config(['workspace.firebase_web_config' => null, 'workspace.firebase_vapid_key' => null]);
        $this->get('/firebase-messaging-sw.js')->assertNotFound();

        config(['workspace.firebase_web_config' => json_encode(['apiKey' => 'test-key', 'messagingSenderId' => '123']), 'workspace.firebase_vapid_key' => 'test-vapid']);
        $this->get('/firebase-messaging-sw.js')->assertOk()->assertHeader('Content-Type', 'application/javascript')->assertSee('test-key', false);
        $this->view('platform::partials.web-push', ['button' => true])->assertSee('Turn on notifications')->assertSee('test-vapid', false);
    }
}
