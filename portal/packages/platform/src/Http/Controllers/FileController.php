<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Jobs\ScanStoredFile;
use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\FileAccess;
use HighEpsilon\Platform\Support\Notices;
use HighEpsilon\Platform\Support\PracticeAccess as Access;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FileController extends Controller
{
    private function rules(): array
    {
        return ['file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:'.config('workspace.file_max_kb'), 'tags' => 'nullable|string|max:255', 'upload_key' => 'nullable|uuid',
            'capture_source' => 'nullable|in:scan,gps_photo', 'captured_at' => 'nullable|date', 'latitude' => 'nullable|required_if:capture_source,gps_photo|numeric|between:-90,90',
            'longitude' => 'nullable|required_if:capture_source,gps_photo|numeric|between:-180,180', 'accuracy_m' => 'nullable|required_if:capture_source,gps_photo|numeric|min:0|max:100000',
            'location_name' => 'nullable|string|max:200', 'pincode' => 'nullable|string|max:20'];
    }

    /** Device-reported scan/GPS-photo details. Only lawyers on a mobile capture get a label; the server records its own receipt time and never claims verified presence. */
    private function capture(Request $request, array $data): array
    {
        if (empty($data['capture_source'])) {
            return ['upload', null];
        }
        abort_unless($request->user()->account_type === 'lawyer', 403, 'Scanner and GPS capture are available to Lawyer accounts.');
        $meta = ['device_captured_at' => isset($data['captured_at']) ? Carbon::parse($data['captured_at'])->utc()->toIso8601String() : null, 'server_received_at' => now()->utc()->toIso8601String(), 'device_reported' => true];
        if ($data['capture_source'] === 'gps_photo') {
            $meta += ['latitude' => round((float) $data['latitude'], 6), 'longitude' => round((float) $data['longitude'], 6), 'accuracy_m' => round((float) $data['accuracy_m'], 1)];
            if (filled($data['location_name'] ?? null)) {
                $meta['location_name'] = trim((string) $data['location_name']);
            }
            if (filled($data['pincode'] ?? null)) {
                $meta['pincode'] = trim((string) $data['pincode']);
            }
        }

        return [$data['capture_source'], json_encode($meta)];
    }

    /** Stores privately, records metadata and queues the safety scan. A repeated upload_key returns the original file. */
    public static function store(User $owner, UploadedFile $upload, string $scope, ?int $practice = null, ?int $case = null, ?string $tags = null, ?string $key = null, string $source = 'upload', ?string $captureMeta = null): int
    {
        if ($key && ($existing = DB::table('stored_files')->where(['owner_id' => $owner->id, 'upload_key' => $key])->value('id'))) {
            return $existing;
        }
        $path = $upload->store('files', 'local');
        abort_unless($path, 503, 'Private storage is unavailable.');
        try {
            $id = DB::table('stored_files')->insertGetId(['owner_id' => $owner->id, 'practice_id' => $practice, 'legal_case_id' => $case, 'scope' => $scope, 'source' => $source,
                'path' => $path, 'original_name' => mb_substr($upload->getClientOriginalName(), 0, 255), 'mime' => (string) $upload->getMimeType(), 'size' => $upload->getSize(),
                'sha256' => hash_file('sha256', $upload->getRealPath()), 'tags' => json_encode(array_values(array_filter(array_map('trim', explode(',', (string) $tags))))),
                'upload_key' => $key, 'capture_meta' => $captureMeta, 'created_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
        Audit::record($owner->id, 'file.uploaded', 'stored_file', $id);
        ScanStoredFile::dispatch($id)->afterCommit();

        return $id;
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $mine = DB::table('stored_files')->where(['owner_id' => $user->id, 'scope' => 'personal'])->whereNull('deleted_at')->orderByDesc('id')->paginate(10, ['*'], 'mine')->withQueryString();
        $shared = DB::table('file_shares')->join('stored_files', 'stored_files.id', '=', 'file_shares.stored_file_id')
            ->where(['file_shares.direction' => 'to_client', 'file_shares.recipient_user_id' => $user->id])->whereNull('file_shares.revoked_at')->whereNull('stored_files.deleted_at')
            ->select('stored_files.*', 'file_shares.created_at as shared_at')->orderByDesc('file_shares.id')->paginate(10, ['*'], 'shared')->withQueryString();
        $submissions = DB::table('file_shares')->join('practice_clients', 'practice_clients.id', '=', 'file_shares.practice_client_id')
            ->join('practices', 'practices.id', '=', 'practice_clients.practice_id')->join('stored_files', 'stored_files.id', '=', 'file_shares.stored_file_id')
            ->where(['file_shares.direction' => 'from_client', 'file_shares.granted_by' => $user->id])
            ->select('file_shares.id', 'file_shares.revoked_at', 'file_shares.created_at', 'stored_files.original_name', 'practices.name as practice')->orderByDesc('file_shares.id')->get();
        $relationships = DB::table('practice_clients')->join('practices', 'practices.id', '=', 'practice_clients.practice_id')
            ->where('practice_clients.portal_user_id', $user->id)->whereNotNull('practice_clients.linked_at')->get(['practice_clients.id', 'practices.name']);

        return view('platform::files', compact('mine', 'shared', 'submissions', 'relationships'));
    }

    public function upload(Request $request)
    {
        $data = $request->validate($this->rules());
        [$source, $meta] = $this->capture($request, $data);
        self::store($request->user(), $request->file('file'), 'personal', null, null, $data['tags'] ?? null, $data['upload_key'] ?? null, $source, $meta);

        return back()->with('status', 'File stored privately and queued for safety scanning. It stays private until you explicitly submit it.');
    }

    public function practiceFiles(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice);
        Access::require($member, 'case_records');
        $cases = Access::cases($request->user(), $member)->pluck('id');
        $files = DB::table('stored_files')->where('practice_id', $practice)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('legal_case_id')->orWhereIn('legal_case_id', $cases))->orderByDesc('id')->paginate(30);
        $clients = $member->role === 'firm_administrator' ? DB::table('practice_clients')->where('practice_id', $practice)->pluck('id')
            : Access::cases($request->user(), $member)->pluck('practice_client_id')->unique();
        $submissions = DB::table('file_shares')->join('stored_files', 'stored_files.id', '=', 'file_shares.stored_file_id')
            ->join('practice_clients', 'practice_clients.id', '=', 'file_shares.practice_client_id')
            ->where('file_shares.direction', 'from_client')->whereIn('file_shares.practice_client_id', $clients)->whereNull('file_shares.revoked_at')->whereNull('stored_files.deleted_at')
            ->select('stored_files.*', 'practice_clients.name as client_name', 'file_shares.created_at as submitted_at')->orderByDesc('file_shares.id')->get();

        return view('platform::practice-files', compact('practice', 'member', 'files', 'submissions'));
    }

    public function uploadPractice(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice, true);
        Access::require($member, 'case_records');
        $data = $request->validate($this->rules());
        self::store($request->user(), $request->file('file'), 'practice', $practice, null, $data['tags'] ?? null, $data['upload_key'] ?? null);

        return back()->with('status', 'Practice file stored privately and queued for scanning.');
    }

    public function uploadCase(Request $request, int $practice, int $case)
    {
        Access::matter($request->user(), $practice, $case, 'case_records', true);
        $data = $request->validate($this->rules());
        self::store($request->user(), $request->file('file'), 'case', $practice, $case, $data['tags'] ?? null, $data['upload_key'] ?? null);

        return back()->with('status', 'Case file stored privately and queued for scanning.');
    }

    public function show(Request $request, int $id)
    {
        $file = DB::table('stored_files')->find($id);
        abort_unless($file && FileAccess::canRead($request->user(), $file), 404);
        abort_unless($file->scan_status === 'clean', 409, 'This file has not passed safety scanning.');
        abort_unless(Storage::disk('local')->exists($file->path), 404);
        $inline = $request->boolean('inline') && in_array($file->mime, ['application/pdf', 'image/png', 'image/jpeg'], true);
        Audit::record($request->user()->id, $inline ? 'file.previewed' : 'file.downloaded', 'stored_file', $id);
        $headers = ['Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer', 'Content-Security-Policy' => 'sandbox'];
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $file->original_name) ?: 'file-'.$id;

        return $inline ? Storage::disk('local')->response($file->path, $name, $headers) : Storage::disk('local')->download($file->path, $name, $headers);
    }

    public function delete(Request $request, int $id)
    {
        DB::transaction(function () use ($request, $id) {
            $file = DB::table('stored_files')->where('id', $id)->lockForUpdate()->first();
            abort_unless($file && ! $file->deleted_at, 404);
            if ($file->scope === 'personal') {
                abort_unless($file->owner_id === $request->user()->id, 404);
            } else {
                $member = Access::membership($request->user(), $file->practice_id, true);
                abort_unless(FileAccess::practiceCanRead($request->user(), $file), 404);
                abort_unless($member->role === 'firm_administrator' || $file->owner_id === $request->user()->id, 403, 'Only the uploader or practice administrator may delete this file.');
            }
            DB::table('stored_files')->where('id', $id)->update(['deleted_at' => now(), 'deleted_by' => $request->user()->id, 'updated_at' => now()]);
            DB::table('file_shares')->where('stored_file_id', $id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoked_by' => $request->user()->id, 'updated_at' => now()]);
            Audit::record($request->user()->id, 'file.deleted', 'stored_file', $id);
        });

        return back()->with('status', 'File removed from the platform and future retrieval blocked. Copies already downloaded elsewhere cannot be recalled.');
    }

    public function shareWithClient(Request $request, int $practice, int $case, int $id)
    {
        [, $record] = Access::matter($request->user(), $practice, $case, 'share', true);
        $request->validate(['confirm_recipient' => 'accepted']);
        $client = DB::table('practice_clients')->find($record->practice_client_id);
        abort_unless($client->portal_user_id && $client->linked_at, 409, 'The Client must confirm the account link first.');
        $file = DB::table('stored_files')->where(['id' => $id, 'practice_id' => $practice, 'legal_case_id' => $case])->whereNull('deleted_at')->first();
        abort_unless($file, 404);
        abort_unless($file->scan_status === 'clean', 409, 'Only files that passed safety scanning can be shared.');
        abort_if(DB::table('file_shares')->where(['stored_file_id' => $id, 'recipient_user_id' => $client->portal_user_id])->whereNull('revoked_at')->exists(), 409, 'Already shared with this Client.');
        $share = DB::table('file_shares')->insertGetId(['stored_file_id' => $id, 'granted_by' => $request->user()->id, 'direction' => 'to_client',
            'recipient_user_id' => $client->portal_user_id, 'legal_case_id' => $case, 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'file.shared', 'file_share', $share);
        Notices::send($client->portal_user_id, 'file.shared.'.$share, 'A practice shared a document with you.', '/files');

        return back()->with('status', 'Only this file was shared with the confirmed Client. Revocation stops future portal retrieval only.');
    }

    public function revokePracticeShare(Request $request, int $practice, int $share)
    {
        $record = DB::table('file_shares')->where(['id' => $share, 'direction' => 'to_client'])->whereNull('revoked_at')->first();
        abort_unless($record && $record->legal_case_id, 404);
        Access::matter($request->user(), $practice, $record->legal_case_id, 'share', true);
        DB::table('file_shares')->where('id', $share)->update(['revoked_at' => now(), 'revoked_by' => $request->user()->id, 'updated_at' => now()]);
        Audit::record($request->user()->id, 'file.share_revoked', 'file_share', $share);

        return back()->with('status', 'Future Client retrieval revoked.');
    }

    public function submit(Request $request, int $id)
    {
        $data = $request->validate(['practice_client_id' => 'required|integer', 'confirm_recipient' => 'accepted']);
        $file = DB::table('stored_files')->where(['id' => $id, 'owner_id' => $request->user()->id, 'scope' => 'personal'])->whereNull('deleted_at')->first();
        abort_unless($file, 404);
        abort_unless($file->scan_status === 'clean', 409, 'Only files that passed safety scanning can be submitted.');
        $relationship = DB::table('practice_clients')->where(['id' => $data['practice_client_id'], 'portal_user_id' => $request->user()->id])->whereNotNull('linked_at')->first();
        abort_unless($relationship, 404);
        abort_if(DB::table('file_shares')->where(['stored_file_id' => $id, 'practice_client_id' => $relationship->id])->whereNull('revoked_at')->exists(), 409, 'Already submitted to this practice.');
        $share = DB::table('file_shares')->insertGetId(['stored_file_id' => $id, 'granted_by' => $request->user()->id, 'direction' => 'from_client',
            'practice_client_id' => $relationship->id, 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'file.submitted', 'file_share', $share);

        return back()->with('status', 'Submitted to the selected practice only. You can withdraw future access.');
    }

    public function withdraw(Request $request, int $share)
    {
        abort_unless(DB::table('file_shares')->where(['id' => $share, 'direction' => 'from_client', 'granted_by' => $request->user()->id])->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoked_by' => $request->user()->id, 'updated_at' => now()]), 404);
        Audit::record($request->user()->id, 'file.submission_withdrawn', 'file_share', $share);

        return back()->with('status', 'Future practice retrieval withdrawn. Copies the practice already downloaded cannot be recalled.');
    }
}
