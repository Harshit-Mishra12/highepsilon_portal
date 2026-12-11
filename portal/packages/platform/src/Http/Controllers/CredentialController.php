<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Jobs\ScanCredential;
use HighEpsilon\Platform\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CredentialController extends Controller
{
    public function upload(Request $request)
    {
        abort_unless($request->user()->account_type === 'lawyer', 403);
        $request->validate(['credential' => 'required|file|mimes:pdf,jpg,jpeg,png|max:'.config('credentials.max_kilobytes')]);
        $path = null;
        try {
            $id = DB::transaction(function () use ($request, &$path) {
                $application = DB::table('lawyer_applications')->where('user_id', $request->user()->id)->lockForUpdate()->first();
                abort_unless($application, 409, 'Submit professional details first.');
                abort_unless(in_array($application->status, ['submitted', 'more_information']), 409, 'Uploads are closed for this review state.');
                $path = $request->file('credential')->store('credentials', 'local');
                abort_unless($path, 503, 'Private storage is unavailable.');
                $id = DB::table('credential_files')->insertGetId(['lawyer_application_id' => $application->id, 'revision' => $application->revision,
                    'path' => $path, 'original_name' => $request->file('credential')->getClientOriginalName(),
                    'scan_status' => 'pending_scan', 'created_at' => now(), 'updated_at' => now()]);
                Audit::record($request->user()->id, 'credential.uploaded', 'credential_file', $id);
                ScanCredential::dispatch($id)->afterCommit();

                return $id;
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        return response()->json(['id' => $id, 'message' => 'Credential stored privately and queued for safety scanning.'], 201);
    }

    public function index(Request $request, int $id)
    {
        $application = DB::table('lawyer_applications')->find($id);
        abort_unless($application && ($request->user()->id === $application->user_id || $request->user()->account_type === 'admin'), 404);

        return response()->json(['data' => DB::table('credential_files')->where('lawyer_application_id', $id)
            ->select('id', 'revision', 'original_name', 'scan_status', 'created_at')->get()]);
    }

    public function download(Request $request, int $id)
    {
        $file = DB::table('credential_files')->find($id);
        abort_unless($file, 404);
        $application = DB::table('lawyer_applications')->find($file->lawyer_application_id);
        abort_unless($request->user()->id === $application->user_id || $request->user()->account_type === 'admin', 404);
        abort_unless($file->scan_status === 'clean', 409, 'This file has not passed safety scanning.');
        abort_unless(Storage::disk('local')->exists($file->path), 404);
        Audit::record($request->user()->id, 'credential.download_authorized', 'credential_file', $id);

        return Storage::disk('local')->download($file->path, 'credential-'.$id.'.'.pathinfo($file->path, PATHINFO_EXTENSION),
            ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
