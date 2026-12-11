<?php

namespace HighEpsilon\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SurfaceAccount
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()) {
            abort_unless(in_array($request->user()->account_type, config('platform.login_types', []), true), 403, 'This account cannot access this application.');
        }

        return $next($request);
    }
}
