<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Payments\Settlement;
use Illuminate\Console\Command;

/** Releases slots whose payment reservation ran out, and closes the unpaid orders. Safe to run repeatedly. */
class ExpireReservations extends Command
{
    protected $signature = 'platform:expire-reservations';

    protected $description = 'Release unpaid booking reservations whose time ran out';

    public function handle(): int
    {
        $count = Settlement::expireReservations();
        $this->info("$count reservation(s) released.");

        return self::SUCCESS;
    }
}
