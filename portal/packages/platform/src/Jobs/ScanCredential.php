<?php

namespace HighEpsilon\Platform\Jobs;

use HighEpsilon\Platform\Support\Scanner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ScanCredential implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 80;

    /** Seconds between retries: a failing scanner is retried twice, slowly, not hammered. */
    public function backoff(): array
    {
        return [10, 60];
    }

    /** After the last retry the file stays unreadable (fail closed) and is marked so Admin and the rescan command can see it. */
    public function failed(?\Throwable $e = null): void
    {
        DB::table('credential_files')->where('id', $this->credentialId)->whereNotIn('scan_status', ['clean', 'rejected'])->update(['scan_status' => 'scanner_unavailable', 'updated_at' => now()]);
    }

    public function __construct(public int $credentialId) {}

    public function handle(): void
    {
        $file = DB::table('credential_files')->find($this->credentialId);
        if (! $file || $file->scan_status === 'clean' || $file->scan_status === 'rejected') {
            return;
        }
        $status = Scanner::scan(Storage::disk('local')->path($file->path));
        DB::table('credential_files')->where('id', $file->id)->update(['scan_status' => $status, 'updated_at' => now()]);
    }
}
