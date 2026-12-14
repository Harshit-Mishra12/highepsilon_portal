<?php

namespace HighEpsilon\Platform\Meet;

use HighEpsilon\Platform\Jobs\CreateMeetLink;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Chat;
use HighEpsilon\Platform\Support\Notices;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** ADR-005: one Meet link per lawyer and client, kept for every later consultation and never given to another pair. */
final class MeetLinks
{
    public static function enabled(): bool
    {
        return match (config('meet.driver')) {
            'google' => config('meet.client_id') && config('meet.client_secret') && config('meet.refresh_token'),
            'simulator' => ! app()->isProduction(),
            default => false,
        };
    }

    /** Consultations held on a call. In-person ones get no link. */
    public const MODES = ['online', 'phone'];

    /** Whether a booking may show or create the pair's link. */
    public static function allows(object $booking): bool
    {
        return in_array($booking->mode, self::MODES, true) && in_array($booking->status, Chat::BOOKED, true)
            && DB::table('users')->whereIn('id', [$booking->lawyer_id, $booking->client_id])->where('account_status', 'active')->count() === 2;
    }

    public static function current(int $lawyer, int $client): ?object
    {
        return DB::table('meet_links')->where(['lawyer_id' => $lawyer, 'client_id' => $client, 'current' => true])->first();
    }

    /**
     * The link to show on a booking. A consultation still ahead without one (confirmed before the switch-on, or every
     * retry failed) gets it here, without a click.
     */
    public static function shownFor(object $booking): ?string
    {
        if (! self::allows($booking)) {
            return null;
        }
        $url = self::current($booking->lawyer_id, $booking->client_id)?->url;
        if (! $url && self::enabled() && $booking->ends_at > now()->utc()->toDateTimeString()
            && Cache::add("meet-backfill:{$booking->lawyer_id}:{$booking->client_id}", true, 60)) {
            CreateMeetLink::dispatchSync($booking->id); // now, so this very page shows it: a queued job would finish too late
            $url = self::current($booking->lawyer_id, $booking->client_id)?->url;
        }

        return $url;
    }

    /** The pair's link, created on first use. */
    public static function ensure(int $lawyer, int $client): object
    {
        return self::current($lawyer, $client) ?? self::locked($lawyer, $client, fn () => self::current($lawyer, $client) ?? self::issue($lawyer, $client));
    }

    /** A new link for the pair. The old one stays reserved as retired; if the provider fails, the old one stays in use. */
    public static function replace(int $lawyer, int $client): object
    {
        return self::locked($lawyer, $client, fn () => self::issue($lawyer, $client));
    }

    /** The link of a team or multi-person conversation, created on first use. */
    public static function room(int $conversation, bool $replace = false): string
    {
        return Cache::lock("meet-room:$conversation", 60)->block(20, function () use ($conversation, $replace) {
            $url = DB::table('conversations')->where('id', $conversation)->value('meet_url');
            if ($url && ! $replace) {
                return $url;
            }
            if (! self::enabled()) {
                throw new RuntimeException('Google Meet links are not switched on.');
            }
            $made = self::create();
            DB::table('conversations')->where('id', $conversation)->update(['meet_url' => $made['url'], 'meet_space' => $made['space']]);
            Audit::record(null, 'meet.link_created', 'conversation', $conversation);

            return $made['url'];
        });
    }

    private static function locked(int $lawyer, int $client, \Closure $work): object
    {
        return Cache::lock("meet-link:$lawyer:$client", 60)->block(20, $work);
    }

    private static function issue(int $lawyer, int $client): object
    {
        if (! self::enabled()) {
            throw new RuntimeException('Google Meet links are not switched on.');
        }
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $made = self::create();
            try {
                $id = DB::transaction(function () use ($lawyer, $client, $made) {
                    DB::table('meet_links')->where(['lawyer_id' => $lawyer, 'client_id' => $client, 'current' => true])->update(['current' => null, 'replaced_at' => now(), 'updated_at' => now()]);

                    return DB::table('meet_links')->insertGetId(['lawyer_id' => $lawyer, 'client_id' => $client, 'url' => $made['url'], 'space_name' => $made['space'],
                        'provider' => config('meet.driver'), 'current' => true, 'created_at' => now(), 'updated_at' => now()]);
                });
            } catch (UniqueConstraintViolationException) {
                continue; // that URL already belongs to someone: never share it, ask for another
            }
            Audit::record(null, 'meet.link_created', 'meet_link', $id);
            foreach ([$lawyer, $client] as $user) {
                Notices::send($user, "meet.link.{$id}", 'Your private Google Meet link is ready: '.$made['url'], '/bookings');
            }

            return DB::table('meet_links')->find($id);
        }
        throw new RuntimeException('Could not get an unused Meet link.');
    }

    /** @return array{url: string, space: string} */
    private static function create(): array
    {
        if (config('meet.driver') === 'google') {
            return app(GoogleMeet::class)->create();
        }
        $code = Str::lower(Str::random(3).'-'.Str::random(4).'-'.Str::random(3));

        return ['url' => "https://meet.example.test/$code", 'space' => "simulated/$code"]; // deliberately not a real meeting
    }
}
