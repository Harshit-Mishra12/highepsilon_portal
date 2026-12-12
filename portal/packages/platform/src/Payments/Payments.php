<?php

namespace HighEpsilon\Platform\Payments;

use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Entitlements;
use HighEpsilon\Platform\Support\Notices;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Orders and verified provider events. Browser success never confirms anything: only an authenticated provider event whose
 * order, amount and currency match, applied once, changes an order. A late or unmatched success becomes an "exception" for refund.
 */
final class Payments
{
    public static function simulated(): bool
    {
        return config('workspace.payments_driver') === 'simulated'
            && (app()->environment(['local', 'testing']) || config('workspace.allow_simulated_payments'));
    }

    public static function enabled(): bool
    {
        return self::simulated();
    }

    public static function gateway(): Gateway
    {
        abort_unless(self::enabled(), 503, 'Online payments are not enabled. They need approved provider access.');

        return new SimulatedGateway;
    }

    public static function taxFor(int $base): int
    {
        return (int) round($base * config('workspace.simulated_tax_percent') / 100);
    }

    public static function platformFee(int $base): int
    {
        return (int) round($base * config('workspace.simulated_platform_fee_percent') / 100);
    }

    /** Creates a pending order with its price locked (amount, tax and a snapshot of what was bought). */
    public static function order(string $purpose, int $payer, ?int $practice, int $subject, int $base, array $snapshot, ?Carbon $expires = null): object
    {
        $tax = self::taxFor($base);
        $id = DB::table('payment_orders')->insertGetId(['provider' => 'simulated', 'provider_ref' => 'pending-'.bin2hex(random_bytes(8)), 'purpose' => $purpose, 'payer_id' => $payer,
            'practice_id' => $practice, 'subject_id' => $subject, 'base_minor' => $base, 'tax_minor' => $tax, 'amount_minor' => $base + $tax, 'currency' => 'INR', 'status' => 'created',
            'snapshot' => json_encode($snapshot), 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);
        $created = self::gateway()->createOrder($id, $base + $tax, 'INR');
        DB::table('payment_orders')->where('id', $id)->update(['provider_ref' => $created['provider_ref']]);
        Audit::record($payer, 'payment.order_created', 'payment_order', $id, $practice);

        return DB::table('payment_orders')->find($id);
    }

    /** Builds and signs the event the simulated provider would send. */
    public static function simulatedEvent(object $order, string $outcome): array
    {
        $payload = json_encode(['event_id' => 'SIM-EVT-'.bin2hex(random_bytes(10)), 'type' => $outcome === 'success' ? 'payment.succeeded' : 'payment.failed',
            'order_ref' => $order->provider_ref, 'amount_minor' => (int) $order->amount_minor, 'currency' => $order->currency]);

        return [$payload, SimulatedGateway::sign($payload)];
    }

    /** Single entry for provider events (webhook route and simulator). Safe to call repeatedly with the same event. */
    public static function handleEvent(string $payload, string $signature): string
    {
        abort_unless(self::gateway()->verifySignature($payload, $signature), 400, 'Event signature is not valid.');
        $event = json_decode($payload, true);
        abort_unless(is_array($event) && isset($event['event_id'], $event['type'], $event['order_ref']), 400, 'Malformed event.');

        return DB::transaction(function () use ($event) {
            $order = DB::table('payment_orders')->where('provider_ref', $event['order_ref'])->lockForUpdate()->first();
            $inserted = DB::table('payment_events')->insertOrIgnore(['provider_event_id' => $event['event_id'], 'payment_order_id' => $order?->id, 'type' => $event['type'],
                'result' => ! $order ? 'unknown_order' : 'pending', 'created_at' => now()]) > 0;
            if (! $inserted) {
                return 'duplicate';
            }
            if (! $order) {
                return 'unknown_order';
            }
            if ((int) ($event['amount_minor'] ?? -1) !== (int) $order->amount_minor || ($event['currency'] ?? '') !== $order->currency) {
                DB::table('payment_events')->where('provider_event_id', $event['event_id'])->update(['result' => 'rejected_amount']);
                DB::table('payment_orders')->where('id', $order->id)->update(['status' => 'exception', 'note' => 'Provider reported a different amount or currency.', 'updated_at' => now()]);
                Audit::record(null, 'payment.amount_mismatch', 'payment_order', $order->id, $order->practice_id);

                return 'rejected_amount';
            }
            $result = in_array($order->status, ['paid', 'refunded', 'exception'], true) ? 'ignored_state' : ($event['type'] === 'payment.succeeded' ? self::succeeded($order) : self::failed($order));
            DB::table('payment_events')->where('provider_event_id', $event['event_id'])->update(['result' => $result]);

            return $result;
        });
    }

    private static function succeeded(object $order): string
    {
        if (in_array($order->status, ['failed', 'expired'], true)) {
            // Money arrived for an attempt that was already closed: a paid exception for reconciliation and refund, never an automatic booking.
            return self::exception($order, 'Payment arrived after the attempt had closed.');
        }
        DB::table('payment_orders')->where('id', $order->id)->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
        $order->status = 'paid';
        $fulfilled = match ($order->purpose) {
            'plan' => Entitlements::activatePaid($order),
            'booking' => Settlement::confirmBooking($order),
            'export' => true, // the paid order itself is the export entitlement for that revision
            default => false,
        };
        if (! $fulfilled) {
            return self::exception($order, $order->purpose === 'booking' ? 'Paid, but the reservation was no longer valid.' : 'Paid, but the plan change could not be applied.');
        }
        Audit::record(null, 'payment.verified', 'payment_order', $order->id, $order->practice_id);
        Notices::send($order->payer_id, 'payment.paid.'.$order->id, 'Payment received: '.$order->provider_ref, '/payments/'.$order->provider_ref.'/receipt');

        return 'applied';
    }

    private static function exception(object $order, string $note): string
    {
        DB::table('payment_orders')->where('id', $order->id)->update(['status' => 'exception', 'paid_at' => now(), 'note' => $note, 'updated_at' => now()]);
        Audit::record(null, 'payment.exception', 'payment_order', $order->id, $order->practice_id);
        Notices::send($order->payer_id, 'payment.exception.'.$order->id, 'Your payment needs review; a refund will be arranged if the purchase could not be completed.', '/payments/'.$order->provider_ref.'/receipt');

        return 'exception';
    }

    private static function failed(object $order): string
    {
        DB::table('payment_orders')->where('id', $order->id)->update(['status' => 'failed', 'updated_at' => now()]);
        if ($order->purpose === 'booking') {
            Settlement::releaseReservation($order, 'payment_failed');
        }
        Audit::record(null, 'payment.failed', 'payment_order', $order->id, $order->practice_id);

        return 'failed';
    }

    public static function expireOpen(): int
    {
        return Settlement::expireReservations();
    }
}
