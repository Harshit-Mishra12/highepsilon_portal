<?php

use HighEpsilon\Platform\Http\Middleware\Throttle;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Env;

// Both apps can run inside one PHP process (Laragon's Apache module). putenv() is process-wide there, so one app's
// .env (including APP_KEY) could leak into the other. Keep .env values per request instead.
Env::disablePutenv();

// The Admin project is the single backend (ADR-003): Admin panel pages (web.php) and the public REST API (api.php, /api/v1).
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias(['throttle' => Throttle::class]);
        // The Website server forwards the visitor's address so audit records and rate limits apply per visitor.
        $middleware->trustProxies(at: array_filter(explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1'))));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
        // API-05: every 4xx/5xx JSON answer under /api/v1 carries a stable machine-readable `code` next to `message`.
        $exceptions->respond(function ($response, Throwable $e, $request) {
            if (! $request->is('api/*') || $response->getStatusCode() < 400 || ! $response instanceof JsonResponse) {
                return $response;
            }
            $data = $response->getData(true);
            if (is_array($data) && ! isset($data['code'])) {
                $data['code'] = [400 => 'bad_request', 401 => 'unauthenticated', 402 => 'payment_required', 403 => 'forbidden', 404 => 'not_found', 405 => 'method_not_allowed', 409 => 'conflict',
                    410 => 'gone', 413 => 'too_large', 419 => 'session_expired', 422 => 'validation_failed', 429 => 'too_many_requests'][$response->getStatusCode()] ?? ($response->getStatusCode() >= 500 ? 'server_error' : 'error');
                $response->setData($data);
            }

            return $response;
        });
    })
    // Chat channel rules are registered at boot, not from a routes file: production caches routes, which skips route files.
    ->booted(fn () => require __DIR__.'/../routes/channels.php')
    ->create();
