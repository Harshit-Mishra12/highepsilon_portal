<?php

namespace OmEpsilon\Platform\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OmEpsilon\Platform\Support\Scanner;

class ScanStoredFile implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 80;

    public function __construct(public int $fileId) {}

    public function handle(): void
    {
        $file = DB::table('stored_files')->find($this->fileId);
        if (! $file || in_array($file->scan_status, ['clean', 'rejected'], true)) {
            return;
        }
        $status = Scanner::scan(Storage::disk('local')->path($file->path));
        DB::table('stored_files')->where('id', $file->id)->update(['scan_status' => $status, 'updated_at' => now()]);
    }
}
