<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Support\Dashboard;
use HighEpsilon\Platform\Support\LawyerOnboarding;
use HighEpsilon\Platform\Meet\MeetLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PortalController extends Controller
{
    public function dashboard(Request $request)
    {
        $application = $request->user()->account_type === 'lawyer' ? DB::table('lawyer_applications')->where('user_id', $request->user()->id)->first() : null;
        $files = $application ? DB::table('credential_files')->where('lawyer_application_id', $application->id)->get() : collect();
        $user = $request->user();
        $active = $user->account_status === 'active' && $user->hasVerifiedEmail();
        $practices = $active && in_array($user->account_type, ['lawyer', 'staff'], true) ? Dashboard::practice($user) : [];
        $client = $active && $user->account_type === 'client' ? Dashboard::client($user) : null;
        $profile = $user->account_type === 'lawyer' ? DB::table('lawyer_profiles')->where('user_id', $user->id)->first() : null;

        $meetings = $active && in_array($user->account_type, ['lawyer', 'client'], true) ? $this->meetings($user) : collect();
        $recentHearings = $active
            ? ($user->account_type === 'client' ? Dashboard::clientHearingsThreeDays($user) : Dashboard::hearingsThreeDays($user))
            : collect();

        $onboarding = $user->account_type === 'lawyer' ? LawyerOnboarding::for($user) : null;

        return view('platform::portal-dashboard', compact('application', 'files', 'practices', 'client', 'profile', 'meetings', 'recentHearings', 'onboarding'));
    }

    public function hearings(Request $request)
    {
        $user = $request->user();
        abort_unless($user->account_status === 'active' && $user->hasVerifiedEmail(), 403);
        $filters = $request->validate(['when' => 'nullable|in:'.implode(',', array_keys(Dashboard::HEARING_PERIODS)), 'practice' => 'nullable|integer', 'q' => 'nullable|string|max:100']);
        $hearings = $user->account_type === 'client'
            ? Dashboard::clientHearings($user, array_filter($filters))
            : Dashboard::hearings($user, array_filter($filters));

        return view('platform::hearings', compact('hearings'));
    }

    /** The next call consultations with their Meet link, for the top of the dashboard. */
    private function meetings(object $user)
    {
        [$mine, $theirs] = $user->account_type === 'lawyer' ? ['lawyer_id', 'client_id'] : ['client_id', 'lawyer_id'];

        return DB::table('bookings')->join('users', 'users.id', '=', "bookings.$theirs")->where("bookings.$mine", $user->id)
            ->where('bookings.status', 'confirmed')->whereIn('bookings.mode', MeetLinks::MODES)->where('bookings.ends_at', '>', now()->utc()->toDateTimeString())
            ->orderBy('bookings.starts_at')->limit(3)->select('bookings.*', 'users.name as with_name')->get()
            ->map(function ($b) {
                $b->meet_url = MeetLinks::shownFor($b);

                return $b;
            })->filter(fn ($b) => $b->meet_url)->values();
    }

    public function submit(Request $request)
    {
        app(LawyerApplicationController::class)->submit($request);

        return redirect('/dashboard')->with('status', 'Professional details submitted. Upload credentials for this revision.');
    }

    public function upload(Request $request)
    {
        app(CredentialController::class)->upload($request);

        return redirect('/dashboard')->with('status', 'Credential uploaded privately and queued for scanning.');
    }
}
