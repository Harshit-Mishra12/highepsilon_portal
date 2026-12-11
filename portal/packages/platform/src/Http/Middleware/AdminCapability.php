<?php

namespace HighEpsilon\Platform\Http\Middleware;

use Closure;
use HighEpsilon\Platform\Support\AdminAccess;
use Illuminate\Http\Request;

class AdminCapability
{
    public function handle(Request $request, Closure $next, string $capability)
    {
        $allowed = $capability === 'super' ? AdminAccess::isSuper($request->user()) : AdminAccess::can($request->user(), $capability);
        abort_unless($allowed, 403, 'Your administrative role does not include this capability.');

        return $next($request);
    }
}
