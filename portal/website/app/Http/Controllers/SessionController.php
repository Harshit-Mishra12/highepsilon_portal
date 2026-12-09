<?php

namespace App\Http\Controllers;

use App\Backend\Backend;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Sign-in, registration and sign-out: the backend checks credentials and issues a token; the Website keeps it in the session. */
class SessionController extends Controller
{
    private function failed($response, Request $request, array $except)
    {
        if ($response->status() === 429) {
            return back()->withErrors(['email' => 'Too many attempts. Wait a minute and try again.'])->withInput($request->except($except));
        }

        return back()->withErrors($response->json('errors') ?: ['email' => $response->json('message') ?: 'The request could not be completed.'])
            ->withInput($request->except($except));
    }

    public function login(Request $request)
    {
        $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        try {
            $response = Backend::call('POST', '/auth/login', ['email' => $request->input('email'), 'password' => $request->input('password'), 'code' => $request->input('code'), 'device_name' => 'website'], $request);
        } catch (ConnectionException) {
            return back()->withErrors(['email' => 'The service is temporarily unavailable.'])->withInput($request->only('email'));
        }
        if (! $response->successful()) {
            return $this->failed($response, $request, ['password', 'code']);
        }
        Auth::guard()->signIn($response->json('token'), $response->json('user'));

        return redirect()->intended('/dashboard');
    }

    public function register(Request $request)
    {
        try {
            $response = Backend::call('POST', '/auth/register', [...$request->only(['name', 'email', 'mobile', 'password', 'password_confirmation', 'account_type']),
                'device_name' => 'website'], $request);
        } catch (ConnectionException) {
            return back()->withErrors(['email' => 'The service is temporarily unavailable.'])->withInput($request->except(['password', 'password_confirmation']));
        }
        if (! $response->successful()) {
            return $this->failed($response, $request, ['password', 'password_confirmation']);
        }
        Auth::guard()->signIn($response->json('token'), $response->json('user'));

        return redirect('/dashboard')->with('status', 'Verification email queued. Open the email to activate your account.');
    }

    public function logout(Request $request)
    {
        try {
            Backend::call('POST', '/auth/logout', [], $request);
        } catch (ConnectionException) {
            // The local session ends regardless; the token also expires on its own.
        }
        Auth::guard()->signOut();

        return redirect('/login');
    }
}
