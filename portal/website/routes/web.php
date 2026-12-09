<?php

use App\Http\Controllers\ProxyController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

/*
 * The Website is a thin front end (ADR-003). It renders the sign-in forms itself and forwards every other page,
 * form, file and AJAX call to the same path on the backend REST API (the Admin project, /api/v1).
 * It has no database: the backend enforces every rule.
 */

Route::get('/', fn () => view('home'));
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

// Everything else goes to the backend API. The backend decides access; the Website only renders.
Route::any('/{path}', ProxyController::class)->where('path', '.*');
