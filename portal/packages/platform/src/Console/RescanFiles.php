<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Jobs\ScanCredential;
use HighEpsilon\Platform\Jobs\ScanStoredFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** SEC-01: files that never got a verdict (worker down, scanner missing) stay unreadable; this queues them again. */
class RescanFiles extends Command
{
    protected $signature = 'platform:rescan-files {--minutes=10 : Only files waiting at least this long}';

    protected $description = 'Queue scans again for files that are still waiting for a verdict';

    public function handle(): int
    {
        $before = now()->subMinutes(max(1, (int) $this->option('minutes')));
        $n = 0;
        foreach (['stored_files' => ScanStoredFile::class, 'credential_files' => ScanCredential::class] as $table => $job) {
            $ids = DB::table($table)->whereIn('scan_status', ['pending_scan', 'scanner_unavailable'])->where('updated_at', '<=', $before)->orderBy('id')->limit(200)->pluck('id');
            foreach ($ids as $id) {
                DB::table($table)->where('id', $id)->update(['updated_at' => now()]); // pushes the next attempt back, so a down scanner is not hit every run
                dispatch(new $job($id));
                $n++;
            }
        }
        $this->info("$n file(s) queued for scanning.");

        return self::SUCCESS;
    }
}
