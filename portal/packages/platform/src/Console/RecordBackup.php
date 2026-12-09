<?php

namespace OmEpsilon\Platform\Console;

use Illuminate\Console\Command;
use OmEpsilon\Platform\Support\Audit;
use OmEpsilon\Platform\Support\Health;

class RecordBackup extends Command
{
    protected $signature = 'platform:record-backup {--failed : Record a failed backup} {--note= : Short reference such as the backup file name}';

    protected $description = 'Record the outcome of a database/file backup so Admin can show backup status (SA-05)';

    public function handle(): int
    {
        Health::beat('backup', $this->option('failed') ? 'failed' : 'ok', $this->option('note'));
        Audit::record(null, $this->option('failed') ? 'ops.backup_failed' : 'ops.backup_recorded', 'operations', 'backup');
        $this->info('Backup outcome recorded.');

        return self::SUCCESS;
    }
}
