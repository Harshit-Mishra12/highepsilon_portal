<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OmEpsilon\Platform\Http\Controllers\LawyerApplicationController;

class AdminPanelController extends Controller
{
    public function dashboard(Request $request)
    {
        $count = fn (string $table, array $where = []) => DB::table($table)->where($where)->count();
        $stats = [
            'Lawyer accounts' => DB::table('users')->where('account_type', 'lawyer')->count(),
            'Client accounts' => DB::table('users')->where('account_type', 'client')->count(),
            'Applications awaiting review' => $count('lawyer_applications', ['status' => 'submitted']),
            'Profiles awaiting review' => $count('lawyer_profiles', ['status' => 'pending_review']),
            'Suspended accounts' => DB::table('users')->where('account_status', 'suspended')->count(),
            'Practices' => $count('practices'),
            'Practices with current plan' => DB::table('practice_entitlements')->where('starts_at', '<=', now())->where('expires_at', '>', now())->count(),
            'Open support tickets' => DB::table('support_tickets')->whereIn('status', ['open', 'in_progress'])->count(),
            'Deletion requests to process' => $count('deletion_requests', ['status' => 'verified']),
            'Published templates' => $count('template_revisions', ['status' => 'published']),
        ];

        return view('dashboard', ['stats' => $stats]);
    }

    public function applications(Request $request)
    {
        $data = $request->validate(['status' => 'nullable|in:submitted,more_information,approved,rejected', 'q' => 'nullable|string|max:150']);
        $applications = DB::table('lawyer_applications')->join('users', 'users.id', '=', 'lawyer_applications.user_id')
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('lawyer_applications.status', $status))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($part) => $part->where('users.name', 'like', '%'.$term.'%')->orWhere('users.public_id', $term)->orWhere('lawyer_applications.city', 'like', '%'.$term.'%')))
            ->select('lawyer_applications.*', 'users.name', 'users.public_id')->orderByDesc('lawyer_applications.updated_at')->paginate(20)->withQueryString();

        return view('applications', compact('applications'));
    }

    public function show(int $id)
    {
        $application = DB::table('lawyer_applications')->join('users', 'users.id', '=', 'lawyer_applications.user_id')
            ->select('lawyer_applications.*', 'users.name', 'users.public_id')->where('lawyer_applications.id', $id)->first();
        abort_unless($application, 404);
        $files = DB::table('credential_files')->where('lawyer_application_id', $id)->get();
        $reviews = DB::table('application_reviews')->where('lawyer_application_id', $id)->orderByDesc('id')->get();
        $versions = DB::table('application_versions')->where('lawyer_application_id', $id)->orderByDesc('revision')->get();

        return view('application', compact('application', 'files', 'reviews', 'versions'));
    }

    public function decide(Request $request, int $id)
    {
        app(LawyerApplicationController::class)->decide($request, $id);

        return redirect('/applications/'.$id)->with('status', 'Review decision recorded.');
    }
}
