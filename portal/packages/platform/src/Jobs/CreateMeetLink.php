<?php

namespace HighEpsilon\Platform\Jobs;

use HighEpsilon\Platform\Meet\MeetLinks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Prepares the pair's Meet link after a booking is confirmed. A failure never touches the payment or the booking. */
class CreateMeetLink implements ShouldQueue
{
    use Queueable;

    public int $tries = 5; // retried by itself; the booking page button is only the last resort

    public function __construct(public int $bookingId) {}

    public function handle(): void
    {
        $booking = DB::table('bookings')->find($this->bookingId);
        if (! $booking || ! MeetLinks::enabled() || ! MeetLinks::allows($booking)) {
            return;
        }
        try {
            MeetLinks::ensure($booking->lawyer_id, $booking->client_id);
        } catch (\Throwable $e) {
            report($e);
            if ($this->attempts() < $this->tries) {
                $this->release(60 * $this->attempts()); // e.g. Google's per-minute limit
            }
        }
    }
}
