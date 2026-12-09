<?php

namespace OmEpsilon\Platform\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OmEpsilon\Platform\Payments\Payments;
use OmEpsilon\Platform\Payments\Settlement;

/** CL-02 booking, LW-06 consultation desk, completion responses and cancellations. */
class BookingController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->account_type, ['client', 'lawyer'], true), 403);
        $column = $user->account_type === 'lawyer' ? 'lawyer_id' : 'client_id';
        $bookings = DB::table('bookings')->join('users as c', 'c.id', '=', 'bookings.client_id')->join('users as l', 'l.id', '=', 'bookings.lawyer_id')
            ->leftJoin('payment_orders', 'payment_orders.id', '=', 'bookings.payment_order_id')->where('bookings.'.$column, $user->id)
            ->select('bookings.*', 'c.name as client_name', 'l.name as lawyer_name', 'payment_orders.provider_ref', 'payment_orders.status as payment_status', 'payment_orders.amount_minor')
            ->orderByDesc('bookings.starts_at')->paginate(10);

        return view('platform::bookings', ['bookings' => $bookings, 'role' => $user->account_type, 'enabled' => Payments::enabled()]);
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
