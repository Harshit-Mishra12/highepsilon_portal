<?php

namespace HighEpsilon\Platform\Support;

use HighEpsilon\Platform\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * PL-01 two-step sign-in with an authenticator app (RFC 6238 TOTP: HMAC-SHA1, 30 s steps, 6 digits) and one-time recovery codes.
 * Enrolment is offered only when `workspace.mfa_enabled` is on, but an account that has already enrolled is always challenged,
 * so switching the option off later cannot silently weaken an account.
 */
class Mfa
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function offered(): bool
    {
        return (bool) config('workspace.mfa_enabled');
    }

    public static function active(User $user): bool
    {
        return $user->mfa_confirmed_at !== null && $user->mfa_secret !== null;
    }

    public static function pending(User $user): bool
    {
        return $user->mfa_secret !== null && $user->mfa_confirmed_at === null;
    }

    public static function secret(User $user): ?string
    {
        return $user->mfa_secret ? Crypt::decryptString($user->mfa_secret) : null;
    }

    public static function newSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split(strtoupper($secret)) as $char) {
            $position = strpos(self::ALPHABET, $char);
            if ($position !== false) {
                $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
            }
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('N*', 0, $step), self::decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | ((ord($hash[$offset + 1]) & 0xFF) << 16) | ((ord($hash[$offset + 2]) & 0xFF) << 8) | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** The step number that matches the code (current or one step either side for clock drift), or null. */
    public static function matchingStep(string $secret, string $code, ?int $now = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $current = intdiv($now ?? time(), 30);
        foreach ([0, -1, 1] as $drift) {
            if (hash_equals(self::code($secret, $current + $drift), $code)) {
                return $current + $drift;
            }
        }

        return null;
    }

    public static function uri(User $user, string $secret): string
    {
        $issuer = rawurlencode('HighEpsilon');

        return 'otpauth://totp/'.$issuer.':'.rawurlencode($user->email).'?secret='.$secret.'&issuer='.$issuer.'&algorithm=SHA1&digits=6&period=30';
    }

    /** @return list<string> plain recovery codes (shown once) */
    public static function issueRecoveryCodes(User $user): array
    {
        $plain = [];
        $hashes = [];
        for ($i = 0; $i < 8; $i++) {
            $code = strtolower(substr(bin2hex(random_bytes(3)), 0, 5).'-'.substr(bin2hex(random_bytes(3)), 0, 5));
            $plain[] = $code;
            $hashes[] = hash('sha256', $code);
        }
        $user->forceFill(['mfa_recovery_codes' => json_encode($hashes)])->save();

        return $plain;
    }

    public static function recoveryCodesLeft(User $user): int
    {
        return count(json_decode((string) $user->mfa_recovery_codes, true) ?: []);
    }

    /**
     * Accepts an authenticator code (never reused) or a one-time recovery code. Wrong guesses are limited per account.
     * Returns true on success; false when the code is not valid.
     */
    public static function consume(User $user, string $input): bool
    {
        $key = 'mfa:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw ValidationException::withMessages(['code' => ['Too many incorrect codes. Wait '.ceil(RateLimiter::availableIn($key) / 60).' minute(s) and try again.']]);
        }
        $input = trim($input);

        return DB::transaction(function () use ($user, $input, $key) {
            $fresh = User::whereKey($user->id)->lockForUpdate()->first();
            $secret = self::secret($fresh);
            $step = $secret ? self::matchingStep($secret, $input) : null;
            if ($step !== null && $step > (int) $fresh->mfa_last_step) {
                $fresh->forceFill(['mfa_last_step' => $step])->save();
                RateLimiter::clear($key);

                return true;
            }
            $hashes = json_decode((string) $fresh->mfa_recovery_codes, true) ?: [];
            $hash = hash('sha256', strtolower(str_replace(' ', '', $input)));
            $position = array_search($hash, $hashes, true);
            if ($position !== false) {
                unset($hashes[$position]);
                $fresh->forceFill(['mfa_recovery_codes' => json_encode(array_values($hashes))])->save();
                Audit::record($fresh->id, 'account.mfa_recovery_code_used', 'user', $fresh->id);
                RateLimiter::clear($key);

                return true;
            }
            RateLimiter::hit($key, 600);

            return false;
        });
    }

    public static function passwordOk(User $user, ?string $password): bool
    {
        return is_string($password) && $password !== '' && Hash::check($password, $user->password);
    }
}
