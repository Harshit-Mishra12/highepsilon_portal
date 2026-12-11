<?php

namespace HighEpsilon\Platform\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * `throttle:N,M` with one counter per route. Laravel's default shares a single counter between all such routes for the same
 * visitor, so signing up and opening the verification link would already block "forgot password" (limit 3).
 */
class Throttle extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        return sha1($request->method().' '.$request->route()?->uri().'|'.parent::resolveRequestSignature($request));
    }
}
