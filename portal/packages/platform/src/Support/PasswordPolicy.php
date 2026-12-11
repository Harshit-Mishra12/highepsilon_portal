<?php

namespace HighEpsilon\Platform\Support;

use Illuminate\Validation\Rules\Password;

/** One place for the password rule so every screen, API call and hint agrees. The minimum length is configurable (PASSWORD_MIN_LENGTH). */
final class PasswordPolicy
{
    public static function min(): int
    {
        return max(6, (int) config('workspace.password_min', 6));
    }

    public static function rule(): Password
    {
        return Password::min(self::min());
    }

    public static function hint(): string
    {
        return 'Use at least '.self::min().' characters.';
    }
}
