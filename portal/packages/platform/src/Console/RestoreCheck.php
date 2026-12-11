<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Support\Health;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SEC-02: proves a backup archive can be restored. It loads the dump into a SCRATCH database (never the live one), compares
 * row counts with the manifest, re-checks every file checksum, prints how long the restore took and records the outcome.
 * The scratch database must be named with --scratch, differ from the live database, contain "test", "scratch" or "restore"
 * in its name, and be confirmed with --confirm-scratch=<same name>: all its tables are dropped first.
 */
class RestoreCheck extends Command
{
    protected $signature = 'platform:restore-check {archive : Backup archive written by platform:backup} {--scratch= : Name of a disposable database} {--confirm-scratch= : Repeat the scratch database name to confirm it may be wiped} {--keep : Leave the restored tables in place}';

    protected $description = 'Restore a backup archive into a scratch database and verify it (SEC-02)';

    public function handle(): int
    {
        $started = microtime(true);
        $archive = $this->argument('archive');
        $scratch = (string) $this->option('scratch');
        $live = DB::getDatabaseName();
        if (! is_file($archive) || $scratch === '' || $scratch === $live || $scratch !== $this->option('confirm-scratch') || ! preg_match('/test|scratch|restore/i', $scratch)) {
            $this->error('Refused: give an existing archive, a --scratch database (not the live one, name containing test, scratch or restore) and the same name in --confirm-scratch.');

            return self::FAILURE;
        }
        $problems = [];
        $zip = new \ZipArchive;
        if ($zip->open($archive) !== true || ! ($manifest = json_decode((string) $zip->getFromName('manifest.json'), true))) {
            $this->error('The archive or its manifest cannot be read.');

            return self::FAILURE;
        }
        $sql = tempnam(sys_get_temp_dir(), 'omrs');
        file_put_contents($sql, $zip->getFromName('db.sql'));

        config(['database.connections.restore_scratch' => [...config('database.connections.'.config('database.default')), 'database' => $scratch]]);
        DB::purge('restore_scratch');
        $conn = DB::connection('restore_scratch');
        try {
            $this->wipe($conn);
            $load = Backup::exec(Backup::mysqlArguments(config('workspace.mysql_binary'), $scratch), $sql);
            if (! $load->isSuccessful()) {
                $problems[] = 'The dump could not be loaded: '.mb_substr(trim($load->getErrorOutput()), 0, 200);
            } else {
                foreach ($manifest['tables'] as $table => $count) {
                    if (in_array($table, Backup::VOLATILE, true)) {
                        continue;
                    }
                    $got = Schema::connection('restore_scratch')->hasTable($table) ? $conn->table($table)->count() : null;
                    if ($got !== $count) {
                        $problems[] = "Table $table: expected $count rows, restored ".($got ?? 'no table').'.';
                    }
                }
                $triggers = count($conn->select("SHOW TRIGGERS WHERE `Table` = 'audit_events'"));
                if ($triggers < (int) ($manifest['audit_triggers'] ?? 0)) {
                    $problems[] = 'Audit-log triggers were not restored.';
                }
            }
            foreach ($manifest['files'] as $path => $meta) {
                $data = $zip->getFromName('files/'.$path);
                if ($data === false || hash('sha256', $data) !== $meta['sha256']) {
                    $problems[] = "File $path is missing or damaged in the archive.";
                }
            }
        } finally {
            @unlink($sql);
            $zip->close();
            if (! $this->option('keep')) {
                $this->wipe($conn);
            }
            DB::purge('restore_scratch');
        }
        $seconds = round(microtime(true) - $started, 1);
        if ($problems) {
            foreach ($problems as $p) {
                $this->error($p);
            }
            Health::beat('restore_check', 'failed', mb_substr($problems[0], 0, 120));

            return self::FAILURE;
        }
        Health::beat('restore_check', 'ok', "restored and verified in {$seconds} s");
        $this->info(sprintf('Restore verified: %d tables compared, %d files checked, %.1f s.', count($manifest['tables']), count($manifest['files']), $seconds));

        return self::SUCCESS;
    }

    private function wipe($conn): void
    {
        $conn->statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($conn->select("SELECT table_name AS n FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE'", [$conn->getDatabaseName()]) as $row) {
            $conn->statement('DROP TABLE IF EXISTS `'.str_replace('`', '', $row->n).'`');
        }
        $conn->statement('SET FOREIGN_KEY_CHECKS=1');
    }
}
