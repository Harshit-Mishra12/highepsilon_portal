<?php

namespace HighEpsilon\Platform\Api\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The public API serves Lawyer, Client and staff accounts with bearer tokens only. Admin accounts use the Admin panel. */
class ApiAccount
{
    public const TYPES = ['lawyer', 'client', 'staff'];

    public function handle(Request $request, Closure $next)
    {
        Auth::shouldUse('sanctum');
        $types = config('platform.login_types');
        config(['platform.login_types' => self::TYPES]); // recovery and verification on the API concern public accounts
        $user = $request->user();
        if ($user) {
            if ($user->account_status === 'closed') {
                $user->currentAccessToken()?->delete();
                abort(401, 'This account is closed.');
            }
            abort_unless(in_array($user->account_type, self::TYPES, true), 403, 'This account cannot use this API.');
        }

        try {
            return $next($request);
        } finally {
            config(['platform.login_types' => $types]);
        }
    }
}
