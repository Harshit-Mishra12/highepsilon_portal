<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Support\Dashboard;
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
        $filters = $request->validate(['when' => 'nullable|in:'.implode(',', array_keys(Dashboard::HEARING_PERIODS)), 'practice' => 'nullable|integer', 'q' => 'nullable|string|max:100']);
        $hearings = $active && in_array($user->account_type, ['lawyer', 'staff'], true) ? Dashboard::hearings($user, array_filter($filters)) : null;
        $client = $active && $user->account_type === 'client' ? Dashboard::client($user) : null;
        $profile = $user->account_type === 'lawyer' ? DB::table('lawyer_profiles')->where('user_id', $user->id)->first() : null;

        return view('platform::portal-dashboard', compact('application', 'files', 'practices', 'client', 'profile', 'hearings'));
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
