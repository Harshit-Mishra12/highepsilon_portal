<?php

namespace HighEpsilon\Platform\Api;

use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Support\Chat;
use HighEpsilon\Platform\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Header/footer data the shared layout needs (unread counts, public settings, demo practices). The backend computes it
 * from the database; the Website receives it with every page response and never queries a database itself.
 */
final class Chrome
{
    public const EMPTY = ['settings' => [], 'notices' => 0, 'messages' => 0, 'demo_practices' => [], 'payments' => 'none', 'verify_link' => null];

    private static ?array $data = null;

    public static function set(?array $data): void
    {
        self::$data = $data === null ? null : $data + self::EMPTY;
    }

    public static function isSet(): bool
    {
        return self::$data !== null;
    }

    public static function forUser(?object $user): array
    {
        $settings = [];
        foreach (Settings::KEYS as $key => $label) {
            $settings[$key] = Settings::get($key);
        }

        return ['verify_link' => self::testVerifyLink($user), 'settings' => $settings, 'payments' => Payments::simulated() ? 'simulated' : 'none',
            'notices' => $user ? DB::table('platform_notices')->where('user_id', $user->id)->whereNull('read_at')->count() : 0,
            'messages' => $user ? Chat::unread($user->id) : 0,
            'demo_practices' => $user ? DB::table('memberships')->join('practices', 'practices.id', '=', 'memberships.practice_id')
                ->where(['memberships.user_id' => $user->id, 'practices.is_demo' => true])->pluck('practices.id')->all() : []];
    }

    /** TESTING AID, remove with partials/verify-test-link.blade.php: the emailed verification link, only for unverified users in the local environment. */
    private static function testVerifyLink(?object $user): ?string
    {
        if (! $user || ! empty($user->email_verified_at) || ! (app()->environment('local') || config('workspace.show_verify_link'))) {
            return null;
        }

        return Links::signed('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)], now()->addMinutes((int) config('auth.verification.expire', 60)));
    }

    public static function verifyLink(): ?string
    {
        return self::data()['verify_link'] ?? null;
    }

    private static function data(): array
    {
        return self::$data ??= self::forUser(auth()->user());
    }

    public static function notices(): int
    {
        return (int) self::data()['notices'];
    }

    public static function messages(): int
    {
        return (int) self::data()['messages'];
    }

    /** 'simulated' when the local payment simulator is on, otherwise 'none'. Decided by the backend so the Website never needs payment settings. */
    public static function payments(): string
    {
        return (string) (self::data()['payments'] ?? 'none');
    }

    public static function setting(string $key): ?string
    {
        return self::data()['settings'][$key] ?? null;
    }

    public static function isDemo(int $practice): bool
    {
        return in_array($practice, self::data()['demo_practices'] ?? [], true);
    }

    public static function officialLinks(): array
    {
        return array_filter(['e-Courts (official site)' => self::setting('official_ecourts_url'), 'e-Filing (official site)' => self::setting('official_efiling_url')]);
    }
}
