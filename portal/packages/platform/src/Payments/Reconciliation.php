<?php

namespace HighEpsilon\Platform\Payments;

use Illuminate\Support\Facades\DB;

/**
 * PAY-22: checks that the platform's own records agree with each other (orders, bookings, ledger, refunds, payouts, provider events).
 * Every finding names the record so an administrator can open it. Comparing against the PROVIDER's settlement file needs the
 * owner-supplied ICICI statement format (OI-1) and is not done here: a clean result means "internally consistent", not "matches the bank".
 */
final class Reconciliation
{
    /** @return list<array{check:string,severity:string,count:int,items:list<string>}> */
    public static function run(int $limit = 25): array
    {
        $out = [];
        $add = function (string $check, string $severity, $rows, callable $label) use (&$out, $limit) {
            $rows = collect($rows);
            $out[] = ['check' => $check, 'severity' => $severity, 'count' => $rows->count(), 'items' => $rows->take($limit)->map($label)->values()->all()];
        };

        $add('Order amount is base plus tax', 'fail', DB::table('payment_orders')->whereRaw('amount_minor <> base_minor + tax_minor')->get(), fn ($o) => "order {$o->provider_ref}");
        $add('Booking lawyer net equals fee minus platform fee', 'fail', DB::table('bookings')->whereRaw('lawyer_net_minor <> fee_minor - platform_fee_minor')->get(), fn ($b) => "booking #{$b->id}");

        $add('Confirmed booking has its held-earnings posting', 'fail',
            DB::table('bookings')->whereIn('status', ['confirmed', 'completed', 'needs_resolution', 'cancelled', 'refunded'])
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ledger_entries')->whereColumn('ledger_entries.booking_id', 'bookings.id')->where('ledger_entries.kind', 'booking_paid'))->get(), fn ($b) => "booking #{$b->id}");

        $add('Released booking has release postings', 'fail',
            DB::table('bookings')->where('release_state', 'released')->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ledger_entries')->whereColumn('ledger_entries.booking_id', 'bookings.id')->where('ledger_entries.kind', 'release_in'))->get(), fn ($b) => "booking #{$b->id}");

        $add('Release posting without a released booking', 'fail',
            DB::table('ledger_entries')->where('kind', 'release_in')->join('bookings', 'bookings.id', '=', 'ledger_entries.booking_id')->whereNotIn('bookings.release_state', ['released', 'refunded'])->select('ledger_entries.*')->get(), fn ($l) => "ledger {$l->reference}");

        $add('No negative balance in any bucket', 'fail',
            DB::table('ledger_entries')->groupBy('user_id', 'bucket')->havingRaw('sum(amount_minor) < 0')->selectRaw('user_id, bucket, sum(amount_minor) as total')->get(), fn ($r) => "user #{$r->user_id} {$r->bucket} = {$r->total}");

        $add('Processed refund marks its order refunded', 'fail',
            DB::table('refunds')->where('refunds.status', 'processed')->join('payment_orders', 'payment_orders.id', '=', 'refunds.payment_order_id')->where('payment_orders.status', '<>', 'refunded')->select('refunds.*')->get(), fn ($r) => "refund #{$r->id}");

        $add('Refunded order has a processed refund', 'fail',
            DB::table('payment_orders')->where('status', 'refunded')->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('refunds')->whereColumn('refunds.payment_order_id', 'payment_orders.id')->where('refunds.status', 'processed'))->get(), fn ($o) => "order {$o->provider_ref}");

        $add('Paid payout has its paid-out posting', 'fail',
            DB::table('payouts')->where('status', 'paid')->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ledger_entries')->whereColumn('ledger_entries.payout_id', 'payouts.id')->where('ledger_entries.kind', 'payout_done'))->get(), fn ($p) => "payout #{$p->id}");

        // Money reserved for payouts must equal the open (requested or unknown) payouts of that lawyer.
        $reserved = DB::table('ledger_entries')->where('bucket', 'reserved')->groupBy('user_id')->selectRaw('user_id, sum(amount_minor) as total')->pluck('total', 'user_id');
        $open = DB::table('payouts')->whereIn('status', ['requested', 'unknown'])->groupBy('user_id')->selectRaw('user_id, sum(amount_minor) as total')->pluck('total', 'user_id');
        $diff = collect($reserved->keys())->merge($open->keys())->unique()->filter(fn ($id) => (int) ($reserved[$id] ?? 0) !== (int) ($open[$id] ?? 0));
        $add('Reserved earnings equal open payouts', 'fail', $diff, fn ($id) => "user #$id reserved ".(int) ($reserved[$id] ?? 0).' vs open payouts '.(int) ($open[$id] ?? 0));

        $add('Paid order has an applied provider event', 'warn',
            DB::table('payment_orders')->where('status', 'paid')->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('payment_events')->whereColumn('payment_events.payment_order_id', 'payment_orders.id')->where('payment_events.result', 'applied'))->get(), fn ($o) => "order {$o->provider_ref}");

        $add('Provider events that were rejected or matched no order', 'warn',
            DB::table('payment_events')->whereIn('result', ['rejected_amount', 'unknown_order'])->orderByDesc('id')->get(), fn ($e) => "event {$e->provider_event_id} ({$e->result})");

        $add('Paid orders waiting for a decision (exception)', 'warn', DB::table('payment_orders')->where('status', 'exception')->get(), fn ($o) => "order {$o->provider_ref}");

        return $out;
    }

    public static function problems(array $report): int
    {
        return array_sum(array_map(fn ($r) => $r['count'], $report));
    }
}
