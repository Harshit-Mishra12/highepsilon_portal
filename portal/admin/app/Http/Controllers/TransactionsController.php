<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use OmEpsilon\Platform\Payments\Payments;
use OmEpsilon\Platform\Payments\Settlement;

/** SA-04: transactions, exceptions, refunds, disputed bookings, payouts and summaries. Requires the manage_refunds capability. */
class TransactionsController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['purpose' => 'nullable|in:plan,booking,export', 'status' => 'nullable|in:created,paid,failed,expired,exception,refunded', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        $tz = config('workspace.display_timezone');
        $orders = DB::table('payment_orders')->join('users', 'users.id', '=', 'payment_orders.payer_id')->select('payment_orders.*', 'users.name as payer_name', 'users.email as payer_email')
            ->when($f['purpose'] ?? null, fn ($q, $v) => $q->where('payment_orders.purpose', $v))->when($f['status'] ?? null, fn ($q, $v) => $q->where('payment_orders.status', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('payment_orders.created_at', '>=', Carbon::parse($v, $tz)->startOfDay()->utc()))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('payment_orders.created_at', '<=', Carbon::parse($v, $tz)->endOfDay()->utc()))
            ->orderByDesc('payment_orders.id')->paginate(30)->withQueryString();
        $paid = DB::table('payment_orders')->whereIn('status', ['paid', 'refunded']);
        $summary = [
            'orders' => DB::table('payment_orders')->count(),
            'collected' => (int) (clone $paid)->sum('amount_minor'),
            'tax' => (int) (clone $paid)->sum('tax_minor'),
            'platform_fee' => (int) DB::table('bookings')->whereIn('status', ['confirmed', 'completed', 'needs_resolution', 'cancelled'])->sum('platform_fee_minor'),
            'refunded' => (int) DB::table('refunds')->where('status', 'processed')->sum('amount_minor'),
            'held' => (int) DB::table('ledger_entries')->where('bucket', 'held')->sum('amount_minor'),
            'available' => (int) DB::table('ledger_entries')->where('bucket', 'available')->sum('amount_minor'),
            'reserved' => (int) DB::table('ledger_entries')->where('bucket', 'reserved')->sum('amount_minor'),
            'paid_out' => (int) DB::table('ledger_entries')->where('bucket', 'paid_out')->sum('amount_minor'),
        ];
        $attention = [
            'exceptions' => DB::table('payment_orders')->where('status', 'exception')->orderByDesc('id')->limit(20)->get(),
            'refunds' => DB::table('refunds')->join('payment_orders', 'payment_orders.id', '=', 'refunds.payment_order_id')->whereIn('refunds.status', ['requested', 'approved'])
                ->select('refunds.*', 'payment_orders.provider_ref')->orderBy('refunds.id')->limit(20)->get(),
            'disputes' => DB::table('bookings')->where('status', 'needs_resolution')->orderBy('id')->limit(20)->get(),
            'payouts' => DB::table('payouts')->join('users', 'users.id', '=', 'payouts.user_id')->where('payouts.status', 'unknown')->select('payouts.*', 'users.name')->get(),
        ];

        return view('operations.transactions', ['orders' => $orders, 'filters' => $f, 'summary' => $summary, 'attention' => $attention, 'simulated' => Payments::simulated()]);
    }

    public function show(int $id)
    {
        $order = DB::table('payment_orders')->join('users', 'users.id', '=', 'payment_orders.payer_id')->where('payment_orders.id', $id)
            ->select('payment_orders.*', 'users.name as payer_name', 'users.email as payer_email')->first();
        abort_unless($order, 404);
        $booking = $order->purpose === 'booking' ? DB::table('bookings')->where('id', $order->subject_id)->first() : null;

        return view('operations.transaction', ['order' => $order, 'snapshot' => json_decode($order->snapshot, true), 'events' => DB::table('payment_events')->where('payment_order_id', $id)->orderBy('id')->get(),
            'booking' => $booking, 'refund' => DB::table('refunds')->where('payment_order_id', $id)->first(),
            'ledger' => $booking ? DB::table('ledger_entries')->where('booking_id', $booking->id)->orderBy('id')->get() : collect(), 'simulated' => $order->provider === 'simulated']);
    }

    public function requestRefund(Request $request, int $id)
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:200']);
        $order = DB::table('payment_orders')->find($id);
        abort_unless($order, 404);
        DB::transaction(fn () => Settlement::requestRefund($id, $order->purpose === 'booking' ? $order->subject_id : null, $data['reason'], $request->user()->id));

        return back()->with('status', 'Refund request recorded. Approve it, then send it to the provider; these are separate steps.');
    }

    public function decideRefund(Request $request, int $refund, string $decision)
    {
        abort_unless(in_array($decision, ['approve', 'reject', 'process'], true), 404);
        match ($decision) {
            'approve' => DB::transaction(fn () => Settlement::approveRefund($refund, $request->user())),
            'reject' => DB::transaction(fn () => Settlement::rejectRefund($refund, $request->user())),
            'process' => Settlement::processRefund($refund, $request->user()),
        };

        return back()->with('status', ['approve' => 'Refund approved. It has not been sent to the provider yet.', 'reject' => 'Refund rejected.', 'process' => 'Refund sent to the provider and recorded.'][$decision]);
    }

    public function resolve(Request $request, int $booking)
    {
        $data = $request->validate(['decision' => 'required|in:release,refund', 'note' => 'required|string|min:5|max:500']);
        Settlement::resolve($booking, $data['decision'], $data['note'], $request->user());

        return back()->with('status', $data['decision'] === 'release' ? 'Earnings released to the lawyer.' : 'Refund requested and approved. Send it to the provider to complete it.');
    }

    public function reconcilePayout(Request $request, int $payout)
    {
        $data = $request->validate(['outcome' => 'required|in:paid,failed']);
        DB::transaction(fn () => Settlement::settlePayout($payout, $data['outcome']));

        return back()->with('status', 'Payout reconciled as '.$data['outcome'].'.');
    }
}
