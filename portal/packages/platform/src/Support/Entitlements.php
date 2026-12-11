<?php

namespace HighEpsilon\Platform\Support;

use HighEpsilon\Platform\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * SA-03 plan terms and seat capacity. One current term per practice, with an append-only history. A change never drops capacity
 * below the lawyer seats in use plus the seats reserved for pending invitations, and is made under a lock on the practice row
 * so it cannot race an invitation, acceptance or reactivation.
 */
final class Entitlements
{
    /** @return array{state:string,seats:?int,used:int,reserved:int,available:?int,starts_at:?string,expires_at:?string,days_left:?int,source:?string} */
    public static function capacity(int $practice): array
    {
        $record = DB::table('practice_entitlements')->where('practice_id', $practice)->first();
        $used = PracticeAccess::usedSeats($practice);
        $reserved = PracticeAccess::reservedSeats($practice);
        if (! $record) {
            return ['state' => 'none', 'seats' => null, 'used' => $used, 'reserved' => $reserved, 'available' => null, 'starts_at' => null, 'expires_at' => null, 'days_left' => null, 'source' => null];
        }
        $now = now();
        $state = $now->lt($record->starts_at) ? 'upcoming' : ($now->gte($record->expires_at) ? 'expired' : 'active');

        return ['state' => $state, 'seats' => (int) $record->lawyer_seats, 'used' => $used, 'reserved' => $reserved, 'available' => max(0, (int) $record->lawyer_seats - $used - $reserved),
            'starts_at' => $record->starts_at, 'expires_at' => $record->expires_at, 'days_left' => $state === 'active' ? (int) ceil($now->floatDiffInDays($record->expires_at)) : null, 'source' => $record->source];
    }

    /** Admin-recorded term. Needs the owner's approval switch and a reference to the payment that was verified outside the platform. */
    public static function record(User $actor, int $practice, int $seats, Carbon $expires, string $reference, string $reason): string
    {
        abort_unless(config('workspace.admin_plan_assignment'), 403, 'Recording plan terms by hand has not been approved for this service.');
        abort_unless($expires->isFuture(), 422, 'The term must end in the future.');

        return DB::transaction(function () use ($actor, $practice, $seats, $expires, $reference, $reason) {
            abort_unless(DB::table('practices')->where('id', $practice)->lockForUpdate()->exists(), 404);
            $committed = PracticeAccess::usedSeats($practice) + PracticeAccess::reservedSeats($practice);
            abort_if($seats < $committed, 409, "Cannot reduce to $seats seat(s): ".PracticeAccess::usedSeats($practice).' in use and '.PracticeAccess::reservedSeats($practice).' reserved for pending invitations. Deactivate members or cancel invitations first.');
            $existing = DB::table('practice_entitlements')->where('practice_id', $practice)->first();
            $action = ! $existing ? 'assigned' : ($seats > $existing->lawyer_seats ? 'upgraded' : ($seats < $existing->lawyer_seats ? 'downgraded' : 'renewed'));
            $starts = $existing && now()->lt($existing->expires_at) ? $existing->starts_at : now();
            $values = ['lawyer_seats' => $seats, 'verified_payment_reference' => $reference, 'source' => 'admin_recorded', 'starts_at' => $starts, 'expires_at' => $expires, 'updated_at' => now()];
            $existing
                ? DB::table('practice_entitlements')->where('practice_id', $practice)->update($values)
                : DB::table('practice_entitlements')->insert($values + ['practice_id' => $practice, 'created_at' => now()]);
            DB::table('practice_entitlement_history')->insert(['practice_id' => $practice, 'action' => $action, 'lawyer_seats' => $seats, 'starts_at' => $starts, 'expires_at' => $expires,
                'source' => 'admin_recorded', 'payment_reference' => $reference, 'actor_id' => $actor->id, 'reason' => $reason, 'created_at' => now()]);
            Audit::record($actor->id, 'plan.'.$action, 'practice', $practice);

            return $action;
        });
    }

    /** Why a plan with this many seats cannot be applied to the practice right now; null when it can. */
    public static function seatShortfall(int $practice, int $seats): ?string
    {
        $used = PracticeAccess::usedSeats($practice);
        $reserved = PracticeAccess::reservedSeats($practice);
        if ($seats >= $used + $reserved) {
            return null;
        }
        $has = "$used lawyer".($used === 1 ? '' : 's').($reserved ? " and $reserved pending invitation".($reserved === 1 ? '' : 's') : '');

        return "This plan has $seats lawyer seat".($seats === 1 ? '' : 's').", but your practice has $has. Choose a plan with at least ".($used + $reserved).' seats, or free a seat under Team & seats. You have not been charged.';
    }

    /**
     * Applies a verified plan payment: extends an active term or starts a new one. Returns false (the order becomes a paid exception
     * for refund) when the plan has fewer seats than are already in use or reserved, so a purchase can never strand members.
     * Checkout refuses such a plan up front; this still covers a team that grew while the payment was open.
     */
    public static function activatePaid(object $order): bool
    {
        $plan = DB::table('subscription_plans')->where('id', $order->subject_id)->first();
        if (! $plan || ! $order->practice_id) {
            return false;
        }
        DB::table('practices')->where('id', $order->practice_id)->lockForUpdate()->first();
        if (self::seatShortfall($order->practice_id, (int) $plan->lawyer_seats)) {
            return false;
        }
        $existing = DB::table('practice_entitlements')->where('practice_id', $order->practice_id)->first();
        $active = $existing && now()->lt($existing->expires_at);
        $starts = $active ? $existing->starts_at : now();
        $from = $active ? Carbon::parse($existing->expires_at) : now();
        $expires = $plan->term === 'yearly' ? $from->copy()->addYear() : $from->copy()->addMonth();
        $action = ! $existing ? 'assigned' : ($plan->lawyer_seats > $existing->lawyer_seats ? 'upgraded' : ($plan->lawyer_seats < $existing->lawyer_seats ? 'downgraded' : 'renewed'));
        $values = ['lawyer_seats' => $plan->lawyer_seats, 'verified_payment_reference' => $order->provider_ref, 'source' => 'simulated', 'starts_at' => $starts, 'expires_at' => $expires, 'updated_at' => now()];
        $existing
            ? DB::table('practice_entitlements')->where('practice_id', $order->practice_id)->update($values)
            : DB::table('practice_entitlements')->insert($values + ['practice_id' => $order->practice_id, 'created_at' => now()]);
        DB::table('practice_entitlement_history')->insert(['practice_id' => $order->practice_id, 'action' => $action, 'lawyer_seats' => $plan->lawyer_seats, 'starts_at' => $starts, 'expires_at' => $expires,
            'source' => 'simulated', 'payment_reference' => $order->provider_ref, 'actor_id' => $order->payer_id, 'reason' => 'Plan "'.$plan->name.'" paid through the payment simulator', 'created_at' => now()]);
        Audit::record($order->payer_id, 'plan.'.$action, 'practice', $order->practice_id);

        return true;
    }
}
