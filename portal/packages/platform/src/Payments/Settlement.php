<?php

namespace HighEpsilon\Platform\Payments;

use HighEpsilon\Platform\Jobs\CreateMeetLink;
use HighEpsilon\Platform\Meet\MeetLinks;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Notices;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Booking lifecycle, the earnings ledger, refunds and payouts. Every ledger posting has a unique reference, so a retried event,
 * request or job can never release, refund or pay out twice. Booking, payment, release and refund states stay separate.
 */
final class Settlement
{
    public const BUCKETS = ['held', 'available', 'reserved', 'paid_out'];

    public static function post(int $user, string $bucket, string $kind, int $amount, string $reference, ?int $booking = null, ?int $payout = null): bool
    {
        return DB::table('ledger_entries')->insertOrIgnore(['user_id' => $user, 'booking_id' => $booking, 'payout_id' => $payout, 'bucket' => $bucket, 'kind' => $kind,
            'amount_minor' => $amount, 'reference' => $reference, 'created_at' => now()]) > 0;
    }

    /** @return array{held:int,available:int,reserved:int,paid_out:int} */
    public static function balances(int $user): array
    {
        $sums = DB::table('ledger_entries')->where('user_id', $user)->groupBy('bucket')->selectRaw('bucket, sum(amount_minor) as total')->pluck('total', 'bucket');

        return collect(self::BUCKETS)->mapWithKeys(fn ($b) => [$b => (int) ($sums[$b] ?? 0)])->all();
    }

    // ---- reservation and confirmation (TX-01) ----------------------------------

    /** Reserves one slot for one client under row locks, so a slot is never sold twice. Returns the booking id. */
    public static function reserve(int $slotId, object $client): int
    {
        return DB::transaction(function () use ($slotId, $client) {
            $slot = DB::table('availability_slots')->where('id', $slotId)->lockForUpdate()->first();
            abort_unless($slot, 404);
            abort_unless($slot->status === 'open' && $slot->starts_at > now()->addMinutes(30), 409, 'This time is no longer available.');
            abort_if((int) $slot->user_id === (int) $client->id, 403, 'You cannot book your own slot.');
            $base = (int) $slot->fee_minor;
            $platform = Payments::platformFee($base);
            DB::table('availability_slots')->where('id', $slotId)->update(['status' => 'reserved', 'updated_at' => now()]);
            $terms = 'Refund and cancellation terms have not been approved by the platform owner. Under simulation, cancellations and disagreements are decided by an administrator.';
            $expires = now()->addMinutes((int) config('workspace.reservation_minutes'));
            $booking = DB::table('bookings')->insertGetId(['availability_slot_id' => $slotId, 'client_id' => $client->id, 'lawyer_id' => $slot->user_id, 'starts_at' => $slot->starts_at,
                'ends_at' => $slot->ends_at, 'mode' => $slot->mode, 'fee_minor' => $base, 'tax_minor' => Payments::taxFor($base), 'platform_fee_minor' => $platform, 'lawyer_net_minor' => $base - $platform,
                'terms' => $terms, 'status' => 'pending_payment', 'reservation_expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);
            $order = Payments::order('booking', $client->id, null, $booking, $base, ['slot' => $slotId, 'starts_at' => $slot->starts_at, 'ends_at' => $slot->ends_at, 'mode' => $slot->mode, 'terms' => $terms], $expires);
            DB::table('bookings')->where('id', $booking)->update(['payment_order_id' => $order->id]);
            Audit::record($client->id, 'booking.reserved', 'booking', $booking);

            return $booking;
        });
    }

    public static function confirmBooking(object $order): bool
    {
        $booking = DB::table('bookings')->where('id', $order->subject_id)->lockForUpdate()->first();
        $slot = $booking ? DB::table('availability_slots')->where('id', $booking->availability_slot_id)->lockForUpdate()->first() : null;
        if (! $booking || $booking->status !== 'pending_payment' || $booking->reservation_expires_at <= now() || ! $slot || $slot->status !== 'reserved') {
            return false;
        }
        DB::table('bookings')->where('id', $booking->id)->update(['status' => 'confirmed', 'release_state' => 'held', 'updated_at' => now()]);
        DB::table('availability_slots')->where('id', $slot->id)->update(['status' => 'booked', 'updated_at' => now()]);
        self::post($booking->lawyer_id, 'held', 'booking_paid', $booking->lawyer_net_minor, "booking:{$booking->id}:held", $booking->id);
        Audit::record(null, 'booking.confirmed', 'booking', $booking->id);
        Notices::send($booking->client_id, "booking.confirmed.{$booking->id}", 'Your consultation is confirmed.', '/bookings');
        Notices::send($booking->lawyer_id, "booking.new.{$booking->id}", 'A new paid consultation was booked.', '/bookings');
        if (in_array($booking->mode, MeetLinks::MODES, true) && MeetLinks::enabled()) {
            CreateMeetLink::dispatch($booking->id)->afterCommit();
        }

        return true;
    }

    public static function releaseReservation(object $order, string $status): void
    {
        $booking = DB::table('bookings')->where('id', $order->subject_id)->lockForUpdate()->first();
        if ($booking && $booking->status === 'pending_payment') {
            DB::table('bookings')->where('id', $booking->id)->update(['status' => $status, 'updated_at' => now()]);
            DB::table('availability_slots')->where(['id' => $booking->availability_slot_id, 'status' => 'reserved'])->update(['status' => 'open', 'updated_at' => now()]);
        }
    }

    public static function expireReservations(): int
    {
        $count = 0;
        foreach (DB::table('bookings')->where('status', 'pending_payment')->where('reservation_expires_at', '<=', now())->pluck('id') as $id) {
            DB::transaction(function () use ($id, &$count) {
                $booking = DB::table('bookings')->where('id', $id)->lockForUpdate()->first();
                if (! $booking || $booking->status !== 'pending_payment') {
                    return;
                }
                $order = DB::table('payment_orders')->where('id', $booking->payment_order_id)->lockForUpdate()->first();
                if ($order && $order->status === 'created') {
                    DB::table('payment_orders')->where('id', $order->id)->update(['status' => 'expired', 'updated_at' => now()]);
                }
                DB::table('bookings')->where('id', $id)->update(['status' => 'expired', 'updated_at' => now()]);
                DB::table('availability_slots')->where(['id' => $booking->availability_slot_id, 'status' => 'reserved'])->update(['status' => 'open', 'updated_at' => now()]);
                $count++;
            });
        }

        return $count;
    }

    // ---- completion and release (TX-01 / TX-03) ---------------------------------

    public static function respond(int $bookingId, object $user, string $response): string
    {
        return DB::transaction(function () use ($bookingId, $user, $response) {
            $booking = DB::table('bookings')->where('id', $bookingId)->lockForUpdate()->first();
            abort_unless($booking && in_array($user->id, [$booking->client_id, $booking->lawyer_id]), 404);
            abort_unless($booking->status === 'confirmed', 409, 'This booking is not awaiting completion.');
            abort_unless($booking->ends_at <= now(), 409, 'Completion can be recorded after the scheduled time.');
            $column = (int) $user->id === (int) $booking->lawyer_id ? 'lawyer_response' : 'client_response';
            abort_if($booking->{$column}, 409, 'Your response was already recorded and cannot be changed.');
            DB::table('bookings')->where('id', $bookingId)->update([$column => $response, 'updated_at' => now()]);
            Audit::record($user->id, 'booking.response', 'booking', $bookingId);
            $booking = DB::table('bookings')->find($bookingId);
            if (! $booking->client_response || ! $booking->lawyer_response) {
                return 'waiting';
            }
            if ($booking->client_response === 'completed' && $booking->lawyer_response === 'completed' && ! self::refundOpen($bookingId)) {
                self::release($booking);

                return 'released';
            }
            DB::table('bookings')->where('id', $bookingId)->update(['status' => 'needs_resolution', 'release_state' => 'frozen', 'updated_at' => now()]);
            Audit::record(null, 'booking.needs_resolution', 'booking', $bookingId);

            return 'needs_resolution';
        });
    }

    private static function refundOpen(int $bookingId): bool
    {
        return DB::table('refunds')->where('booking_id', $bookingId)->whereIn('status', ['requested', 'approved'])->exists();
    }

    public static function release(object $booking): void
    {
        if (in_array($booking->release_state, ['released', 'refunded'], true) || self::refundOpen($booking->id)) {
            return;
        }
        self::post($booking->lawyer_id, 'held', 'release_out', -$booking->lawyer_net_minor, "booking:{$booking->id}:release-out", $booking->id);
        self::post($booking->lawyer_id, 'available', 'release_in', $booking->lawyer_net_minor, "booking:{$booking->id}:release-in", $booking->id);
        DB::table('bookings')->where('id', $booking->id)->update(['status' => 'completed', 'release_state' => 'released', 'updated_at' => now()]);
        Audit::record(null, 'booking.released', 'booking', $booking->id);
        Notices::send($booking->lawyer_id, "booking.released.{$booking->id}", 'Earnings from a completed consultation are now available.', '/earnings');
    }

    public static function resolve(int $bookingId, string $decision, string $note, object $admin): void
    {
        DB::transaction(function () use ($bookingId, $decision, $note, $admin) {
            $booking = DB::table('bookings')->where('id', $bookingId)->lockForUpdate()->first();
            abort_unless($booking && in_array($booking->status, ['needs_resolution', 'cancelled'], true), 409, 'This booking is not awaiting a decision.');
            DB::table('bookings')->where('id', $bookingId)->update(['resolution_note' => $note, 'updated_at' => now()]);
            Audit::record($admin->id, 'booking.resolved_'.$decision, 'booking', $bookingId);
            if ($decision === 'release') {
                DB::table('refunds')->where('booking_id', $bookingId)->whereIn('status', ['requested', 'approved'])->update(['status' => 'rejected', 'decided_by' => $admin->id, 'updated_at' => now()]);
                self::release(DB::table('bookings')->find($bookingId));
            } else {
                self::approveRefund(self::requestRefund($booking->payment_order_id, $bookingId, 'Administrator decision: '.$note, $admin->id), $admin);
            }
        });
    }

    // ---- refunds (TX-01 / SA-04): approval and the provider refund are separate states ----

    public static function requestRefund(int $orderId, ?int $bookingId, string $reason, ?int $by): int
    {
        $order = DB::table('payment_orders')->where('id', $orderId)->lockForUpdate()->first();
        abort_unless($order && in_array($order->status, ['paid', 'exception'], true), 409, 'Only a paid order can be refunded.');
        $existing = DB::table('refunds')->where('payment_order_id', $orderId)->first();
        if ($existing) {
            abort_if($existing->status === 'processed', 409, 'This order was already refunded.');
            if ($existing->status === 'rejected') {
                DB::table('refunds')->where('id', $existing->id)->update(['status' => 'requested', 'reason' => mb_substr($reason, 0, 250), 'updated_at' => now()]);
            }

            return (int) $existing->id;
        }
        if ($bookingId) {
            DB::table('bookings')->where(['id' => $bookingId, 'release_state' => 'held'])->update(['release_state' => 'frozen', 'updated_at' => now()]);
        }
        $id = DB::table('refunds')->insertGetId(['payment_order_id' => $orderId, 'booking_id' => $bookingId, 'amount_minor' => $order->amount_minor, 'reason' => mb_substr($reason, 0, 250),
            'status' => 'requested', 'requested_by' => $by, 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($by, 'refund.requested', 'refund', $id, $order->practice_id);

        return $id;
    }

    public static function approveRefund(int $refundId, object $admin): void
    {
        $refund = DB::table('refunds')->where('id', $refundId)->lockForUpdate()->first();
        abort_unless($refund && $refund->status === 'requested', 409, 'This refund is not awaiting approval.');
        DB::table('refunds')->where('id', $refundId)->update(['status' => 'approved', 'decided_by' => $admin->id, 'updated_at' => now()]);
        Audit::record($admin->id, 'refund.approved', 'refund', $refundId);
    }

    public static function rejectRefund(int $refundId, object $admin): void
    {
        $refund = DB::table('refunds')->where('id', $refundId)->lockForUpdate()->first();
        abort_unless($refund && $refund->status === 'requested', 409, 'This refund is not awaiting a decision.');
        DB::table('refunds')->where('id', $refundId)->update(['status' => 'rejected', 'decided_by' => $admin->id, 'updated_at' => now()]);
        if ($refund->booking_id) {
            DB::table('bookings')->where(['id' => $refund->booking_id])->whereIn('status', ['cancelled', 'confirmed'])->update(['status' => 'needs_resolution', 'updated_at' => now()]);
        }
        Audit::record($admin->id, 'refund.rejected', 'refund', $refundId);
    }

    public static function processRefund(int $refundId, object $admin): void
    {
        DB::transaction(function () use ($refundId, $admin) {
            $refund = DB::table('refunds')->where('id', $refundId)->lockForUpdate()->first();
            abort_unless($refund && $refund->status === 'approved', 409, 'Approve the refund before sending it to the provider.');
            $order = DB::table('payment_orders')->where('id', $refund->payment_order_id)->lockForUpdate()->first();
            $booking = $refund->booking_id ? DB::table('bookings')->where('id', $refund->booking_id)->lockForUpdate()->first() : null;
            // A late payment for a slot that was never confirmed credited nobody: refund the payer and leave the lawyer and the slot alone.
            if ($booking && ! DB::table('ledger_entries')->where('reference', "booking:{$booking->id}:held")->exists()) {
                $booking = null;
            }
            $released = $booking && DB::table('ledger_entries')->where('reference', "booking:{$booking->id}:release-in")->exists();
            if ($booking && $released) {
                $balance = self::balances($booking->lawyer_id);
                abort_if($balance['available'] < $booking->lawyer_net_minor, 409, 'These earnings were already released and partly paid out. This needs manual reconciliation.');
                self::post($booking->lawyer_id, 'available', 'refund_reversal', -$booking->lawyer_net_minor, "booking:{$booking->id}:refund-available", $booking->id);
            } elseif ($booking && $booking->release_state !== 'refunded') {
                self::post($booking->lawyer_id, 'held', 'refund_reversal', -$booking->lawyer_net_minor, "booking:{$booking->id}:refund-held", $booking->id);
            }
            $result = Payments::gateway()->refund($order->provider_ref, (int) $refund->amount_minor);
            abort_unless($result['status'] === 'processed', 502, 'The provider did not confirm the refund. It stays approved and can be retried.');
            DB::table('refunds')->where('id', $refundId)->update(['status' => 'processed', 'provider_ref' => $result['ref'], 'updated_at' => now()]);
            DB::table('payment_orders')->where('id', $order->id)->update(['status' => 'refunded', 'updated_at' => now()]);
            if ($booking) {
                DB::table('bookings')->where('id', $booking->id)->update(['status' => 'refunded', 'release_state' => 'refunded', 'updated_at' => now()]);
                DB::table('availability_slots')->where('id', $booking->availability_slot_id)->where('status', 'booked')->update(['status' => 'cancelled', 'updated_at' => now()]);
                Notices::send($booking->client_id, "refund.done.{$booking->id}", 'Your refund was processed.', '/bookings');
                Notices::send($booking->lawyer_id, "refund.lawyer.{$booking->id}", 'A consultation was refunded to the client.', '/bookings');
            } else {
                Notices::send($order->payer_id, "refund.done.o{$order->id}", 'Your refund was processed.', '/payments/'.$order->provider_ref.'/receipt');
            }
            Audit::record($admin->id, 'refund.processed', 'refund', $refundId, $order->practice_id);
        });
    }

    public static function cancel(int $bookingId, object $user, string $reason): void
    {
        DB::transaction(function () use ($bookingId, $user, $reason) {
            $booking = DB::table('bookings')->where('id', $bookingId)->lockForUpdate()->first();
            abort_unless($booking && in_array($user->id, [$booking->client_id, $booking->lawyer_id]), 404);
            abort_unless($booking->status === 'confirmed' && $booking->starts_at > now(), 409, 'Only an upcoming confirmed booking can be cancelled.');
            DB::table('bookings')->where('id', $bookingId)->update(['status' => 'cancelled', 'release_state' => 'frozen', 'updated_at' => now()]);
            self::requestRefund($booking->payment_order_id, $bookingId, ((int) $user->id === (int) $booking->lawyer_id ? 'Cancelled by the lawyer: ' : 'Cancelled by the client: ').$reason, $user->id);
            Audit::record($user->id, 'booking.cancelled', 'booking', $bookingId);
            $other = (int) $user->id === (int) $booking->lawyer_id ? $booking->client_id : $booking->lawyer_id;
            Notices::send($other, "booking.cancelled.$bookingId", 'A consultation was cancelled and is awaiting an administrator decision.', '/bookings');
        });
    }

    // ---- beneficiary and payouts (TX-03) ------------------------------------------

    public static function saveBeneficiary(object $user, string $holder, string $account, string $ifsc): void
    {
        DB::table('beneficiaries')->updateOrInsert(['user_id' => $user->id], ['holder_name' => $holder, 'ifsc' => strtoupper($ifsc), 'account_encrypted' => Crypt::encryptString($account),
            'account_masked' => str_repeat('•', max(0, strlen($account) - 4)).substr($account, -4), 'status' => Payments::enabled() ? 'verified' : 'pending',
            'verified_at' => Payments::enabled() ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($user->id, 'beneficiary.saved', 'beneficiary', $user->id);
    }

    public static function withdraw(object $user, int $amount, string $key): int
    {
        return DB::transaction(function () use ($user, $amount, $key) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $existing = DB::table('payouts')->where('idempotency_key', $key)->first();
            if ($existing) {
                abort_unless((int) $existing->user_id === (int) $user->id, 404);

                return (int) $existing->id;
            }
            abort_if(DB::table('payout_holds')->where('user_id', $user->id)->exists(), 409, 'Payouts for this account are on hold. Contact support.');
            $beneficiary = DB::table('beneficiaries')->where(['user_id' => $user->id, 'status' => 'verified'])->first();
            abort_unless($beneficiary, 409, 'Add and verify a bank account first.');
            abort_unless($amount > 0 && $amount <= self::balances($user->id)['available'], 409, 'The amount is more than your available earnings.');
            $id = DB::table('payouts')->insertGetId(['user_id' => $user->id, 'amount_minor' => $amount, 'status' => 'requested', 'idempotency_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
            self::post($user->id, 'available', 'payout_reserve_out', -$amount, "payout:$id:reserve-out", null, $id);
            self::post($user->id, 'reserved', 'payout_reserve_in', $amount, "payout:$id:reserve-in", null, $id);
            $result = Payments::gateway()->payout(Crypt::decryptString($beneficiary->account_encrypted), $beneficiary->ifsc, $amount, $key);
            self::settlePayout($id, $result['status'], $result['ref']);
            Audit::record($user->id, 'payout.requested', 'payout', $id);

            return $id;
        });
    }

    // ---- administrator payout controls (PAY-21): every action is audited and carries a reason ----

    public static function holdPayouts(int $userId, string $reason, object $admin): void
    {
        DB::table('payout_holds')->updateOrInsert(['user_id' => $userId], ['reason' => mb_substr($reason, 0, 300), 'held_by' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($admin->id, 'payout.hold_set', 'user', $userId);
    }

    public static function releaseHold(int $userId, object $admin): void
    {
        abort_unless(DB::table('payout_holds')->where('user_id', $userId)->delete() > 0, 409, 'No hold is set for this account.');
        Audit::record($admin->id, 'payout.hold_released', 'user', $userId);
    }

    /** Settles a payout whose outcome the provider reported only later. Needs a reason so the audit trail says why. */
    public static function reconcilePayout(int $id, string $outcome, ?string $note, object $admin): void
    {
        DB::transaction(function () use ($id, $outcome, $note, $admin) {
            self::settlePayout($id, $outcome);
            DB::table('payouts')->where('id', $id)->update(['resolution_note' => $note ? mb_substr($note, 0, 300) : null, 'resolved_by' => $admin->id, 'updated_at' => now()]);
            Audit::record($admin->id, 'payout.reconciled_'.$outcome, 'payout', $id);
        });
    }

    /** Sends a failed payout again from the lawyer's returned balance. The key makes repeated clicks return the same retry. */
    public static function retryPayout(int $id, object $admin): int
    {
        $payout = DB::table('payouts')->find($id);
        abort_unless($payout && $payout->status === 'failed', 409, 'Only a failed payout can be retried.');
        $retry = self::withdraw((object) ['id' => $payout->user_id], (int) $payout->amount_minor, 'admin-retry:'.$id);
        Audit::record($admin->id, 'payout.retried', 'payout', $id);

        return $retry;
    }

    public static function settlePayout(int $id, string $status, ?string $ref = null): void
    {
        $payout = DB::table('payouts')->where('id', $id)->lockForUpdate()->first();
        abort_unless($payout && in_array($payout->status, ['requested', 'unknown'], true), 409, 'This payout is already settled.');
        DB::table('payouts')->where('id', $id)->update(['status' => $status, 'provider_ref' => $ref ?? $payout->provider_ref, 'updated_at' => now()]);
        if ($status === 'paid') {
            self::post($payout->user_id, 'reserved', 'payout_out', -$payout->amount_minor, "payout:$id:paid-reserved", null, $id);
            self::post($payout->user_id, 'paid_out', 'payout_done', $payout->amount_minor, "payout:$id:paid", null, $id);
        } elseif ($status === 'failed') {
            self::post($payout->user_id, 'reserved', 'payout_failed_out', -$payout->amount_minor, "payout:$id:failed-reserved", null, $id);
            self::post($payout->user_id, 'available', 'payout_failed_in', $payout->amount_minor, "payout:$id:failed-available", null, $id);
        }
        // An unknown outcome keeps the amount reserved until an administrator reconciles it with the provider.
        if (in_array($status, ['paid', 'failed'], true)) {
            Notices::send($payout->user_id, "payout.$id.$status", $status === 'paid' ? 'Your withdrawal was paid.' : 'Your withdrawal failed. The amount is available again.', '/earnings');
        }
    }
}
