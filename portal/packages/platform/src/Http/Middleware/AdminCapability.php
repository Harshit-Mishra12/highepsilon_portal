<?php

namespace OmEpsilon\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use OmEpsilon\Platform\Support\AdminAccess;

class AdminCapability
{
    public function handle(Request $request, Closure $next, string $capability)
    {
        $allowed = $capability === 'super' ? AdminAccess::isSuper($request->user()) : AdminAccess::can($request->user(), $capability);
        abort_unless($allowed, 403, 'Your administrative role does not include this capability.');

        return $next($request);
    }
}
