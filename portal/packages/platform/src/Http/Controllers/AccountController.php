<?php

namespace OmEpsilon\Platform\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use OmEpsilon\Platform\Models\User;
use OmEpsilon\Platform\Support\Audit;

class AccountController extends Controller
{
    public function session(Request $request)
    {
        $user = $request->user();

        return response()->json(['csrf_token' => csrf_token(), 'user' => $user,
            'application' => $user && $user->account_type === 'lawyer'
                ? DB::table('lawyer_applications')->where('user_id', $user->id)->first() : null]);
    }

    public function register(Request $request)
    {
        abort_unless(config('platform.surface') === 'website', 404);
        $data = $request->validate([
            'name' => 'required|string|max:150', 'email' => 'required|email|max:255|unique:users',
            'mobile' => 'required|string|max:30', 'password' => ['required', 'confirmed', \OmEpsilon\Platform\Support\PasswordPolicy::rule()],
            'account_type' => 'required|in:lawyer,client',
        ]);
        $user = DB::transaction(function () use ($data) {
            $user = new User(collect($data)->only(['name', 'email', 'mobile', 'password'])->all());
            $user->account_type = $data['account_type'];
            $user->save();
            Audit::record($user->id, 'account.registered', 'user', $user->id);
            $user->sendEmailVerificationNotification();

            return $user;
        });
        $user->refresh();
        Auth::login($user);
        $request->session()->regenerate();

        return response()->json(['user' => $user, 'message' => 'Verification email queued. Verify your email to activate your account.'], 201);
    }

    public function login(Request $request)
    {
        $request->validate(['email' => 'required|email', 'password' => 'required|string', 'code' => 'nullable|string|max:40']);
        Auth::login(\OmEpsilon\Platform\Support\SignIn::verify($request, config('platform.login_types', [])));
        $request->session()->regenerate();

        return $this->session($request);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out.']);
    }

    public function verify(Request $request, int $id, string $hash)
    {
        DB::transaction(function () use ($id, $hash) {
            $user = User::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals(sha1($user->email), $hash), 403);
            abort_if($user->hasVerifiedEmail(), 409, 'This verification link has already been used.');
            abort_unless($user->account_status === 'unverified', 403);
            $user->email_verified_at = now();
            $user->account_status = 'active';
            $user->public_id = match ($user->account_type) { 'lawyer' => 'LAW-', 'staff' => 'STF-', default => 'CLI-' }.Str::ulid();
            $user->save();
            Audit::record($user->id, 'account.activated', 'user', $user->id);
        });

        if (\OmEpsilon\Platform\Api\Api::isPage($request)) {
            return redirect('/dashboard')->with('status', 'Email verified. Your basic account is active.');
        }

        return response()->json(['message' => 'Email verified. Your basic account is active. Return to your panel and refresh.']);
    }

    public function resend(Request $request)
    {
        abort_if($request->user()->hasVerifiedEmail(), 409, 'Email is already verified.');
        abort_unless($request->user()->account_status === 'unverified', 403);
        $request->user()->sendEmailVerificationNotification();

        return response()->json(['message' => 'Verification email queued.']);
    }

    public function forgot(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        if (User::where('email', $request->email)->whereIn('account_type', config('platform.login_types', []))->exists()) {
            Password::sendResetLink($request->only('email'));
        }

        return response()->json(['message' => 'If the account is eligible, a recovery email will be sent.']);
    }

    public function reset(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'token' => 'required|string',
            'password' => ['required', 'confirmed', \OmEpsilon\Platform\Support\PasswordPolicy::rule()]]);
        if (! User::where('email', $data['email'])->whereIn('account_type', config('platform.login_types', []))->exists()) {
            throw ValidationException::withMessages(['token' => ['The recovery link could not be verified.']]);
        }
        $status = Password::reset($data, function (User $user, string $password) {
            DB::transaction(function () use ($user, $password) {
                $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)]);
                // Admin-created support staff prove control of their mailbox by completing this emailed link.
                if ($user->account_type === 'admin' && ! $user->email_verified_at) {
                    $user->email_verified_at = now();
                }
                $user->save();
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $user->tokens()->delete();
                Audit::record($user->id, 'account.password_reset', 'user', $user->id);
            });
        });
        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['token' => [__($status)]]);
        }

        return response()->json(['message' => 'Password reset. Sign in again.']);
    }
}
