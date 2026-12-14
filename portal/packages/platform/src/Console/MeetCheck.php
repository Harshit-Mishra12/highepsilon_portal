<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Meet\GoogleMeet;
use Illuminate\Console\Command;

/** Proves the Google settings work by creating one unused meeting space. */
class MeetCheck extends Command
{
    protected $signature = 'meet:check';

    protected $description = 'Create a test Google Meet space to check the settings';

    public function handle(GoogleMeet $meet): int
    {
        if (config('meet.driver') !== 'google') {
            $this->error('MEET_DRIVER is not "google".');

            return self::FAILURE;
        }
        try {
            $this->info('Google Meet works. Test link (join it from two devices): '.$meet->create()['url']);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
