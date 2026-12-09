<?php

namespace OmEpsilon\Platform\Console;

use Illuminate\Console\Command;
use OmEpsilon\Platform\Payments\Settlement;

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
