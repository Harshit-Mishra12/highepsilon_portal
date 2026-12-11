<?php

namespace App\Http\Controllers;

use App\Backend\Backend;
use HighEpsilon\Platform\Api\Chrome;
use HighEpsilon\Platform\Api\ViewData;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Every Website page except the sign-in forms: forward to the same path on the backend API, then
 *  - render the named shared view from the returned page data,
 *  - follow a returned redirect (with its flash message),
 *  - turn validation errors and refused form actions (403/409/422/429) into the usual "back with errors",
 *  - stream files and data responses through unchanged.
 */
class ProxyController extends Controller
{
    private const PASS_HEADERS = ['Content-Type', 'Content-Disposition', 'Cache-Control', 'X-Content-Type-Options', 'Content-Security-Policy',
        'ETag', 'X-Page-Count', 'Referrer-Policy', 'Retry-After'];

    public function __invoke(Request $request)
    {
        $page = ! ($request->expectsJson() || $request->ajax());
        try {
            $response = Backend::forward($request, $page);
        } catch (ConnectionException) {
            abort(503, 'The service is temporarily unavailable. Please try again shortly.');
        }
        $status = $response->status();
        if ($status === 401) {
            Auth::guard()->signOut();

            return $page ? redirect('/login')->with('status', 'Please sign in to continue.') : response()->json(['message' => 'Unauthenticated.'], 401);
        }
        $json = str_contains((string) $response->header('Content-Type'), 'json') ? $response->json() : null;

        if (is_array($json) && isset($json['__page'])) {
            Auth::guard()->remember($json['user'] ?? null);
            session(['backend.chrome' => $json['chrome'] ?? null]);
            Chrome::set($json['chrome'] ?? null);
            if ($json['__page'] === 'redirect') {
                return $page ? redirect($json['to'])->with('status', $json['flash'] ?? null) : response()->json(['redirect' => $json['to'], 'flash' => $json['flash'] ?? null]);
            }
            if (! $page) {
                return response()->json($json, $status);
            }
            abort_unless(str_starts_with((string) $json['view'], 'platform::'), 502);

            return response()->view($json['view'], ViewData::import($json['data'], '/'.ltrim($request->path(), '/'), $request->query()), $status);
        }

        if ($page && is_array($json)) {
            // A rule that refuses a form action (no plan, no permission, details missing) keeps the user on the page and says why.
            $refused = ! $request->isMethodSafe() && in_array($status, [403, 409, 422, 429], true);
            $reason = $status === 429 ? 'Too many attempts. Please wait a minute, then try again.' : (($json['message'] ?? null) ?: 'You do not have permission to do this.');
            $errors = $status === 422 && isset($json['errors']) ? $json['errors'] : ($refused ? ['action' => $reason] : null);
            if ($errors) {
                return back()->withErrors($errors)->withInput($request->except(['password', 'password_confirmation', 'current_password']));
            }
            if ($status >= 400) {
                abort($status, (string) ($json['message'] ?? ''));
            }
            if (is_string($json['message'] ?? null)) {
                return ($request->isMethod('GET') ? redirect('/dashboard') : back())->with('status', $json['message']);
            }
        }

        $headers = collect(self::PASS_HEADERS)->mapWithKeys(fn ($h) => [$h => $response->header($h)])->filter()->all();

        return response($response->body(), $status, $headers);
    }
}
