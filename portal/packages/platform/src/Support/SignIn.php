<?php

namespace HighEpsilon\Platform\Support;

use HighEpsilon\Platform\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** PL-01 credential check shared by the token API and the Admin web sign-in: attempt limits, closed accounts, then the optional second step. */
class SignIn
{
    /** @param list<string> $types account types allowed on this surface */
    public static function verify(Request $request, array $types): User
    {
        $email = strtolower((string) $request->input('email'));
        $key = 'signin:'.sha1($email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 8)) {
            throw ValidationException::withMessages(['email' => ['Too many sign-in attempts. Wait '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' minute(s) and try again.']]);
        }
        $user = User::where('email', $email)->first();
        $password = (string) $request->input('password');
        if (! $user || ! in_array($user->account_type, $types, true) || $user->account_status === 'closed' || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($key, 900);
            throw ValidationException::withMessages(['email' => ['The credentials could not be verified.']]);
        }
        if (Mfa::active($user)) {
            $code = (string) $request->input('code', '');
            if (trim($code) === '') {
                throw ValidationException::withMessages(['code' => ['Enter the 6-digit code from your authenticator app, or one of your recovery codes.']]);
            }
            if (! Mfa::consume($user, $code)) {
                RateLimiter::hit($key, 900);
                throw ValidationException::withMessages(['code' => ['That code is not valid.']]);
            }
        }
        RateLimiter::clear($key);

        return $user;
    }
}
