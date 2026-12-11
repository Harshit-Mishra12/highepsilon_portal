<?php

namespace HighEpsilon\Platform\Api;

use HighEpsilon\Platform\Api\Middleware\ApiAccount;
use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\PasswordPolicy;
use HighEpsilon\Platform\Support\SignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Token authentication for the Website and (later) mobile apps. Tokens are stored hashed and revoked on sign-out. */
class AuthController
{
    private function issue(User $user, Request $request): array
    {
        $name = mb_substr((string) $request->input('device_name', 'website'), 0, 60) ?: 'website';
        $token = $user->createToken($name, ['*'], now()->addDays((int) config('workspace.token_days', 30)));

        return ['token' => $token->plainTextToken, 'expires_at' => $token->accessToken->expires_at?->toIso8601String(), 'user' => Api::user($user)];
    }

    public function login(Request $request)
    {
        $request->validate(['email' => 'required|email', 'password' => 'required|string', 'code' => 'nullable|string|max:40', 'device_name' => 'nullable|string|max:60']);
        $user = SignIn::verify($request, ApiAccount::TYPES);
        Audit::record($user->id, 'account.signed_in', 'user', $user->id);

        return response()->json($this->issue($user, $request));
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150', 'email' => 'required|email|max:255|unique:users',
            'mobile' => 'required|string|max:30', 'password' => ['required', 'confirmed', PasswordPolicy::rule()],
            'account_type' => 'required|in:lawyer,client', 'device_name' => 'nullable|string|max:60',
        ]);
        $user = DB::transaction(function () use ($data) {
            $user = new User(collect($data)->only(['name', 'mobile', 'password'])->all() + ['email' => $data['email']]);
            $user->account_type = $data['account_type'];
            $user->save();
            Audit::record($user->id, 'account.registered', 'user', $user->id);
            $user->sendEmailVerificationNotification();

            return $user;
        });

        return response()->json([...$this->issue($user->refresh(), $request), 'message' => 'Verification email queued. Verify your email to activate your account.'], 201);
    }

    public function me(Request $request)
    {
        return response()->json(['user' => Api::user($request->user()), 'chrome' => Chrome::forUser($request->user())]);
    }

    public function chrome(Request $request)
    {
        return response()->json(Chrome::forUser($request->user()));
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        if ($token?->id) {
            DB::table('device_tokens')->where('personal_access_token_id', $token->id)->delete();
        }
        $token?->delete();

        return response()->json(['message' => 'Signed out.']);
    }
}
