<?php

namespace HighEpsilon\Platform\Meet;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Google Meet REST API, using the platform's own Google account. Error messages never include tokens or secrets. */
final class GoogleMeet
{
    public const SCOPE = 'https://www.googleapis.com/auth/meetings.space.created';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const SPACES_URL = 'https://meet.googleapis.com/v2/spaces';

    /** @return array{url: string, space: string} */
    public function create(): array
    {
        // OPEN: the platform account never attends, so there is no host to admit anyone.
        $response = Http::withToken($this->accessToken())->acceptJson()->timeout(15)->post(self::SPACES_URL, ['config' => ['accessType' => 'OPEN']]);
        if ($response->status() === 401) {
            Cache::forget($this->cacheKey());
        }
        $url = (string) $response->json('meetingUri');
        if (! $response->successful() || ! str_starts_with($url, 'https://meet.google.com/')) {
            throw new RuntimeException('Google Meet did not create a space (HTTP '.$response->status().' '.$response->json('error.status').').');
        }

        return ['url' => $url, 'space' => (string) $response->json('name')];
    }

    private function accessToken(): string
    {
        if ($token = Cache::get($this->cacheKey())) {
            return $token;
        }
        $response = Http::asForm()->acceptJson()->timeout(15)->post(self::TOKEN_URL, ['grant_type' => 'refresh_token',
            'client_id' => config('meet.client_id'), 'client_secret' => config('meet.client_secret'), 'refresh_token' => config('meet.refresh_token')]);
        $token = (string) $response->json('access_token');
        if (! $response->successful() || $token === '') {
            throw new RuntimeException('Google sign-in for Meet failed (HTTP '.$response->status().' '.$response->json('error').').');
        }
        Cache::put($this->cacheKey(), $token, max(60, (int) $response->json('expires_in', 3600) - 300));

        return $token;
    }

    private function cacheKey(): string
    {
        return 'meet.access_token.'.substr(hash('sha256', config('meet.client_id').'|'.config('meet.refresh_token')), 0, 16);
    }
}
