<?php

namespace OmEpsilon\Platform\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
use OmEpsilon\Platform\Models\User;
use OmEpsilon\Platform\Notifications\AccountLink;
use OmEpsilon\Platform\Support\Audit;
use OmEpsilon\Platform\Support\Settings;

/** PL-01 account settings: name, password, verified email change and a verified account deletion request (signed in or public web route). */
class AccountSettingsController extends Controller
{
    public function show(Request $request)
    {
        $deletion = DB::table('deletion_requests')->where('user_id', $request->user()->id)->orderByDesc('id')->first();

        return view('platform::account', ['user' => $request->user(), 'deletion' => $deletion, 'policy' => Settings::get('deletion_policy_text')]);
    }

    public function name(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:150']);
        $request->user()->forceFill(['name' => $data['name']])->save();
        Audit::record($request->user()->id, 'account.name_changed', 'user', $request->user()->id);

        return back()->with('status', 'Name saved.');
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', \OmEpsilon\Platform\Support\PasswordPolicy::rule()]]);
        $user = $request->user();
        $user->forceFill(['password' => Hash::make($data['password']), 'remember_token' => null])->save();
        $current = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
        $user->tokens()->when($current && isset($current->id), fn ($q) => $q->where('id', '!=', $current->id))->delete();
        Audit::record($user->id, 'account.password_changed', 'user', $user->id);

        return back()->with('status', 'Password changed. Other signed-in sessions were signed out.');
    }

    public function email(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['email' => 'required|email:rfc|max:190|unique:users,email', 'current_password' => 'required|current_password']);
        $user->forceFill(['pending_email' => strtolower($data['email'])])->save();
        $url = \OmEpsilon\Platform\Api\Links::signed('account.email.verify', ['id' => $user->id, 'hash' => sha1($user->pending_email)], now()->addHours(24));
        Notification::route('mail', $user->pending_email)->notify(new AccountLink('Confirm your new email address', 'Open this link to confirm the email change for your account. It expires in 24 hours.', $url, 'Confirm email'));
        $user->notify(new AccountLink('Email change requested', 'An email change was requested for your account. If this was not you, sign in, change your password and contact support.', null, null));
        Audit::record($user->id, 'account.email_change_requested', 'user', $user->id);

        return back()->with('status', 'Check the new address for a confirmation link. Your current email stays active until it is confirmed.');
    }

    public function verifyEmail(Request $request, int $id, string $hash)
    {
        DB::transaction(function () use ($id, $hash) {
            $user = User::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($user->pending_email && hash_equals(sha1($user->pending_email), $hash), 403, 'This link is no longer valid.');
            abort_if(User::where('email', $user->pending_email)->whereKeyNot($user->id)->exists(), 409, 'That email address is already in use.');
            $user->forceFill(['email' => $user->pending_email, 'pending_email' => null, 'email_verified_at' => now()])->save();
            Audit::record($user->id, 'account.email_changed', 'user', $user->id);
        });

        return redirect('/login')->with('status', 'Email address changed.');
    }

    // ---- deletion -------------------------------------------------------------

    private static function open(int $user): ?object
    {
        return DB::table('deletion_requests')->where('user_id', $user)->whereIn('status', ['requested', 'verified'])->first();
    }

    public function requestDeletion(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'reason' => 'nullable|string|max:2000', 'confirm_deletion' => 'accepted']);
        $user = $request->user();
        abort_if(self::open($user->id), 409, 'A deletion request is already being processed.');
        $id = DB::table('deletion_requests')->insertGetId(['user_id' => $user->id, 'channel' => 'web_signed_in', 'status' => 'verified', 'reason' => $data['reason'] ?? null,
            'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($user->id, 'account.deletion_requested', 'deletion_request', $id);

        return back()->with('status', 'Deletion request received and verified. The platform team will process it under the published policy.');
    }

    public function cancelDeletion(Request $request)
    {
        $open = self::open($request->user()->id);
        abort_unless($open, 404);
        DB::table('deletion_requests')->where('id', $open->id)->update(['status' => 'rejected', 'resolution' => 'Withdrawn by the account holder.', 'processed_at' => now(), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'account.deletion_withdrawn', 'deletion_request', $open->id);

        return back()->with('status', 'Deletion request withdrawn.');
    }

    public function publicPage()
    {
        return view('platform::account-deletion', ['policy' => Settings::get('deletion_policy_text'), 'mode' => 'request']);
    }

    /** Same response whether or not the address exists, so the page cannot be used to discover accounts. */
    public function publicRequest(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:190']);
        $user = User::where('email', strtolower($data['email']))->whereIn('account_type', ['lawyer', 'client', 'staff'])->where('account_status', '!=', 'closed')->first();
        if ($user && ! self::open($user->id)) {
            $id = DB::table('deletion_requests')->insertGetId(['user_id' => $user->id, 'channel' => 'web_public', 'status' => 'requested', 'created_at' => now(), 'updated_at' => now()]);
            $url = \OmEpsilon\Platform\Api\Links::signed('account.deletion.confirm', ['deletion' => $id], now()->addHours(24));
            $user->notify(new AccountLink('Confirm your account deletion request', 'Someone asked to delete your account using the public deletion page. If it was you, open the link to confirm. If not, ignore this email; nothing changes.', $url, 'Review request'));
            Audit::record(null, 'account.deletion_link_sent', 'deletion_request', $id);
        }

        return back()->with('status', 'If an account uses that address, we sent it a confirmation link. The request is processed only after the link is confirmed.');
    }

    public function publicConfirmPage(Request $request, int $deletion)
    {
        $record = DB::table('deletion_requests')->where(['id' => $deletion, 'status' => 'requested'])->first();
        abort_unless($record, 404);

        return view('platform::account-deletion', ['policy' => Settings::get('deletion_policy_text'), 'mode' => 'confirm', 'action' => $request->fullUrl()]);
    }

    public function publicConfirm(Request $request, int $deletion)
    {
        $request->validate(['reason' => 'nullable|string|max:2000', 'confirm_deletion' => 'accepted']);
        $updated = DB::table('deletion_requests')->where(['id' => $deletion, 'status' => 'requested'])
            ->update(['status' => 'verified', 'verified_at' => now(), 'reason' => $request->input('reason'), 'updated_at' => now()]);
        abort_unless($updated, 404);
        Audit::record(null, 'account.deletion_verified', 'deletion_request', $deletion);

        return redirect('/account-deletion')->with('status', 'Deletion request confirmed. The platform team will process it under the published policy.');
    }
}
