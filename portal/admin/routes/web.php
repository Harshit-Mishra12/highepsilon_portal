<?php

use App\Http\Controllers\AdminPanelController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GovernanceController as Governance;
use App\Http\Controllers\LifecycleController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\TemplateController as Templates;
use App\Http\Controllers\TransactionsController;
use HighEpsilon\Platform\Http\Controllers\AccountController as Account;
use HighEpsilon\Platform\Http\Controllers\BrowserAccountController as Browser;
use HighEpsilon\Platform\Http\Controllers\CredentialController as Credentials;
use HighEpsilon\Platform\Http\Controllers\LawyerApplicationController as Applications;
use HighEpsilon\Platform\Http\Controllers\SecurityController as Security;
use HighEpsilon\Platform\Http\Controllers\SupportController as Support;
use HighEpsilon\Platform\Http\Middleware\ActiveAccount;
use HighEpsilon\Platform\Http\Middleware\AdminCapability as Cap;
use HighEpsilon\Platform\Http\Middleware\SurfaceAccount;
use Illuminate\Support\Facades\Route;

Route::middleware(SurfaceAccount::class)->group(function () {

    Route::get('/login', fn () => auth()->check() ? redirect('/dashboard') : view('platform::auth', ['mode' => 'login']))->name('login');
    Route::post('/login', [Browser::class, 'login'])->middleware(['guest', 'throttle:5,1']);
    Route::get('/forgot-password', fn () => view('platform::auth', ['mode' => 'forgot']));
    Route::get('/reset-password/{token}', fn (string $token) => view('platform::auth', ['mode' => 'reset', 'token' => $token]));
    Route::post('/forgot-password', [Browser::class, 'forgot'])->middleware('throttle:3,1');
    Route::post('/reset-password', [Browser::class, 'reset'])->middleware('throttle:5,1');
    Route::post('/logout', [Browser::class, 'logout'])->middleware('auth');

    Route::get('/', fn () => redirect(auth()->check() ? '/dashboard' : '/login'));
    Route::middleware(['auth', ActiveAccount::class])->group(function () {
        Route::get('/dashboard', [AdminPanelController::class, 'dashboard']);
        Route::get('/security', [Security::class, 'show']);
        Route::post('/security/mfa/start', [Security::class, 'start'])->middleware('throttle:6,1');
        Route::post('/security/mfa/confirm', [Security::class, 'confirm'])->middleware('throttle:10,1');
        Route::post('/security/mfa/cancel', [Security::class, 'cancelSetup']);
        Route::post('/security/mfa/disable', [Security::class, 'disable'])->middleware('throttle:6,1');
        Route::post('/security/mfa/recovery', [Security::class, 'recovery'])->middleware('throttle:6,1');
        Route::post('/security/sessions/others', [Security::class, 'signOutOthers'])->middleware('throttle:6,1');
        Route::post('/security/sessions/all', [Security::class, 'signOutEverywhere'])->middleware('throttle:6,1');
        Route::middleware(Cap::class.':review_lawyers')->group(function () {
            Route::get('/applications', [AdminPanelController::class, 'applications']);
            Route::get('/applications/{id}', [AdminPanelController::class, 'show']);
            Route::post('/applications/{id}/decision', [AdminPanelController::class, 'decide']);
            Route::get('/credentials/{id}/download', [Credentials::class, 'download']);
            Route::get('/profiles', [Governance::class, 'profiles']);
            Route::get('/profiles/{id}', [Governance::class, 'profile']);
            Route::post('/profiles/{id}/decision', [Governance::class, 'decideProfile']);
        });
        Route::middleware(Cap::class.':manage_accounts')->group(function () {
            Route::get('/practices', [OperationsController::class, 'practices']);
            Route::get('/accounts', [OperationsController::class, 'accounts']);
            Route::post('/accounts/{user}/state', [OperationsController::class, 'account']);
            Route::get('/deletion-requests', [LifecycleController::class, 'index']);
            Route::post('/deletion-requests/{id}', [LifecycleController::class, 'decide'])->whereNumber('id');
        });
        Route::middleware(Cap::class.':manage_plans')->group(function () {
            Route::get('/plans', [OperationsController::class, 'plans']);
            Route::post('/plans', [OperationsController::class, 'createPlan']);
            Route::post('/plans/{id}/{state}', [OperationsController::class, 'setPlanActive'])->whereNumber('id');
            Route::post('/practices/{practice}/plan', [OperationsController::class, 'recordPlan'])->whereNumber('practice');
            Route::get('/rates', [OperationsController::class, 'rates']);
            Route::post('/rates', [OperationsController::class, 'saveRate']);
        });
        Route::middleware(Cap::class.':manage_refunds')->group(function () {
            Route::get('/transactions', [TransactionsController::class, 'index']);
            Route::get('/transactions/{id}', [TransactionsController::class, 'show'])->whereNumber('id');
            Route::post('/transactions/{id}/refund', [TransactionsController::class, 'requestRefund'])->whereNumber('id');
            Route::post('/refunds/{refund}/{decision}', [TransactionsController::class, 'decideRefund'])->whereNumber('refund');
            Route::post('/bookings/{booking}/resolve', [TransactionsController::class, 'resolve'])->whereNumber('booking');
            Route::get('/refunds', [FinanceController::class, 'refunds']);
            Route::get('/payouts', [FinanceController::class, 'payouts']);
            Route::post('/payouts/{payout}/reconcile', [FinanceController::class, 'reconcilePayout'])->whereNumber('payout');
            Route::post('/payouts/{payout}/retry', [FinanceController::class, 'retryPayout'])->whereNumber('payout');
            Route::post('/payout-holds/{user}', [FinanceController::class, 'hold'])->whereNumber('user');
            Route::post('/payout-holds/{user}/release', [FinanceController::class, 'releaseHold'])->whereNumber('user');
            Route::get('/reconciliation', [FinanceController::class, 'reconciliation']);
        });
        Route::get('/reports', [FinanceController::class, 'reports']);
        Route::get('/reports/{name}.csv', [FinanceController::class, 'export'])->where('name', '[a-z]+')->middleware('throttle:20,1');
        Route::middleware(Cap::class.':manage_templates')->group(function () {
            Route::get('/templates', [Templates::class, 'index']);
            Route::post('/templates', [Templates::class, 'store']);
            Route::get('/templates/{id}', [Templates::class, 'show'])->whereNumber('id');
            Route::post('/templates/{id}', [Templates::class, 'updateMeta'])->whereNumber('id');
            Route::post('/templates/{id}/retire', [Templates::class, 'retire'])->whereNumber('id');
            Route::post('/templates/{id}/revisions', [Templates::class, 'newRevision'])->whereNumber('id');
            Route::post('/templates/{id}/revisions/{revision}', [Templates::class, 'saveRevision'])->whereNumber(['id', 'revision']);
            Route::get('/templates/{id}/revisions/{revision}/preview', [Templates::class, 'preview'])->whereNumber(['id', 'revision'])->middleware('throttle:30,1');
            Route::post('/templates/{id}/revisions/{revision}/publish', [Templates::class, 'publish'])->whereNumber(['id', 'revision']);
            Route::post('/templates/{id}/revisions/{revision}/retire', [Templates::class, 'retireRevision'])->whereNumber(['id', 'revision']);
        });
        Route::middleware(Cap::class.':support')->group(function () {
            Route::get('/support', [Support::class, 'queue']);
            Route::get('/support/{id}', [Support::class, 'staffShow'])->whereNumber('id');
            Route::post('/support/{id}', [Support::class, 'staffUpdate'])->whereNumber('id');
        });
        Route::get('/audit', [OperationsController::class, 'audit'])->middleware(Cap::class.':view_audit');
        Route::get('/health', [OperationsController::class, 'health'])->middleware(Cap::class.':manage_settings');
        Route::middleware(Cap::class.':manage_settings')->group(function () {
            Route::get('/settings', [Governance::class, 'settings']);
            Route::post('/settings', [Governance::class, 'saveSettings']);
        });
        Route::middleware(Cap::class.':super')->group(function () {
            Route::get('/staff', [Governance::class, 'staff']);
            Route::post('/staff', [Governance::class, 'createStaff']);
            Route::post('/staff/{user}', [Governance::class, 'updateStaff']);
        });
    });
    Route::prefix('api/admin/v1')->group(function () {
        Route::get('/session', [Account::class, 'session']);
        Route::post('/login', [Account::class, 'login'])->middleware(['guest', 'throttle:5,1']);
        Route::middleware(['auth', ActiveAccount::class, Cap::class.':review_lawyers'])->group(function () {
            Route::get('/admin/applications', [Applications::class, 'index']);
            Route::post('/admin/applications/{id}/decision', [Applications::class, 'decide']);
            Route::get('/applications/{id}/credentials', [Credentials::class, 'index']);
            Route::get('/credentials/{id}/download', [Credentials::class, 'download']);
        });
    });
});
