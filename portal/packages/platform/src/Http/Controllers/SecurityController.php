<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Mfa;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** PL-01 sign-in security: optional authenticator-app step, recovery codes, and the list of signed-in devices with sign-out controls. */
class SecurityController extends Controller
{
    private function password(Request $request): void
    {
        if (! Mfa::passwordOk($request->user(), $request->input('current_password'))) {
            throw ValidationException::withMessages(['current_password' => ['The current password is not correct.']]);
        }
    }

    private function currentTokenId(Request $request): ?int
    {
        $token = $request->user()->currentAccessToken();

        return $token && isset($token->id) ? (int) $token->id : null;
    }

    private function currentSessionId(Request $request): ?string
    {
        return $request->hasSession() ? $request->session()->getId() : null;
    }

    public function show(Request $request)
    {
        $user = $request->user();
        $secret = Mfa::pending($user) ? Mfa::secret($user) : null;
        $currentToken = $this->currentTokenId($request);
        $currentSession = $this->currentSessionId($request);
        $devices = $user->tokens()->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->orderByDesc('last_used_at')->orderByDesc('id')->get()
            ->map(fn ($t) => ['name' => $t->name, 'created_at' => $t->created_at, 'last_used_at' => $t->last_used_at, 'expires_at' => $t->expires_at, 'current' => (int) $t->id === $currentToken]);
        $browsers = DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->get()
            ->map(fn ($s) => ['name' => 'Browser sign-in', 'created_at' => null, 'last_used_at' => Carbon::createFromTimestampUTC($s->last_activity), 'expires_at' => null, 'current' => $s->id === $currentSession]);

        return view('platform::security', [
            'user' => $user, 'offered' => Mfa::offered(), 'active' => Mfa::active($user), 'pending' => Mfa::pending($user),
            'secret' => $secret ? trim(chunk_split($secret, 4, ' ')) : null, 'uri' => $secret ? Mfa::uri($user, $secret) : null,
            'codesLeft' => Mfa::recoveryCodesLeft($user), 'devices' => $devices->concat($browsers),
        ]);
    }

    public function start(Request $request)
    {
        abort_unless(Mfa::offered(), 403, 'Two-step sign-in is not enabled.');
        $this->password($request);
        $user = $request->user();
        abort_if(Mfa::active($user), 409, 'Two-step sign-in is already on.');
        $user->forceFill(['mfa_secret' => Crypt::encryptString(Mfa::newSecret()), 'mfa_confirmed_at' => null, 'mfa_last_step' => null])->save();

        return back()->with('status', 'Add the key to your authenticator app, then enter the 6-digit code to finish.');
    }

    public function confirm(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:12']);
        $user = $request->user();
        abort_unless(Mfa::pending($user), 409, 'Start two-step sign-in first.');
        $step = Mfa::matchingStep(Mfa::secret($user), $data['code']);
        if ($step === null) {
            throw ValidationException::withMessages(['code' => ['That code is not valid. Check the time on your phone and try the next code.']]);
        }
        $user->forceFill(['mfa_confirmed_at' => now(), 'mfa_last_step' => $step])->save();
        $codes = Mfa::issueRecoveryCodes($user);
        Audit::record($user->id, 'account.mfa_enabled', 'user', $user->id);

        return view('platform::security-codes', ['codes' => $codes, 'title' => 'Two-step sign-in is on']);
    }

    public function cancelSetup(Request $request)
    {
        $user = $request->user();
        if (Mfa::pending($user)) {
            $user->forceFill(['mfa_secret' => null, 'mfa_last_step' => null])->save();
        }

        return back()->with('status', 'Setup cancelled.');
    }

    public function disable(Request $request)
    {
        $request->validate(['code' => 'required|string|max:40']);
        $this->password($request);
        $user = $request->user();
        abort_unless(Mfa::active($user), 409, 'Two-step sign-in is not on.');
        if (! Mfa::consume($user, (string) $request->input('code'))) {
            throw ValidationException::withMessages(['code' => ['That code is not valid.']]);
        }
        $user->forceFill(['mfa_secret' => null, 'mfa_confirmed_at' => null, 'mfa_recovery_codes' => null, 'mfa_last_step' => null])->save();
        Audit::record($user->id, 'account.mfa_disabled', 'user', $user->id);

        return back()->with('status', 'Two-step sign-in turned off.');
    }

    public function recovery(Request $request)
    {
        $request->validate(['code' => 'required|string|max:40']);
        $this->password($request);
        $user = $request->user();
        abort_unless(Mfa::active($user), 409, 'Two-step sign-in is not on.');
        if (! Mfa::consume($user, (string) $request->input('code'))) {
            throw ValidationException::withMessages(['code' => ['That code is not valid.']]);
        }
        $codes = Mfa::issueRecoveryCodes($user->refresh());
        Audit::record($user->id, 'account.mfa_recovery_codes_reissued', 'user', $user->id);

        return view('platform::security-codes', ['codes' => $codes, 'title' => 'New recovery codes']);
    }

    public function signOutOthers(Request $request)
    {
        $this->password($request);
        $user = $request->user();
        $token = $this->currentTokenId($request);
        $session = $this->currentSessionId($request);
        $user->tokens()->when($token, fn ($q) => $q->where('id', '!=', $token))->delete();
        DB::table('sessions')->where('user_id', $user->id)->when($session, fn ($q) => $q->where('id', '!=', $session))->delete();
        Audit::record($user->id, 'account.other_sessions_revoked', 'user', $user->id);

        return back()->with('status', 'All other devices were signed out.');
    }

    public function signOutEverywhere(Request $request)
    {
        $this->password($request);
        $user = $request->user();
        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        Audit::record($user->id, 'account.all_sessions_revoked', 'user', $user->id);
        if ($request->hasSession()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect('/login')->with('status', 'You were signed out on every device.');
    }
}
