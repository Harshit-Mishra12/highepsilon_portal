<?php

namespace App\Http\Controllers;

use HighEpsilon\Platform\Http\Controllers\ProfileController;
use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Support\AdminAccess;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** SA-01 profile publication review, SA-05 settings and administrative staff capabilities. */
class GovernanceController extends Controller
{
    public function profiles(Request $request)
    {
        $data = $request->validate(['status' => 'nullable|in:pending_review,published,changes_requested,draft']);
        $profiles = DB::table('lawyer_profiles')->join('users', 'users.id', '=', 'lawyer_profiles.user_id')
            ->where('lawyer_profiles.status', $data['status'] ?? 'pending_review')->select('lawyer_profiles.*', 'users.name', 'users.public_id', 'users.account_status')
            ->orderBy('lawyer_profiles.updated_at')->paginate(25)->withQueryString();

        return view('governance.profiles', ['profiles' => $profiles, 'status' => $data['status'] ?? 'pending_review']);
    }

    public function profile(int $id)
    {
        $profile = DB::table('lawyer_profiles')->join('users', 'users.id', '=', 'lawyer_profiles.user_id')->where('lawyer_profiles.id', $id)
            ->select('lawyer_profiles.*', 'users.name', 'users.public_id', 'users.account_status')->first();
        abort_unless($profile, 404);
        $application = DB::table('lawyer_applications')->where('user_id', $profile->user_id)->first();
        $reviews = DB::table('profile_reviews')->where('lawyer_profile_id', $id)->orderByDesc('id')->get();
        Audit::record(auth()->id(), 'profile.review_viewed', 'lawyer_profile', $id);

        return view('governance.profile', ['profile' => $profile, 'draft' => json_decode($profile->draft, true),
            'published' => $profile->published ? json_decode($profile->published, true) : null, 'application' => $application, 'reviews' => $reviews]);
    }

    public function decideProfile(Request $request, int $id)
    {
        ProfileController::decide($request, $id);

        return redirect('/profiles/'.$id)->with('status', 'Profile decision recorded.');
    }

    public function settings()
    {
        $values = DB::table('platform_settings')->pluck('value', 'key');

        return view('governance.settings', ['keys' => Settings::KEYS, 'values' => $values]);
    }

    public function saveSettings(Request $request)
    {
        $rules = collect(Settings::KEYS)->mapWithKeys(fn ($meta, $key) => [$key => $meta['type'] === 'url' ? 'nullable|url:https,http|max:2048' : 'nullable|string|max:5000'])->all();
        $data = $request->validate($rules);
        DB::transaction(function () use ($data, $request) {
            foreach ($data as $key => $value) {
                DB::table('platform_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_by' => $request->user()->id, 'updated_at' => now(), 'created_at' => now()]);
            }
            Audit::record($request->user()->id, 'settings.updated', 'platform_settings', 'all');
        });

        return back()->with('status', 'Settings saved.');
    }

    public function staff()
    {
        $staff = DB::table('users')->where('account_type', 'admin')->orderBy('id')->get(['id', 'name', 'email', 'admin_role', 'admin_capabilities', 'account_status']);

        return view('governance.staff', ['staff' => $staff, 'capabilities' => AdminAccess::CAPABILITIES]);
    }

    public function createStaff(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'email' => 'required|email|max:255|unique:users,email',
            'capabilities' => 'required|array|min:1', 'capabilities.*' => 'in:'.implode(',', array_keys(AdminAccess::CAPABILITIES))]);
        $user = DB::transaction(function () use ($data, $request) {
            // Random unusable password: the staff member sets their own through the reset link; no credential is shared.
            $user = new User(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'password' => Str::random(48)]);
            $user->forceFill(['account_type' => 'admin', 'account_status' => 'active', 'email_verified_at' => null, 'admin_role' => 'support_executive',
                'admin_capabilities' => json_encode(array_values($data['capabilities']))])->save();
            Audit::record($request->user()->id, 'admin.staff_created', 'user', $user->id);

            return $user;
        });
        Password::broker()->sendResetLink(['email' => $user->email]);

        return back()->with('status', 'Support staff account created. A password-setup link was emailed; their email is verified when they set the password.');
    }

    public function updateStaff(Request $request, int $user)
    {
        $data = $request->validate(['capabilities' => 'nullable|array', 'capabilities.*' => 'in:'.implode(',', array_keys(AdminAccess::CAPABILITIES)), 'status' => 'required|in:active,suspended']);
        abort_if($user === $request->user()->id, 409, 'You cannot change your own administrative access.');
        DB::transaction(function () use ($data, $request, $user) {
            $record = DB::table('users')->where(['id' => $user, 'account_type' => 'admin'])->lockForUpdate()->first();
            abort_unless($record && $record->admin_role === 'support_executive', 404);
            DB::table('users')->where('id', $user)->update(['admin_capabilities' => json_encode(array_values($data['capabilities'] ?? [])), 'account_status' => $data['status'],
                'remember_token' => null, 'updated_at' => now()]);
            DB::table('sessions')->where('user_id', $user)->delete();
            Audit::record($request->user()->id, 'admin.staff_updated', 'user', $user);
        });

        return back()->with('status', 'Staff access updated and existing sessions ended.');
    }
}
