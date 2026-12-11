<?php

namespace HighEpsilon\Platform\Http\Controllers;

use Illuminate\Http\Request;

class BrowserAccountController extends Controller
{
    public function login(Request $request)
    {
        app(AccountController::class)->login($request);

        return redirect('/dashboard');
    }

    public function register(Request $request)
    {
        app(AccountController::class)->register($request);

        return redirect('/dashboard')->with('status', 'Verification email queued. Open the email to activate your account.');
    }

    public function logout(Request $request)
    {
        app(AccountController::class)->logout($request);

        return redirect('/login');
    }

    public function forgot(Request $request)
    {
        app(AccountController::class)->forgot($request);

        return back()->with('status', 'If the account is eligible, a recovery email will be sent.');
    }

    public function reset(Request $request)
    {
        app(AccountController::class)->reset($request);

        return redirect('/login')->with('status', 'Password reset. Sign in again.');
    }

    public function resend(Request $request)
    {
        app(AccountController::class)->resend($request);

        return back()->with('status', 'Verification email queued.');
    }
}
