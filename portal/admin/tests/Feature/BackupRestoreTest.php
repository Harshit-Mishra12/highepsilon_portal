<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Support\Health;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** SEC-02: the backup archive is complete and the restore check refuses to touch the live database. */
class BackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    private function dumpAvailable(): bool
    {
        $bin = config('workspace.mysqldump_binary');

        return is_file($bin) || (bool) @shell_exec((PHP_OS_FAMILY === 'Windows' ? 'where ' : 'command -v ').escapeshellarg($bin).' 2>&1');
    }

    public function test_backup_archive_holds_dump_manifest_and_files_and_is_recorded(): void
    {
        if (! $this->dumpAvailable()) {
            $this->markTestSkipped('mysqldump is not available (set MYSQLDUMP_BINARY).');
        }
        \Storage::disk('local')->put('backup-test/a.txt', 'hello');
        $dir = sys_get_temp_dir().'/om-backup-'.uniqid();
        $this->artisan('platform:backup', ['--to' => $dir])->assertSuccessful();
        $archive = glob($dir.'/highepsilon-*.zip')[0] ?? null;
        $this->assertNotNull($archive);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($archive));
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertSame(hash('sha256', 'hello'), $manifest['files']['backup-test/a.txt']['sha256']);
        $this->assertArrayHasKey('users', $manifest['tables']);
        $this->assertStringContainsString('CREATE TABLE', $zip->getFromName('db.sql'));
        $this->assertSame('hello', $zip->getFromName('files/backup-test/a.txt'));
        $zip->close();
        $this->assertSame('ok', DB::table('operations_heartbeats')->where('name', 'backup')->value('status'));
        $this->assertTrue(Health::checks(false) !== []);
        \Storage::disk('local')->delete('backup-test/a.txt');
        array_map('unlink', glob($dir.'/*'));
        rmdir($dir);
    }

    public function test_failed_backup_is_recorded_as_failed(): void
    {
        config(['workspace.mysqldump_binary' => '/no/such/mysqldump']);
        $this->artisan('platform:backup', ['--to' => sys_get_temp_dir().'/om-backup-fail'])->assertFailed();
        $this->assertSame('failed', DB::table('operations_heartbeats')->where('name', 'backup')->value('status'));
    }

    public function test_restore_check_refuses_the_live_database_and_unconfirmed_names(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'zip');
        $live = DB::getDatabaseName();
        $this->artisan('platform:restore-check', ['archive' => $file, '--scratch' => $live, '--confirm-scratch' => $live])->expectsOutputToContain('Refused')->assertFailed();
        $this->artisan('platform:restore-check', ['archive' => $file, '--scratch' => 'om_scratch_x'])->expectsOutputToContain('Refused')->assertFailed();
        $this->artisan('platform:restore-check', ['archive' => $file, '--scratch' => 'production', '--confirm-scratch' => 'production'])->expectsOutputToContain('Refused')->assertFailed();
        unlink($file);
    }
}
