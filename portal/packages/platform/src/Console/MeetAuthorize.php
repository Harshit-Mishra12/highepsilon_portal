<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Meet\GoogleMeet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/** One-time Google sign-in for the platform account; prints the refresh token to store as GOOGLE_MEET_REFRESH_TOKEN. */
class MeetAuthorize extends Command
{
    protected $signature = 'meet:authorize';

    protected $description = 'Get the Google Meet refresh token for the platform Google account';

    private const REDIRECT = 'http://127.0.0.1:8765';

    public function handle(): int
    {
        if (! config('meet.client_id') || ! config('meet.client_secret')) {
            $this->error('Set GOOGLE_MEET_CLIENT_ID and GOOGLE_MEET_CLIENT_SECRET first.');

            return self::FAILURE;
        }
        $this->line('1. Open this address and sign in with the platform Google account:');
        $this->line('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id' => config('meet.client_id'), 'redirect_uri' => self::REDIRECT,
            'response_type' => 'code', 'scope' => GoogleMeet::SCOPE, 'access_type' => 'offline', 'prompt' => 'consent']));
        $this->line('2. The browser ends on a page that cannot load. Copy its whole address and paste it here.');
        $answer = trim((string) $this->secret('Address (or code)'));
        parse_str((string) parse_url($answer, PHP_URL_QUERY), $query);
        $response = Http::asForm()->acceptJson()->timeout(20)->post(GoogleMeet::TOKEN_URL, ['grant_type' => 'authorization_code', 'code' => $query['code'] ?? $answer,
            'client_id' => config('meet.client_id'), 'client_secret' => config('meet.client_secret'), 'redirect_uri' => self::REDIRECT]);
        if (! $response->successful() || ! $response->json('refresh_token')) {
            $this->error('Google refused the code (HTTP '.$response->status().' '.$response->json('error').').');

            return self::FAILURE;
        }
        $this->info('Store this as GOOGLE_MEET_REFRESH_TOKEN (keep it secret):');
        $this->line((string) $response->json('refresh_token'));

        return self::SUCCESS;
    }
}
