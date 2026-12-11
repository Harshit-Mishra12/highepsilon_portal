<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\PasswordPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeamSetupController extends Controller
{
    private function invitation(int $id, string $hash): object
    {
        $record = DB::table('team_invitations')->where('id', $id)->first();
        abort_unless($record && hash_equals(sha1($record->email), $hash), 404);
        abort_unless($record->status === 'pending' && now()->lt($record->expires_at) && in_array($record->role, ['clerk', 'accountant'], true), 409, 'Invitation unavailable. Ask the practice administrator for a new invitation.');

        return $record;
    }

    public function show(int $invitation, string $hash)
    {
        $record = $this->invitation($invitation, $hash);

        return view('platform::team-setup', compact('record'));
    }

    public function store(Request $request, int $invitation, string $hash)
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'mobile' => 'required|string|max:30', 'password' => ['required', 'confirmed', PasswordPolicy::rule()]]);
        $user = DB::transaction(function () use ($invitation, $hash, $data) {
            DB::table('team_invitations')->where('id', $invitation)->lockForUpdate()->first();
            $record = $this->invitation($invitation, $hash);
            abort_if(User::where('email', $record->email)->exists(), 409, 'An account already exists. Sign in or use password recovery.');
            $user = new User([...$data, 'email' => $record->email]);
            $user->account_type = 'staff';
            $user->save();
            Audit::record($user->id, 'account.invited_staff_registered', 'user', $user->id);
            $user->sendEmailVerificationNotification();

            return $user;
        });

        return redirect('/login')->with('status', 'Account created for '.$user->email.'. Check your email to activate it, sign in, then accept the invitation in My practices.');
    }
}
