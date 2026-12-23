<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Support\Health;
use HighEpsilon\Platform\Support\Reminders;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'platform:send-reminders';

    protected $description = 'Send due hearing/meeting reminders once, skipping superseded or no-longer-authorised ones';

    public function handle(): int
    {
        $sent = Reminders::dispatchDue() + Reminders::dispatchTodayHearings();
        Health::beat('scheduler');
        $this->info($sent.' reminder(s) sent.');

        return self::SUCCESS;
    }
}
