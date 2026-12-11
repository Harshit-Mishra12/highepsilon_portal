<?php

namespace HighEpsilon\Platform\Jobs;

use HighEpsilon\Platform\Push\Push;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Delivers a notice to the user's devices on the queue, so a slow push provider never delays the action that caused it. */
class SendPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // Push::toUser handles provider failures itself; a retry could notify twice.

    public function __construct(public int $userId, public int $noticeId) {}

    public function handle(): void
    {
        Push::toUser($this->userId, $this->noticeId);
    }
}
