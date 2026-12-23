<?php

/*
 * Public REST API (version 1) for the Website and, later, the Android and iOS apps.
 * The Admin project is the single backend: it owns the database, migrations, business rules, queues and realtime.
 * Paths mirror the Website paths under /api/v1. Page results are JSON envelopes (see PageResponse); data, files and
 * errors are plain responses. Authentication is a bearer token issued by /api/v1/auth/login (Laravel Sanctum).
 */

use HighEpsilon\Platform\Api\AuthController as Auth;
use HighEpsilon\Platform\Api\Middleware\ApiAccount;
use HighEpsilon\Platform\Api\Middleware\PageResponse;
use HighEpsilon\Platform\Http\Controllers\AccountController as Account;
use HighEpsilon\Platform\Http\Controllers\AccountSettingsController as Settings;
use HighEpsilon\Platform\Http\Controllers\BookingController as Bookings;
use HighEpsilon\Platform\Http\Controllers\BrowserAccountController as Browser;
use HighEpsilon\Platform\Http\Controllers\ChatController as Chat;
use HighEpsilon\Platform\Http\Controllers\ClientDraftController as ClientDrafts;
use HighEpsilon\Platform\Http\Controllers\CredentialController as Credentials;
use HighEpsilon\Platform\Http\Controllers\DeviceController as Devices;
use HighEpsilon\Platform\Http\Controllers\DictationController;
use HighEpsilon\Platform\Http\Controllers\DraftController as Drafts;
use HighEpsilon\Platform\Http\Controllers\EarningsController as Earnings;
use HighEpsilon\Platform\Http\Controllers\FileController as Files;
use HighEpsilon\Platform\Http\Controllers\NoticeController as Notices;
use HighEpsilon\Platform\Http\Controllers\PaymentController as Payment;
use HighEpsilon\Platform\Http\Controllers\PortalController as Portal;
use HighEpsilon\Platform\Http\Controllers\ProfileController as Profiles;
use HighEpsilon\Platform\Http\Controllers\SecurityController as Security;
use HighEpsilon\Platform\Http\Controllers\SupportController as Support;
use HighEpsilon\Platform\Http\Controllers\TeamSetupController as TeamSetup;
use HighEpsilon\Platform\Http\Controllers\WorkspaceController as Workspace;
use HighEpsilon\Platform\Http\Middleware\ActiveAccount;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::middleware([ApiAccount::class, PageResponse::class])->group(function () {
    // Sign-in for API clients.
    Route::post('/auth/login', [Auth::class, 'login'])->middleware('throttle:5,1');
    Route::post('/auth/register', [Auth::class, 'register'])->middleware('throttle:6,1');
    Route::get('/chrome', [Auth::class, 'chrome']); // public layout data (settings; counts when signed in)

    // Public pages and recovery.
    Route::post('/payments/webhook', [Payment::class, 'webhook'])->middleware('throttle:120,1'); // authenticated by provider signature
    Route::get('/plans', [Payment::class, 'plans']);
    Route::get('/lawyers', [Profiles::class, 'directory']);
    Route::get('/lawyers/{publicId}', [Profiles::class, 'show']);
    Route::post('/forgot-password', [Browser::class, 'forgot'])->middleware('throttle:3,1');
    Route::post('/reset-password', [Browser::class, 'reset'])->middleware('throttle:5,1');
    Route::get('/email/verify/{id}/{hash}', [Account::class, 'verify'])->middleware(['signed:relative', 'throttle:6,1'])->name('verification.verify');
    Route::get('/team/setup/{invitation}/{hash}', [TeamSetup::class, 'show'])->middleware(['signed:relative'])->name('team.setup');
    Route::post('/team/setup/{invitation}/{hash}', [TeamSetup::class, 'store'])->middleware(['signed:relative', 'throttle:6,1']);
    Route::get('/account-deletion', [Settings::class, 'publicPage']);
    Route::post('/account-deletion', [Settings::class, 'publicRequest'])->middleware('throttle:3,10');
    Route::get('/account-deletion/confirm/{deletion}', [Settings::class, 'publicConfirmPage'])->whereNumber('deletion')->middleware('signed:relative')->name('account.deletion.confirm');
    Route::post('/account-deletion/confirm/{deletion}', [Settings::class, 'publicConfirm'])->whereNumber('deletion')->middleware(['signed:relative', 'throttle:5,1']);
    Route::get('/account/email/verify/{id}/{hash}', [Settings::class, 'verifyEmail'])->middleware(['signed:relative', 'throttle:6,1'])->name('account.email.verify');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [Auth::class, 'me']);
        Route::post('/auth/logout', [Auth::class, 'logout']);
        Route::get('/dashboard', [Portal::class, 'dashboard']);
        Route::get('/hearings', [Portal::class, 'hearings']);
        Route::post('/verification/resend', [Browser::class, 'resend'])->middleware('throttle:3,1');
        Route::get('/notifications', [Notices::class, 'index']);
        Route::get('/notifications/{id}', [Notices::class, 'open'])->whereNumber('id');
        Route::post('/notifications/read-all', [Notices::class, 'readAll']);
        Route::middleware(ActiveAccount::class)->group(function () {
            Route::post('/devices', [Devices::class, 'register'])->middleware('throttle:20,1');
            Route::post('/devices/revoke', [Devices::class, 'revoke'])->middleware('throttle:20,1');
            Route::get('/practices', [Workspace::class, 'index']);
            Route::post('/practices', [Workspace::class, 'createPractice']);
            Route::get('/shared-with-me', [Workspace::class, 'clientInbox']);
            Route::post('/client-links/{client}/confirm', [Workspace::class, 'confirmLink']);
            Route::post('/team-invitations/{invitation}/accept', [Workspace::class, 'acceptInvitation']);
            Route::get('/profile', [Profiles::class, 'edit']);
            Route::post('/profile', [Profiles::class, 'save']);
            Route::post('/profile/submit', [Profiles::class, 'submit']);
            Route::post('/profile/visibility', [Profiles::class, 'visibility']);
            Route::get('/availability', [Profiles::class, 'availability']);
            Route::post('/availability', [Profiles::class, 'addSlot']);
            Route::post('/availability/bulk', [Profiles::class, 'addBulkSlots']);
            Route::post('/availability/{id}/edit', [Profiles::class, 'editSlot']);
            Route::post('/availability/{id}/cancel', [Profiles::class, 'cancelSlot']);
            Route::get('/files', [Files::class, 'index']);
            Route::post('/files', [Files::class, 'upload'])->middleware('throttle:20,1');
            Route::get('/files/{id}', [Files::class, 'show'])->whereNumber('id');
            Route::post('/files/{id}/delete', [Files::class, 'delete']);
            Route::post('/files/{id}/submit', [Files::class, 'submit']);
            Route::post('/file-shares/{share}/withdraw', [Files::class, 'withdraw']);
            Route::post('/dictation/report', [DictationController::class, 'report'])->middleware('throttle:60,1');
            Route::get('/payments/{ref}', [Payment::class, 'checkout']);
            Route::post('/payments/{ref}/simulate', [Payment::class, 'simulate'])->middleware('throttle:20,1');
            Route::get('/payments/{ref}/receipt', [Payment::class, 'receipt']);
            Route::get('/bookings', [Bookings::class, 'index']);
            Route::post('/slots/{slot}/book', [Bookings::class, 'book'])->whereNumber('slot')->middleware('throttle:10,1');
            Route::post('/bookings/{booking}/add-client', [Bookings::class, 'addClient'])->whereNumber('booking')->middleware('throttle:10,1');
            Route::post('/bookings/{booking}/respond', [Bookings::class, 'respond'])->whereNumber('booking')->middleware('throttle:10,1');
            Route::post('/bookings/{booking}/meet-link', [Bookings::class, 'meetLink'])->whereNumber('booking')->middleware('throttle:10,1');
            Route::post('/bookings/{booking}/cancel', [Bookings::class, 'cancel'])->whereNumber('booking')->middleware('throttle:10,1');
            Route::get('/earnings', [Earnings::class, 'index']);
            Route::post('/earnings/beneficiary', [Earnings::class, 'beneficiary'])->middleware('throttle:10,1');
            Route::post('/earnings/withdraw', [Earnings::class, 'withdraw'])->middleware('throttle:10,1');
            Route::get('/security', [Security::class, 'show']);
            Route::post('/security/mfa/start', [Security::class, 'start'])->middleware('throttle:6,1');
            Route::post('/security/mfa/confirm', [Security::class, 'confirm'])->middleware('throttle:10,1');
            Route::post('/security/mfa/cancel', [Security::class, 'cancelSetup']);
            Route::post('/security/mfa/disable', [Security::class, 'disable'])->middleware('throttle:6,1');
            Route::post('/security/mfa/recovery', [Security::class, 'recovery'])->middleware('throttle:6,1');
            Route::post('/security/sessions/others', [Security::class, 'signOutOthers'])->middleware('throttle:6,1');
            Route::post('/security/sessions/all', [Security::class, 'signOutEverywhere'])->middleware('throttle:6,1');
            Route::get('/account', [Settings::class, 'show']);
            Route::post('/account/name', [Settings::class, 'name']);
            Route::post('/account/password', [Settings::class, 'password'])->middleware('throttle:5,1');
            Route::post('/account/email', [Settings::class, 'email'])->middleware('throttle:3,10');
            Route::post('/account/deletion', [Settings::class, 'requestDeletion'])->middleware('throttle:3,10');
            Route::post('/account/deletion/cancel', [Settings::class, 'cancelDeletion']);
            Route::get('/messages', [Chat::class, 'index']);
            Route::post('/messages/start/{client}', [Chat::class, 'start'])->whereNumber('client');
            Route::post('/messages/booking/{booking}', [Chat::class, 'startBooking'])->whereNumber('booking');
            Route::get('/messages/{id}', [Chat::class, 'show'])->whereNumber('id');
            Route::post('/messages/{id}/meet', [Chat::class, 'meet'])->whereNumber('id')->middleware('throttle:10,1');
            Route::get('/messages/{id}/poll', [Chat::class, 'poll'])->whereNumber('id')->middleware('throttle:60,1');
            Route::post('/messages/{id}', [Chat::class, 'send'])->whereNumber('id')->middleware('throttle:30,1');
            Route::get('/messages/{id}/files/{message}', [Chat::class, 'file'])->whereNumber(['id', 'message']);
            Route::get('/support', [Support::class, 'index']);
            Route::post('/support', [Support::class, 'store'])->middleware('throttle:5,1');
            Route::get('/support/{id}', [Support::class, 'show'])->whereNumber('id');
            Route::post('/support/{id}', [Support::class, 'reply'])->whereNumber('id')->middleware('throttle:10,1');
            // CL-03: a Client's own applications.
            Route::get('/my-documents', [ClientDrafts::class, 'index']);
            Route::get('/my-documents/create', [ClientDrafts::class, 'create']);
            Route::post('/my-documents', [ClientDrafts::class, 'store'])->middleware('throttle:20,1');
            Route::get('/my-documents/{id}', [ClientDrafts::class, 'show'])->whereNumber('id')->middleware('throttle:60,1');
            Route::post('/my-documents/{id}', [ClientDrafts::class, 'save'])->whereNumber('id')->middleware('throttle:60,1');
            Route::get('/my-documents/{id}/revisions/{revision}/preview', [ClientDrafts::class, 'preview'])->whereNumber(['id', 'revision'])->middleware('throttle:30,1');
            Route::post('/my-documents/{id}/revisions/{revision}/finalise', [ClientDrafts::class, 'finalise'])->whereNumber(['id', 'revision'])->middleware('throttle:20,1');
            Route::get('/my-documents/{id}/outputs/{output}', [ClientDrafts::class, 'download'])->whereNumber(['id', 'output']);
            Route::get('/signatures', [Drafts::class, 'signatures']);
            Route::post('/signatures', [Drafts::class, 'addSignature'])->middleware('throttle:10,1');
            Route::get('/signatures/{id}/image', [Drafts::class, 'signatureImage'])->whereNumber('id');
            Route::post('/signatures/{id}/delete', [Drafts::class, 'deleteSignature'])->whereNumber('id');
            Route::get('/confirmations/{id}/preview', [Drafts::class, 'clientPreview'])->whereNumber('id');
            Route::post('/confirmations/{id}', [Drafts::class, 'clientRespond'])->whereNumber('id');
            Route::prefix('/practices/{practice}')->group(function () {
                Route::get('/', [Workspace::class, 'overview']);
                Route::get('/billing', [Payment::class, 'billing']);
                Route::post('/billing/checkout', [Payment::class, 'planCheckout'])->middleware('throttle:10,1');
                Route::get('/clients', [Workspace::class, 'clients']);
                Route::post('/clients', [Workspace::class, 'saveClient']);
                Route::post('/clients/{client}/link', [Workspace::class, 'linkClient']);
                Route::get('/cases', [Workspace::class, 'cases']);
                Route::post('/cases', [Workspace::class, 'createCase']);
                Route::get('/cases/{case}', [Workspace::class, 'showCase']);
                Route::post('/cases/{case}', [Workspace::class, 'editCase']);
                Route::post('/cases/{case}/assignments', [Workspace::class, 'assign']);
                Route::post('/cases/{case}/updates', [Workspace::class, 'share']);
                Route::post('/cases/{case}/updates/{update}/revoke', [Workspace::class, 'revoke']);
                Route::get('/cases/{case}/fees', [Workspace::class, 'fees']);
                Route::post('/cases/{case}/fees', [Workspace::class, 'addFee']);
                Route::get('/cases/{case}/fees/{entry}/output', [Workspace::class, 'feeOutput']);
                Route::post('/cases/{case}/tasks', [Workspace::class, 'addTask']);
                Route::post('/cases/{case}/tasks/{task}', [Workspace::class, 'updateTask']);
                Route::post('/cases/{case}/events', [Workspace::class, 'addEvent']);
                Route::post('/cases/{case}/events/{event}', [Workspace::class, 'editEvent']);
                Route::post('/cases/{case}/events/{event}/cancel', [Workspace::class, 'cancelEvent']);
                Route::get('/files', [Files::class, 'practiceFiles']);
                Route::post('/files', [Files::class, 'uploadPractice'])->middleware('throttle:20,1');
                Route::post('/cases/{case}/files', [Files::class, 'uploadCase'])->middleware('throttle:20,1');
                Route::post('/cases/{case}/files/{file}/share', [Files::class, 'shareWithClient']);
                Route::post('/file-shares/{share}/revoke', [Files::class, 'revokePracticeShare']);
                Route::get('/drafts', [Drafts::class, 'index']);
                Route::get('/drafts/create', [Drafts::class, 'create']);
                Route::post('/drafts', [Drafts::class, 'store'])->middleware('throttle:20,1');
                Route::prefix('/drafts/{id}')->whereNumber('id')->group(function () {
                    Route::get('/', [Drafts::class, 'show']);
                    Route::post('/', [Drafts::class, 'save'])->middleware('throttle:60,1');
                    Route::post('/fork', [Drafts::class, 'fork']);
                    Route::post('/migrate', [Drafts::class, 'migrate']);
                    Route::get('/revisions/{revision}/pages', [Drafts::class, 'pages'])->whereNumber('revision')->middleware('throttle:30,1');
                    Route::get('/revisions/{revision}/preview', [Drafts::class, 'preview'])->whereNumber('revision')->middleware('throttle:30,1');
                    Route::post('/revisions/{revision}/review', [Drafts::class, 'review'])->whereNumber('revision');
                    Route::post('/revisions/{revision}/request-confirmation', [Drafts::class, 'requestConfirmation'])->whereNumber('revision');
                    Route::get('/revisions/{revision}/sign', [Drafts::class, 'signPage'])->whereNumber('revision');
                    Route::get('/revisions/{revision}/sign/preview', [Drafts::class, 'signPreview'])->whereNumber('revision')->middleware('throttle:30,1');
                    Route::post('/revisions/{revision}/sign', [Drafts::class, 'sign'])->whereNumber('revision');
                    Route::post('/revisions/{revision}/finalise', [Drafts::class, 'finalise'])->whereNumber('revision')->middleware('throttle:20,1');
                    Route::get('/outputs/{output}', [Drafts::class, 'download'])->whereNumber('output');
                    Route::post('/outputs/{output}/case-file', [Drafts::class, 'toCaseFiles'])->whereNumber('output');
                    Route::post('/outputs/{output}/share', [Drafts::class, 'shareOutputWithClient'])->whereNumber('output');
                });
                Route::get('/groups', [Chat::class, 'groups']);
                Route::post('/groups', [Chat::class, 'createGroup']);
                Route::post('/groups/{group}/members', [Chat::class, 'groupMembers'])->whereNumber('group');
                Route::get('/calendar', [Workspace::class, 'calendar']);
                Route::get('/team', [Workspace::class, 'team']);
                Route::post('/team/invitations', [Workspace::class, 'invite'])->middleware('throttle:10,1');
                Route::post('/team/invitations/{invitation}/cancel', [Workspace::class, 'cancelInvitation']);
                Route::post('/team/members/{user}', [Workspace::class, 'changeMember']);
            });
            Route::post('/lawyer/application', [Portal::class, 'submit']);
            Route::post('/lawyer/credentials', [Portal::class, 'upload'])->middleware('throttle:10,1');
            Route::get('/credentials/{id}/download', [Credentials::class, 'download']);
        });
        Route::get('/applications/{id}/credentials', [Credentials::class, 'index'])->middleware(ActiveAccount::class);
    });
});

// Realtime channel authorisation for Reverb (bearer token, same eligibility rules as the HTTP endpoints).
Broadcast::routes(['middleware' => [ApiAccount::class, 'auth:sanctum', ActiveAccount::class]]);
