<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Entitlements;
use HighEpsilon\Platform\Support\PracticeAccess as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Plan billing, checkout, the provider event endpoint and receipts. Every screen says when the provider is a simulator. */
class PaymentController extends Controller
{
    public function billing(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice);
        abort_unless($member->role === 'firm_administrator', 403);
        $plans = Payments::enabled() ? DB::table('subscription_plans')->where('active', true)->orderBy('price_minor')->get() : collect();
        $orders = DB::table('payment_orders')->where(['practice_id' => $practice, 'purpose' => 'plan'])->orderByDesc('id')->limit(20)->get();
        $history = DB::table('practice_entitlement_history')->where('practice_id', $practice)->orderByDesc('id')->limit(20)->get();

        return view('platform::billing', ['practice' => $practice, 'member' => $member, 'capacity' => Entitlements::capacity($practice), 'plans' => $plans, 'orders' => $orders, 'history' => $history,
            'tax' => config('workspace.simulated_tax_percent'), 'enabled' => Payments::enabled()]);
    }

    /** Public price list: every visitor, Lawyer or Client, can see the offered plans. Buying happens per practice in Plan & billing. */
    public function plans()
    {
        return view('platform::plans-public', ['plans' => DB::table('subscription_plans')->where('active', true)->orderBy('price_minor')->get(),
            'simulated' => Payments::simulated(), 'tax' => config('workspace.simulated_tax_percent')]);
    }

    public function planCheckout(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice);
        abort_unless($member->role === 'firm_administrator', 403);
        abort_unless(Payments::enabled(), 503, 'Online payments are not enabled.');
        $data = $request->validate(['plan_id' => 'required|integer']);
        $plan = DB::table('subscription_plans')->where(['id' => $data['plan_id'], 'active' => true])->first();
        abort_unless($plan, 404);
        // Never take money for a plan that cannot be applied.
        abort_if($short = Entitlements::seatShortfall($practice, (int) $plan->lawyer_seats), 409, (string) $short);
        // One open checkout per practice and plan: repeating the click returns the same order instead of a second charge.
        $open = DB::table('payment_orders')->where(['practice_id' => $practice, 'purpose' => 'plan', 'subject_id' => $plan->id, 'status' => 'created'])->where('payer_id', $request->user()->id)->first();
        $order = $open ?: Payments::order('plan', $request->user()->id, $practice, $plan->id, (int) $plan->price_minor,
            ['plan' => $plan->name, 'term' => $plan->term, 'lawyer_seats' => $plan->lawyer_seats, 'price_minor' => $plan->price_minor]);

        return redirect('/payments/'.$order->provider_ref);
    }

    private function ownOrder(Request $request, string $ref): object
    {
        $order = DB::table('payment_orders')->where('provider_ref', $ref)->first();
        abort_unless($order, 404);
        $user = $request->user();
        $allowed = (int) $order->payer_id === (int) $user->id
            || ($order->practice_id && DB::table('memberships')->where(['practice_id' => $order->practice_id, 'user_id' => $user->id, 'status' => 'active', 'role' => 'firm_administrator'])->exists())
            || ($order->purpose === 'booking' && DB::table('bookings')->where(['id' => $order->subject_id, 'lawyer_id' => $user->id])->exists());
        abort_unless($allowed, 404);

        return $order;
    }

    public function checkout(Request $request, string $ref)
    {
        $order = $this->ownOrder($request, $ref);
        abort_unless((int) $order->payer_id === (int) $request->user()->id, 404);
        if ($order->status === 'created' && Payments::simulated() && config('workspace.simulator_autopay') && $request->query('manual') !== '1') {
            // Auto-pay: the simulated provider confirms straight away, through the same signed-event path as a real webhook.
            [$payload, $signature] = Payments::simulatedEvent($order, 'success');
            $result = Payments::handleEvent($payload, $signature);
            Audit::record($request->user()->id, 'payment.simulated_autopay', 'payment_order', $order->id, $order->practice_id);

            return redirect('/payments/'.$ref.'/receipt')->with('status', $result === 'applied' ? 'Payment successful (simulated).' : 'The payment was received but the purchase could not be completed. It is marked for refund.');
        }

        return view('platform::checkout', ['order' => $order, 'snapshot' => json_decode($order->snapshot, true), 'simulated' => Payments::simulated(), 'taxPercent' => config('workspace.simulated_tax_percent')]);
    }

    /** The simulator's buttons. They send a signed event through the same verified path a real provider webhook uses. */
    public function simulate(Request $request, string $ref)
    {
        abort_unless(Payments::simulated(), 404);
        $order = $this->ownOrder($request, $ref);
        abort_unless((int) $order->payer_id === (int) $request->user()->id, 404);
        $data = $request->validate(['outcome' => 'required|in:success,failure,abandon']);
        if ($data['outcome'] === 'abandon') {
            return redirect('/payments/'.$ref.'/receipt')->with('status', 'Checkout left unpaid. A booking reservation expires on its own and releases the slot.');
        }
        [$payload, $signature] = Payments::simulatedEvent($order, $data['outcome']);
        $result = Payments::handleEvent($payload, $signature);
        Audit::record($request->user()->id, 'payment.simulated_'.$data['outcome'], 'payment_order', $order->id, $order->practice_id);
        $message = match ($result) {
            'applied' => 'Payment verified.', 'exception' => 'The payment was received but the purchase could not be completed. It is marked for refund.', 'failed' => 'The payment failed. You can try again.', default => 'The event was recorded ('.$result.').',
        };

        return redirect('/payments/'.$ref.'/receipt')->with('status', $message);
    }

    public function receipt(Request $request, string $ref)
    {
        $order = $this->ownOrder($request, $ref);
        $booking = $order->purpose === 'booking' ? DB::table('bookings')->where('id', $order->subject_id)->first() : null;
        $refund = DB::table('refunds')->where('payment_order_id', $order->id)->first();

        return view('platform::receipt', ['order' => $order, 'snapshot' => json_decode($order->snapshot, true), 'booking' => $booking, 'refund' => $refund, 'simulated' => $order->provider === 'simulated']);
    }

    /** Provider event endpoint. Authenticated by the provider signature, not by a signed-in user. */
    public function webhook(Request $request)
    {
        $result = Payments::handleEvent($request->getContent(), (string) $request->header('X-Signature'));

        return response()->json(['result' => $result]);
    }
}
