<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Notices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LawyerApplicationController extends Controller
{
    public function submit(Request $request)
    {
        abort_unless($request->user()->account_type === 'lawyer', 403);
        $data = $request->validate(['bar_council' => 'required|string|max:255', 'enrolment_number' => 'required|string|max:255',
            'practice_name' => 'required|string|max:255', 'city' => 'required|string|max:255']);
        $id = DB::transaction(function () use ($request, $data) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            $existing = DB::table('lawyer_applications')->where('user_id', $request->user()->id)->first();
            abort_if($existing && ! in_array($existing->status, ['more_information', 'draft']), 409, 'This application cannot be resubmitted in its current state.');
            $values = [...$data, 'status' => 'submitted', 'review_reason' => null, 'updated_at' => now()];
            if ($existing) {
                DB::table('lawyer_applications')->where('id', $existing->id)->update([...$values, 'revision' => $existing->revision + 1]);
                $id = $existing->id;
            } else {
                $id = DB::table('lawyer_applications')->insertGetId([...$values, 'user_id' => $request->user()->id,
                    'reference' => (string) Str::uuid(), 'created_at' => now()]);
            }
            $revision = $existing ? $existing->revision + 1 : 1;
            DB::table('application_versions')->insert(['lawyer_application_id' => $id, 'revision' => $revision,
                'details' => json_encode($data, JSON_THROW_ON_ERROR), 'created_at' => now()]);
            Audit::record($request->user()->id, 'lawyer.application_submitted', 'lawyer_application', $id);

            return $id;
        });

        return response()->json(DB::table('lawyer_applications')->find($id), 201);
    }

    private function reviewer(Request $request): void
    {
        abort_unless($request->user()->account_type === 'admin', 403);
    }

    public function index(Request $request)
    {
        $this->reviewer($request);

        return DB::table('lawyer_applications')->join('users', 'users.id', '=', 'lawyer_applications.user_id')
            ->select('lawyer_applications.*', 'users.name', 'users.email', 'users.public_id')->orderByDesc('lawyer_applications.updated_at')->paginate(20);
    }

    public function decide(Request $request, int $id)
    {
        $this->reviewer($request);
        $data = $request->validate(['decision' => 'required|in:approved,rejected,more_information',
            'reason' => 'required|string|min:5|max:2000', 'revision' => 'required|integer|min:1']);
        DB::transaction(function () use ($request, $data, $id) {
            $application = DB::table('lawyer_applications')->where('id', $id)->lockForUpdate()->first();
            abort_unless($application, 404);
            // HTML form fields arrive as strings; validation checks integer syntax but does not cast them.
            abort_unless($application->status === 'submitted' && $application->revision === (int) $data['revision'], 409, 'Application changed or was already reviewed.');
            if ($data['decision'] === 'approved') {
                // The newest upload round counts: a resubmission that only corrects details keeps the earlier documents.
                $latest = DB::table('credential_files')->where('lawyer_application_id', $id)->max('revision');
                $files = DB::table('credential_files')->where('lawyer_application_id', $id)->where('revision', $latest)->get();
                abort_unless($files->isNotEmpty() && $files->every(fn ($file) => $file->scan_status === 'clean'), 409,
                    'The latest supporting credentials must pass safety scanning before approval.');
            }
            DB::table('application_reviews')->insert(['lawyer_application_id' => $id, 'reviewer_id' => $request->user()->id,
                'revision' => $application->revision, 'decision' => $data['decision'], 'reason' => $data['reason'], 'created_at' => now()]);
            DB::table('lawyer_applications')->where('id', $id)->update(['status' => $data['decision'], 'review_reason' => $data['reason'], 'updated_at' => now()]);
            Audit::record($request->user()->id, 'lawyer.'.$data['decision'], 'lawyer_application', $id);
            // The reason stays inside the portal: emails and pushes carry no review details.
            Notices::send($application->user_id, "application.$id.{$application->revision}", match ($data['decision']) {
                'approved' => 'Your lawyer application was approved.',
                'rejected' => 'Your lawyer application was not approved. Sign in to read the reason.',
                default => 'Your lawyer application needs more information. Sign in to see what is missing.',
            }, '/dashboard');
        });

        return response()->json(['message' => 'Review decision recorded.']);
    }
}
