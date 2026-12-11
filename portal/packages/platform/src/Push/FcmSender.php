<?php

namespace HighEpsilon\Platform\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * PUSH-03: Firebase Cloud Messaging (HTTP v1). Signs in with the Firebase service-account key kept in FIREBASE_CREDENTIALS
 * (the JSON file, base64-encoded; backend only). Android and web tokens are FCM tokens; iOS needs the owner's APNs key
 * uploaded to Firebase and an app build that registers an FCM token.
 */
final class FcmSender implements Sender
{
    /** @param  array{project_id: string, client_email: string, private_key: string}  $account */
    public function __construct(private array $account) {}

    /** The service account from configuration, or null when it is missing or unreadable. */
    public static function fromConfig(): ?self
    {
        $raw = trim((string) config('workspace.firebase_credentials'));
        $account = json_decode(str_starts_with($raw, '{') ? $raw : (string) base64_decode($raw, true), true);

        return is_array($account) && ! empty($account['project_id']) && ! empty($account['client_email']) && ! empty($account['private_key'])
            ? new self($account) : null;
    }

    public function send(string $platform, string $token, array $message): bool
    {
        $payload = [
            'token' => $token,
            'notification' => ['title' => $message['title'], 'body' => $message['body']],
            'data' => array_map('strval', $message['data']), // FCM accepts string values only
        ];
        $site = rtrim((string) config('platform.website_url'), '/');
        if ($platform === 'web' && str_starts_with($site, 'https://')) {
            $payload['webpush'] = ['fcm_options' => ['link' => $site.'/notifications']];
        }

        $response = Http::withToken($this->accessToken())->timeout(10)
            ->post('https://fcm.googleapis.com/v1/projects/'.$this->account['project_id'].'/messages:send', ['message' => $payload]);

        if ($response->successful()) {
            return true;
        }
        // The app was uninstalled, permission was withdrawn, or the token belongs to another Firebase project.
        if (in_array($response->json('error.details.0.errorCode'), ['UNREGISTERED', 'SENDER_ID_MISMATCH'], true)) {
            return false;
        }
        throw new RuntimeException('Firebase refused the push (HTTP '.$response->status().').');
    }

    private function accessToken(): string
    {
        return Cache::remember('fcm.access_token.'.sha1($this->account['client_email']), now()->addMinutes(50), function () {
            $encode = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $now = time();
            $unsigned = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$encode(json_encode([
                'iss' => $this->account['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));
            if (! openssl_sign($unsigned, $signature, $this->account['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('The Firebase service-account key could not be used.');
            }
            $token = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$encode($signature),
            ])->throw()->json('access_token');

            return $token ?: throw new RuntimeException('Google did not return an access token.');
        });
    }
}
