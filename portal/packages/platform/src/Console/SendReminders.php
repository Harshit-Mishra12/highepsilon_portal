<?php

namespace OmEpsilon\Platform\Console;

use Illuminate\Console\Command;
use OmEpsilon\Platform\Support\Reminders;

class SendReminders extends Command
{
    protected $signature = 'platform:send-reminders';

    protected $description = 'Send due hearing/meeting reminders once, skipping superseded or no-longer-authorised ones';

    public function handle(): int
    {
        $sent = Reminders::dispatchDue();
        \OmEpsilon\Platform\Support\Health::beat('scheduler');
        $this->info($sent.' reminder(s) sent.');

        return self::SUCCESS;
    }
}
