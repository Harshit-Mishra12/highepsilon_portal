<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Jobs\CreateMeetLink;
use HighEpsilon\Platform\Meet\MeetLinks;
use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Payments\Settlement;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Chat;
use HighEpsilon\Platform\Support\Notices;
use HighEpsilon\Platform\Support\PracticeAccess as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** CL-02 booking, LW-06 consultation desk, completion responses and cancellations. */
class BookingController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->account_type, ['client', 'lawyer'], true), 403);
        $column = $user->account_type === 'lawyer' ? 'lawyer_id' : 'client_id';
        $filters = $request->validate(['when' => 'nullable|in:upcoming,past', 'status' => 'nullable|string|max:30', 'mode' => 'nullable|string|max:30', 'date' => 'nullable|date_format:Y-m-d']);
        $now = now()->utc()->toDateTimeString();
        $day = ($filters['date'] ?? null) ? Carbon::createFromFormat('Y-m-d', $filters['date'], config('workspace.display_timezone'))->startOfDay()->utc() : null;
        $bookings = DB::table('bookings')->join('users as c', 'c.id', '=', 'bookings.client_id')->join('users as l', 'l.id', '=', 'bookings.lawyer_id')
            ->leftJoin('payment_orders', 'payment_orders.id', '=', 'bookings.payment_order_id')
            ->leftJoin('lawyer_profiles', 'lawyer_profiles.user_id', '=', 'bookings.lawyer_id')->where('bookings.'.$column, $user->id)
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('bookings.status', $status))
            ->when($filters['mode'] ?? null, fn ($q, $mode) => $q->where('bookings.mode', $mode))
            ->when($day, fn ($q) => $q->where('bookings.starts_at', '>=', $day->toDateTimeString())->where('bookings.starts_at', '<', $day->copy()->addDay()->toDateTimeString()))
            ->when(($filters['when'] ?? null) === 'upcoming', fn ($q) => $q->where('bookings.ends_at', '>', $now))
            ->when(($filters['when'] ?? null) === 'past', fn ($q) => $q->where('bookings.ends_at', '<=', $now))
            ->select('bookings.*', 'c.name as client_name', 'l.name as lawyer_name', 'payment_orders.provider_ref', 'payment_orders.status as payment_status', 'payment_orders.amount_minor',
                'c.mobile as client_mobile', 'lawyer_profiles.published as lawyer_published', 'lawyer_profiles.visible as lawyer_visible')
            ->orderBy('bookings.starts_at', ($filters['when'] ?? null) === 'upcoming' ? 'asc' : 'desc')->paginate(10)->withQueryString();

        // LW-06 / CL-02 permitted contact: the lawyer may reach the Client of a confirmed booking; the Client sees only the
        // number the lawyer published. Raw values never leave the server.
        $bookings->getCollection()->transform(function ($b) use ($user) {
            $published = $b->lawyer_visible ? json_decode((string) $b->lawyer_published, true) : null;
            $b->contact_phone = in_array($b->status, Chat::BOOKED, true)
                ? ($user->account_type === 'lawyer' ? $b->client_mobile : ($published['public_phone'] ?? null)) : null;
            unset($b->client_mobile, $b->lawyer_published, $b->lawyer_visible);

            return $b;
        });

        // For a lawyer, say on each booking whether that person is already a client of the lawyer's own practice.
        $practice = $user->account_type === 'lawyer' ? DB::table('practices')->where('owner_id', $user->id)->value('id') : null;
        if ($practice) {
            $records = DB::table('practice_clients')->where('practice_id', $practice)->get(['portal_user_id', 'pending_portal_user_id']);
            $bookings->getCollection()->transform(function ($b) use ($records) {
                $b->client_link = $records->contains('portal_user_id', $b->client_id) ? 'linked' : ($records->contains('pending_portal_user_id', $b->client_id) ? 'pending' : null);

                return $b;
            });
        }
        // ADR-005: the pair's Meet link, only on their own eligible online bookings.
        // A consultation still ahead without a link (confirmed before the switch-on, or every retry failed) gets one without a click.
        $meet = MeetLinks::enabled();
        $bookings->getCollection()->transform(function ($b) use ($meet, $now) {
            $b->meet_allowed = MeetLinks::allows($b);
            if ($meet && $b->meet_allowed && $b->ends_at > $now && ! MeetLinks::current($b->lawyer_id, $b->client_id)
                && Cache::add("meet-backfill:{$b->lawyer_id}:{$b->client_id}", true, 60)) {
                CreateMeetLink::dispatch($b->id);
            }
            $b->meet_url = $b->meet_allowed ? MeetLinks::current($b->lawyer_id, $b->client_id)?->url : null;

            return $b;
        });
        $own = fn () => DB::table('bookings')->where($column, $user->id);

        return view('platform::bookings', ['bookings' => $bookings, 'role' => $user->account_type, 'enabled' => Payments::enabled(), 'meet' => $meet, 'filters' => $filters, 'practice' => $practice,
            'statuses' => $own()->distinct()->orderBy('status')->pluck('status'), 'modes' => $own()->distinct()->orderBy('mode')->pluck('mode'),
            'upcoming' => $own()->where('status', 'confirmed')->where('ends_at', '>', $now)->count()]);
    }

    /** A lawyer turns a booking into a client record. Nothing is shared until the Client confirms the link. */
    public function addClient(Request $request, int $booking)
    {
        $user = $request->user();
        $record = DB::table('bookings')->where(['id' => $booking, 'lawyer_id' => $user->id])->whereIn('status', ['confirmed', 'completed', 'needs_resolution'])->first();
        abort_unless($user->account_type === 'lawyer' && $record, 404);
        $practice = DB::table('practices')->where('owner_id', $user->id)->value('id');
        abort_unless($practice, 409, 'Create your practice first.');
        Access::require(Access::membership($user, $practice, true), 'share');
        $client = DB::table('users')->where(['id' => $record->client_id, 'account_status' => 'active'])->first();
        abort_unless($client, 409, 'This Client account is not active.');
        $message = DB::transaction(function () use ($user, $practice, $client) {
            DB::table('practices')->where('id', $practice)->lockForUpdate()->first();
            $exists = DB::table('practice_clients')->where('practice_id', $practice)
                ->where(fn ($q) => $q->where('portal_user_id', $client->id)->orWhere('pending_portal_user_id', $client->id))->exists();
            if ($exists) {
                return $client->name.' is already in your client list.';
            }
            $id = DB::table('practice_clients')->insertGetId(['practice_id' => $practice, 'name' => $client->name, 'pending_portal_user_id' => $client->id, 'created_at' => now(), 'updated_at' => now()]);
            Audit::record($user->id, 'client.record_created', 'practice_client', $id, $practice);
            Audit::record($user->id, 'client.link_requested', 'practice_client', $id, $practice);
            Notices::send($client->id, "client.link.{$id}", 'Your lawyer asked to link with you. Please confirm it.', '/shared-with-me');

            return $client->name.' was added to your clients. They need to confirm the link before you can share anything.';
        });

        return back()->with('status', $message);
    }

    public function book(Request $request, int $slot)
    {
        abort_unless(Payments::enabled(), 503, 'Online booking is not enabled.');
        $user = $request->user();
        abort_unless($user->account_type === 'client' && $user->hasVerifiedEmail(), 403, 'Only a verified Client account can book.');
        // Only slots of a lawyer who is publicly listed (consented, reviewed, visible, approved, active) can be booked.
        $listed = DB::table('availability_slots')->join('lawyer_profiles', 'lawyer_profiles.user_id', '=', 'availability_slots.user_id')->join('users', 'users.id', '=', 'availability_slots.user_id')
            ->join('lawyer_applications', 'lawyer_applications.user_id', '=', 'users.id')->where('availability_slots.id', $slot)
            ->where(['lawyer_profiles.visible' => true, 'users.account_status' => 'active', 'lawyer_applications.status' => 'approved'])->whereNotNull('lawyer_profiles.published')->exists();
        abort_unless($listed, 404);
        $booking = Settlement::reserve($slot, $user);
        $ref = DB::table('payment_orders')->where('id', DB::table('bookings')->where('id', $booking)->value('payment_order_id'))->value('provider_ref');

        return redirect('/payments/'.$ref);
    }

    /** Creates the pair's Meet link, or (lawyer only) replaces it. */
    public function meetLink(Request $request, int $booking)
    {
        $user = $request->user();
        $record = DB::table('bookings')->where('id', $booking)->where(fn ($q) => $q->where('lawyer_id', $user->id)->orWhere('client_id', $user->id))->first();
        abort_unless($record, 404);
        abort_unless(MeetLinks::enabled(), 503, 'Google Meet links are not switched on.');
        abort_unless(MeetLinks::allows($record), 409, 'A meeting link is available only for a confirmed online consultation.');
        $replace = $request->boolean('replace');
        abort_if($replace && (int) $record->lawyer_id !== (int) $user->id, 403, 'Only the lawyer can issue a new link.');
        try {
            $replace ? MeetLinks::replace($record->lawyer_id, $record->client_id) : MeetLinks::ensure($record->lawyer_id, $record->client_id);
        } catch (\Throwable $e) {
            report($e);
            abort(409, 'The meeting link could not be created right now. Please try again in a few minutes.');
        }

        return back()->with('status', $replace ? 'A new meeting link is ready. Do not use the old one.' : 'Your meeting link is ready.');
    }

    public function respond(Request $request, int $booking)
    {
        $data = $request->validate(['response' => 'required|in:completed,no_show,dispute']);
        $result = Settlement::respond($booking, $request->user(), $data['response']);

        return back()->with('status', match ($result) {
            'released' => 'Both sides confirmed. The lawyer\'s earnings are now available.',
            'needs_resolution' => 'The responses do not match or report a problem. An administrator will decide; earnings stay on hold.',
            default => 'Your response is recorded. Waiting for the other side.',
        });
    }

    public function cancel(Request $request, int $booking)
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:200']);
        Settlement::cancel($booking, $request->user(), $data['reason']);

        return back()->with('status', 'Cancelled. A refund request was sent to an administrator for a decision.');
    }
}
