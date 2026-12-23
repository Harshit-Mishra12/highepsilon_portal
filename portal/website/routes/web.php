<?php

use App\Http\Controllers\ProxyController;
use App\Http\Controllers\SessionController;
use HighEpsilon\Platform\Push\WebConfig;
use Illuminate\Support\Facades\Route;

/*
 * The Website is a thin front end (ADR-003). It renders the sign-in forms itself and forwards every other page,
 * form, file and AJAX call to the same path on the backend REST API (the Admin project, /api/v1).
 * It has no database: the backend enforces every rule.
 */

Route::get('/', fn () => view('home'));
Route::view('/privacy', 'privacy')->name('privacy');
Route::view('/terms', 'terms')->name('terms');
Route::get('/lawyer', fn () => redirect(auth()->check() ? '/dashboard' : '/login'));
Route::get('/client', fn () => redirect(auth()->check() ? '/dashboard' : '/login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => view('platform::auth', ['mode' => 'login']))->name('login');
    Route::post('/login', [SessionController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/register/{type}', fn (string $type) => view('platform::auth', ['mode' => 'register', 'type' => $type]))->where('type', 'lawyer|client');
    Route::post('/register', [SessionController::class, 'register'])->middleware('throttle:10,1');
});
Route::get('/forgot-password', fn () => view('platform::auth', ['mode' => 'forgot']));
Route::get('/reset-password/{token}', fn (string $token) => view('platform::auth', ['mode' => 'reset', 'token' => $token]));
Route::post('/logout', [SessionController::class, 'logout']);

// Browser notifications: the service worker must be served from the site root.
Route::get('/firebase-messaging-sw.js', function () {
    $firebase = WebConfig::get();
    abort_unless($firebase, 404);
    $cdn = 'https://www.gstatic.com/firebasejs/10.14.1';

    return response("importScripts('$cdn/firebase-app-compat.js');\nimportScripts('$cdn/firebase-messaging-compat.js');\n"
        .'firebase.initializeApp('.json_encode($firebase['app']).");\nfirebase.messaging();\n", 200, ['Content-Type' => 'application/javascript', 'Cache-Control' => 'no-cache']);
});

// Everything else goes to the backend API. The backend decides access; the Website only renders.
Route::any('/{path}', ProxyController::class)->where('path', '.*');
