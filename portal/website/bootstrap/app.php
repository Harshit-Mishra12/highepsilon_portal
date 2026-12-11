<?php

use HighEpsilon\Platform\Http\Middleware\Throttle;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Env;

// Both apps can run inside one PHP process (Laragon's Apache module). putenv() is process-wide there, so one app's
// .env (including APP_KEY) could leak into the other. Keep .env values per request instead.
Env::disablePutenv();

// Thin front end (ADR-003): no database, no queues, no broadcasting. The backend REST API is the only data source.
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias(['throttle' => Throttle::class]);
        // Behind the host's HTTPS proxy: trust it so links use https and rate limits see the visitor's address.
        $middleware->trustProxies(at: array_filter(explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1'))));
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
