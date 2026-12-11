<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Push\FcmSender;
use HighEpsilon\Platform\Push\Push;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/** PUSH-03: the Firebase sender against a faked Google API. Real delivery is checked by hand on a device. */
class FcmSenderTest extends TestCase
{
    private const MESSAGE = ['title' => 'HighEpsilon', 'body' => 'You have a new notification.', 'data' => ['type' => 'notice', 'notice_id' => 7]];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // A throwaway key made for this run. Windows PHP needs a config file to generate one.
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($cnf)) {
            $options['config'] = $cnf;
        }
        $key = openssl_pkey_new($options);
        $this->assertNotFalse($key, 'OpenSSL could not generate a test key.');
        openssl_pkey_export($key, $pem, null, $options);
        config([
            'workspace.push_driver' => 'fcm',
            'workspace.firebase_credentials' => base64_encode(json_encode(['project_id' => 'demo-project', 'client_email' => 'push@demo-project.test', 'private_key' => $pem])),
            'platform.website_url' => 'https://example.test',
        ]);
    }

    private function fakeGoogle(array $body = [], int $status = 200): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'test-access']),
            'fcm.googleapis.com/*' => Http::response($body, $status),
        ]);
    }

    public function test_it_signs_in_and_sends_string_data(): void
    {
        $this->fakeGoogle();
        $this->assertTrue(Push::sender()->send('web', 'device-token', self::MESSAGE));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v1/projects/demo-project/messages:send')
            && $r->hasHeader('Authorization', 'Bearer test-access')
            && $r['message']['token'] === 'device-token'
            && $r['message']['data']['notice_id'] === '7'
            && $r['message']['webpush']['fcm_options']['link'] === 'https://example.test/notifications');
    }

    public function test_an_unregistered_token_is_reported_as_gone(): void
    {
        $this->fakeGoogle(['error' => ['details' => [['errorCode' => 'UNREGISTERED']]]], 404);
        $this->assertFalse(Push::sender()->send('android', 'old-token', self::MESSAGE));
    }

    public function test_a_provider_error_does_not_drop_the_token(): void
    {
        $this->fakeGoogle(['error' => ['status' => 'UNAVAILABLE']], 503);
        $this->expectException(RuntimeException::class);
        Push::sender()->send('android', 'device-token', self::MESSAGE);
    }

    public function test_missing_credentials_send_nothing(): void
    {
        config(['workspace.firebase_credentials' => null]);
        $this->assertNull(FcmSender::fromConfig());
        $this->assertNull(Push::sender());
    }
}
