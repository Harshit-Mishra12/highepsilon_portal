<?php

namespace HighEpsilon\Platform\Support;

use HighEpsilon\Platform\Documents\PdfRenderer;
use HighEpsilon\Platform\Push\FcmSender;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * SA-05 integration and backup status. Every check reports ok, warn or fail with a plain reason and never exposes secrets,
 * file contents or job payloads. Missing configuration shows as unconfigured, never as healthy.
 */
final class Health
{
    public const BACKUP_MAX_HOURS = 26;

    public static function beat(string $name, string $status = 'ok', ?string $detail = null): void
    {
        DB::table('operations_heartbeats')->updateOrInsert(['name' => $name], ['status' => $status, 'detail' => $detail ? mb_substr($detail, 0, 250) : null, 'recorded_at' => now()]);
    }

    private static function item(string $name, string $status, string $detail): array
    {
        return ['name' => $name, 'status' => $status, 'detail' => $detail];
    }

    /** @return list<array{name:string,status:string,detail:string}> */
    public static function checks(bool $probePdf = true): array
    {
        $checks = [];
        try {
            DB::select('select 1');
            $checks[] = self::item('Database', 'ok', 'Connected.');
        } catch (\Throwable) {
            $checks[] = self::item('Database', 'fail', 'The database did not answer.');
        }

        $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        $queue = config('queue.default');
        $pending = $queue === 'database' ? DB::table('jobs')->count() : null;
        $oldest = $queue === 'database' ? DB::table('jobs')->min('created_at') : null;
        $stale = $oldest && (int) abs(now()->diffInMinutes(Carbon::createFromTimestamp((int) $oldest))) > 15;
        $checks[] = self::item('Queue worker', $failed > 0 || $stale ? 'warn' : 'ok',
            "Driver: $queue. ".($pending !== null ? "$pending waiting. " : '').($stale ? 'The oldest job has waited over 15 minutes; check that the worker is running. ' : '').
            ($failed > 0 ? "$failed job(s) failed in the last 24 hours." : 'No failed jobs in the last 24 hours.').($queue === 'sync' ? ' Jobs run immediately; a queued worker is required in production.' : ''));

        $beat = DB::table('operations_heartbeats')->where('name', 'scheduler')->first();
        $checks[] = $beat && abs(now()->diffInMinutes($beat->recorded_at)) <= 5
            ? self::item('Scheduler', 'ok', 'Last run '.(int) abs(now()->diffInMinutes($beat->recorded_at)).' minute(s) ago.')
            : self::item('Scheduler', 'warn', $beat ? 'Last ran '.Carbon::parse($beat->recorded_at)->diffForHumans().'. Reminders are not being sent; check that schedule:work is running.' : 'No run has been recorded. Start schedule:work or add the cron entry.');

        $mailer = config('mail.default');
        $checks[] = in_array($mailer, ['log', 'array'], true)
            ? self::item('Email', 'warn', "Mailer is '$mailer': messages are written to a log and not delivered.")
            : self::item('Email', config('mail.mailers.'.$mailer.'.host') || $mailer !== 'smtp' ? 'ok' : 'warn', "Mailer '$mailer' is configured (delivery is not probed from here).");

        $binary = config('credentials.scanner_binary');
        $checks[] = match (true) {
            ! config('credentials.scanning', true) => self::item('Malware scanner', 'warn', 'Scanning is turned off (UPLOAD_SCANNING=false). Uploads are accepted without being checked.'),
            $binary && is_file($binary) => self::item('Malware scanner', 'ok', 'Scanner program found. Uploads are scanned before anyone can open them.'),
            default => self::item('Malware scanner', 'fail', 'No scanner is configured. Uploads stay unreadable (fail closed) until one is.'),
        };

        $waiting = DB::table('stored_files')->whereIn('scan_status', ['pending_scan', 'scanner_unavailable'])->where('updated_at', '<', now()->subMinutes(30))->count()
            + DB::table('credential_files')->whereIn('scan_status', ['pending_scan', 'scanner_unavailable'])->where('updated_at', '<', now()->subMinutes(30))->count();
        $checks[] = $waiting > 0
            ? self::item('File scan backlog', 'warn', "$waiting file(s) have waited over 30 minutes for a safety scan and stay unreadable meanwhile. Check the worker and scanner; platform:rescan-files queues them again.")
            : self::item('File scan backlog', 'ok', 'No file is waiting for a safety scan.');

        $push = config('workspace.push_driver', 'none');
        $devices = DB::table('device_tokens')->whereNull('revoked_at')->count();
        $checks[] = $push === 'fcm' && ! FcmSender::fromConfig()
            ? self::item('Push notifications', 'fail', 'Firebase is selected but FIREBASE_CREDENTIALS is missing or unreadable, so nothing is sent.')
            : ($push === 'none'
            ? self::item('Push notifications', 'warn', "No push provider is configured; $devices phone(s) are registered but nothing is sent. Notices still appear in the app.")
            : self::item('Push notifications', $push === 'fake' ? 'warn' : 'ok', $push === 'fake' ? 'Test sender is active (messages are recorded, not delivered).' : "Provider '$push' is configured; $devices device(s) registered."));

        $payments = config('workspace.payments_driver', 'none');
        $checks[] = $payments === 'none'
            ? self::item('Payments', 'warn', 'No payment provider is configured. Plan purchases and bookings cannot be paid.')
            : self::item('Payments', $payments === 'simulated' ? 'warn' : 'ok', $payments === 'simulated' ? 'Simulator is active. No real money moves.' : "Provider '$payments' is configured.");

        $path = storage_path('app');
        $free = @disk_free_space($path);
        $checks[] = is_writable($path) && $free !== false && $free > 1024 ** 3
            ? self::item('File storage', 'ok', 'Writable; '.round($free / 1024 ** 3, 1).' GB free.')
            : self::item('File storage', is_writable($path) ? 'warn' : 'fail', is_writable($path) ? 'Less than 1 GB free.' : 'The private storage folder is not writable.');

        if ($probePdf) {
            try {
                $pdf = PdfRenderer::render(['title' => 'Health check', 'html' => '<p>Health check · स्वास्थ्य जाँच</p>', 'footer' => 'health', 'watermark' => null]);
                $checks[] = self::item('PDF renderer', $pdf['pages'] >= 1 ? 'ok' : 'fail', 'Rendered a Hindi and English test page.');
            } catch (\Throwable) {
                $checks[] = self::item('PDF renderer', 'fail', 'The test page could not be rendered. Drafts cannot be previewed or finalised.');
            }
        }

        $broadcast = config('broadcasting.default');
        if ($broadcast === 'reverb') {
            $host = config('broadcasting.connections.reverb.options.host') ?: '127.0.0.1';
            $port = (int) (config('broadcasting.connections.reverb.options.port') ?: 8080);
            $socket = @fsockopen($host, $port, $code, $message, 1);
            $socket && fclose($socket);
            $checks[] = $socket ? self::item('Live chat', 'ok', 'Reverb is reachable.') : self::item('Live chat', 'warn', 'Reverb is selected but not reachable. Chat falls back to checking for new messages.');
        } else {
            $checks[] = self::item('Live chat', 'warn', "Broadcast driver is '$broadcast'. Chat checks for new messages every few seconds instead of live updates.");
        }

        $backup = DB::table('operations_heartbeats')->where('name', 'backup')->first();
        $age = $backup ? (int) abs(now()->diffInHours($backup->recorded_at)) : null;
        $checks[] = match (true) {
            ! $backup => self::item('Backup', 'warn', 'No backup has been recorded. Run platform:record-backup after each successful backup.'),
            $backup->status !== 'ok' => self::item('Backup', 'fail', 'The last backup was recorded as failed'.($backup->detail ? ': '.$backup->detail : '.')),
            $age > self::BACKUP_MAX_HOURS => self::item('Backup', 'warn', "The last good backup was recorded $age hours ago."),
            default => self::item('Backup', 'ok', "Last good backup recorded $age hour(s) ago".($backup->detail ? ' ('.$backup->detail.')' : '').'.'),
        };

        $restore = DB::table('operations_heartbeats')->where('name', 'restore_check')->first();
        $restoreAge = $restore ? (int) abs(now()->diffInDays($restore->recorded_at)) : null;
        $checks[] = match (true) {
            ! $restore => self::item('Restore test', 'warn', 'No restore test has been recorded. A backup is only proven once it has been restored: run platform:restore-check.'),
            $restore->status !== 'ok' => self::item('Restore test', 'fail', 'The last restore test failed'.($restore->detail ? ': '.$restore->detail : '.')),
            $restoreAge > 35 => self::item('Restore test', 'warn', "The last restore test was $restoreAge days ago."),
            default => self::item('Restore test', 'ok', 'Last restore test passed ('.$restore->detail.').'),
        };

        $triggers = DB::getDriverName() === 'mysql' ? count(DB::select("SHOW TRIGGERS WHERE `Table` = 'audit_events'")) : 0;
        $checks[] = $triggers >= 2
            ? self::item('Audit log protection', 'ok', 'The database refuses changes to recorded events.')
            : self::item('Audit log protection', 'warn', 'Append-only protection is not installed in the database. Ask the database administrator to create the triggers or remove update/delete rights for the application user.');

        return $checks;
    }

    public static function worst(array $checks): string
    {
        $statuses = array_column($checks, 'status');

        return in_array('fail', $statuses, true) ? 'fail' : (in_array('warn', $statuses, true) ? 'warn' : 'ok');
    }
}
