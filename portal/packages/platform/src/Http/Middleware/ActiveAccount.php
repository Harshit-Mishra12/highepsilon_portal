<?php

namespace HighEpsilon\Platform\Http\Middleware;

use Closure;
use HighEpsilon\Platform\Api\Api;
use Illuminate\Http\Request;

class ActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && $user->account_status === 'unverified' && ! $user->hasVerifiedEmail() && Api::isPage($request) && $request->isMethod('GET')) {
            return response()->view('platform::verify-required', ['path' => $request->path()]);
        }

        abort_unless($request->user()?->account_status === 'active' && $request->user()->hasVerifiedEmail(), 403, 'An active email-verified account is required.');

        return $next($request);
    }
}
