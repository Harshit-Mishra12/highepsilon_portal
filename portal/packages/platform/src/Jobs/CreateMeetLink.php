<?php

namespace HighEpsilon\Platform\Jobs;

use HighEpsilon\Platform\Meet\MeetLinks;
use HighEpsilon\Platform\Support\Notices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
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
            $reused = MeetLinks::current($booking->lawyer_id, $booking->client_id) !== null;
            $link = MeetLinks::ensure($booking->lawyer_id, $booking->client_id);
            if ($reused) { // a new link announces itself; a reused one is repeated for this consultation
                $when = Carbon::parse($booking->starts_at, 'UTC')->timezone(config('workspace.display_timezone'))->format('d M H:i');
                foreach ([$booking->lawyer_id, $booking->client_id] as $user) {
                    Notices::send($user, "meet.booking.{$booking->id}", "Google Meet link for your consultation on $when IST: {$link->url}", '/bookings');
                }
            }
        } catch (\Throwable $e) {
            report($e);
            if ($this->attempts() < $this->tries) {
                $this->release(60 * $this->attempts()); // e.g. Google's per-minute limit
            }
        }
    }
}
