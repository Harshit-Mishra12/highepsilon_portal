<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Support\Health;
use Illuminate\Console\Command;

class HealthCheck extends Command
{
    protected $signature = 'platform:health';

    protected $description = 'Print integration and backup status; exits non-zero when a check has failed (SA-05)';

    public function handle(): int
    {
        $checks = Health::checks();
        foreach ($checks as $check) {
            $this->line(sprintf('%-5s %-22s %s', strtoupper($check['status']), $check['name'], $check['detail']));
        }

        return Health::worst($checks) === 'fail' ? self::FAILURE : self::SUCCESS;
    }
}
