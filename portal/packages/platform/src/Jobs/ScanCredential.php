<?php

namespace OmEpsilon\Platform\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OmEpsilon\Platform\Support\Scanner;

class ScanCredential implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 80;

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
