<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Health;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * SEC-02: one archive holding a full MySQL dump (tables, triggers, routines) and every private file, plus a manifest with
 * row counts and file checksums. The archive contains client data: store it off the web root and encrypt it at rest.
 * Success or failure is recorded so System health shows backup age. Restore it with platform:restore-check before relying on it.
 */
class Backup extends Command
{
    protected $signature = 'platform:backup {--to= : Folder for the archive (default: PLATFORM_BACKUP_ROOT or storage/backups beside the private files)}';

    protected $description = 'Write a database + private-files backup archive and record the result (SEC-02)';

    /** Tables whose contents change constantly and are not compared by the restore check. */
    public const VOLATILE = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'operations_heartbeats'];

    public static function mysqlArguments(string $binary, string $database, array $extra = []): array
    {
        $c = config('database.connections.'.config('database.default'));

        return [$binary, '--host='.$c['host'], '--port='.$c['port'], '--user='.$c['username'], ...$extra, $database];
    }

    public static function exec(array $command, ?string $input = null, int $timeout = 600): Process
    {
        $c = config('database.connections.'.config('database.default'));
        $p = new Process($command, null, ['MYSQL_PWD' => (string) $c['password']]); // never on the command line
        $p->setTimeout($timeout);
        if ($input !== null) {
            $p->setInput(fopen($input, 'r'));
        }
        $p->run();

        return $p;
    }

    public function handle(): int
    {
        $started = microtime(true);
        $dir = $this->option('to') ?: (env('PLATFORM_BACKUP_ROOT') ?: dirname(base_path()).'/storage/backups');
        @mkdir($dir, 0775, true);
        $archive = rtrim($dir, '/\\').'/highepsilon-'.now()->format('Ymd-His').'.zip';
        $sql = tempnam(sys_get_temp_dir(), 'omdb');
        try {
            if (config('database.default') !== 'mysql') {
                throw new \RuntimeException('Backups need the MySQL connection.');
            }
            $database = DB::getDatabaseName();
            $dump = self::exec(self::mysqlArguments(config('workspace.mysqldump_binary'), $database, ['--single-transaction', '--routines', '--triggers', '--no-tablespaces', '--result-file='.$sql]));
            if (! $dump->isSuccessful() || ! filesize($sql)) {
                throw new \RuntimeException('The database dump failed: '.mb_substr(trim($dump->getErrorOutput()), 0, 160));
            }
            $manifest = ['created_at' => now()->toIso8601String(), 'database' => $database, 'tables' => [], 'files' => [], 'audit_triggers' => count(DB::select("SHOW TRIGGERS WHERE `Table` = 'audit_events'"))];
            foreach (Schema::getTables() as $t) {
                $manifest['tables'][$t['name']] = DB::table($t['name'])->count();
            }
            $zip = new \ZipArchive;
            if ($zip->open($archive, \ZipArchive::CREATE | \ZipArchive::EXCL) !== true) {
                throw new \RuntimeException('The archive could not be created.');
            }
            $zip->addFile($sql, 'db.sql');
            $disk = Storage::disk('local');
            foreach ($disk->allFiles() as $path) {
                $manifest['files'][$path] = ['sha256' => hash_file('sha256', $disk->path($path)), 'size' => $disk->size($path)];
                $zip->addFile($disk->path($path), 'files/'.$path);
            }
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
            $zip->close();
        } catch (\Throwable $e) {
            @unlink($archive);
            Health::beat('backup', 'failed', mb_substr($e->getMessage(), 0, 120));
            Audit::record(null, 'ops.backup_failed', 'operations', 'backup');
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            @unlink($sql);
        }
        Health::beat('backup', 'ok', basename($archive));
        Audit::record(null, 'ops.backup_recorded', 'operations', 'backup');
        $this->info(sprintf('Backup written: %s (%s MB, %d tables, %d files, %.1f s).', $archive, round(filesize($archive) / 1048576, 2), count($manifest['tables']), count($manifest['files']), microtime(true) - $started));

        return self::SUCCESS;
    }
}
