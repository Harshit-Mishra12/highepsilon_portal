<?php

namespace App\Http\Controllers;

use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Payments\Reconciliation;
use HighEpsilon\Platform\Payments\Settlement;
use HighEpsilon\Platform\Support\AdminAccess;
use HighEpsilon\Platform\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PAY-20 refund queue, PAY-21 payouts and holds, PAY-22 reconciliation, ADM-02 CSV reports. Finance screens need manage_refunds;
 * the account and practice reports need manage_accounts. Every export is audited and nothing here shows bank account numbers.
 */
class FinanceController extends Controller
{
    private const REPORTS = [
        'orders' => ['manage_refunds', 'Payment orders'], 'refunds' => ['manage_refunds', 'Refunds'], 'payouts' => ['manage_refunds', 'Payouts'], 'ledger' => ['manage_refunds', 'Earnings ledger'],
        'accounts' => ['manage_accounts', 'Accounts'], 'practices' => ['manage_accounts', 'Practices'],
    ];

    // ---- PAY-20 -------------------------------------------------------------------

    public function refunds(Request $request)
    {
        $f = $request->validate(['status' => 'nullable|in:requested,approved,processed,rejected']);
        $refunds = DB::table('refunds')->join('payment_orders', 'payment_orders.id', '=', 'refunds.payment_order_id')->join('users', 'users.id', '=', 'payment_orders.payer_id')
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('refunds.status', $v))
            ->select('refunds.*', 'payment_orders.provider_ref', 'payment_orders.purpose', 'users.name as payer_name')
            ->orderByRaw("case refunds.status when 'requested' then 0 when 'approved' then 1 else 2 end")->orderByDesc('refunds.id')->paginate(30)->withQueryString();
        $counts = DB::table('refunds')->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status');

        return view('finance.refunds', ['refunds' => $refunds, 'counts' => $counts, 'filters' => $f, 'simulated' => Payments::simulated()]);
    }

    // ---- PAY-21 -------------------------------------------------------------------

    public function payouts(Request $request)
    {
        $f = $request->validate(['status' => 'nullable|in:requested,paid,failed,unknown']);
        $payouts = DB::table('payouts')->join('users', 'users.id', '=', 'payouts.user_id')->leftJoin('payout_holds', 'payout_holds.user_id', '=', 'payouts.user_id')
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('payouts.status', $v))
            ->select('payouts.*', 'users.name', 'users.email', 'payout_holds.reason as hold_reason')
            ->orderByRaw("case payouts.status when 'unknown' then 0 when 'failed' then 1 when 'requested' then 2 else 3 end")->orderByDesc('payouts.id')->paginate(30)->withQueryString();
        $holds = DB::table('payout_holds')->join('users', 'users.id', '=', 'payout_holds.user_id')->select('payout_holds.*', 'users.name', 'users.email')->orderByDesc('payout_holds.id')->get();

        return view('finance.payouts', ['payouts' => $payouts, 'holds' => $holds, 'filters' => $f, 'simulated' => Payments::simulated()]);
    }

    public function reconcilePayout(Request $request, int $payout)
    {
        $d = $request->validate(['outcome' => 'required|in:paid,failed', 'note' => 'nullable|string|max:300']);
        Settlement::reconcilePayout($payout, $d['outcome'], $d['note'] ?? null, $request->user());

        return back()->with('status', 'Payout reconciled as '.$d['outcome'].'.');
    }

    public function retryPayout(Request $request, int $payout)
    {
        $id = Settlement::retryPayout($payout, $request->user());

        return back()->with('status', "Retry recorded as payout #$id. Check its outcome below.");
    }

    public function hold(Request $request, int $user)
    {
        $d = $request->validate(['reason' => 'required|string|min:5|max:300']);
        abort_unless(DB::table('users')->where('id', $user)->whereIn('account_type', ['lawyer', 'staff'])->exists(), 404);
        Settlement::holdPayouts($user, $d['reason'], $request->user());

        return back()->with('status', 'Payouts for this account are on hold. The lawyer keeps the balance and can not withdraw it.');
    }

    public function releaseHold(Request $request, int $user)
    {
        Settlement::releaseHold($user, $request->user());

        return back()->with('status', 'Hold released.');
    }

    // ---- PAY-22 -------------------------------------------------------------------

    public function reconciliation()
    {
        $report = Reconciliation::run();

        return view('finance.reconciliation', ['report' => $report, 'problems' => Reconciliation::problems($report), 'simulated' => Payments::simulated()]);
    }

    // ---- ADM-02 -------------------------------------------------------------------

    public function reports(Request $request)
    {
        $reports = collect(self::REPORTS)->filter(fn ($r) => AdminAccess::can($request->user(), $r[0]))->map(fn ($r) => $r[1]);
        abort_if($reports->isEmpty(), 403);

        return view('finance.reports', ['reports' => $reports]);
    }

    public function export(Request $request, string $name)
    {
        abort_unless(isset(self::REPORTS[$name]) && AdminAccess::can($request->user(), self::REPORTS[$name][0]), 403);
        $f = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        $tz = config('workspace.display_timezone');
        $range = fn ($q, string $col) => $q->when($f['from'] ?? null, fn ($q, $v) => $q->where($col, '>=', Carbon::parse($v, $tz)->startOfDay()->utc()))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where($col, '<=', Carbon::parse($v, $tz)->endOfDay()->utc()));
        $inr = fn ($minor) => number_format(((int) $minor) / 100, 2, '.', '');
        Audit::record($request->user()->id, 'report.exported', 'report', $name);

        [$header, $query, $key, $map] = match ($name) {
            'orders' => [['reference', 'purpose', 'status', 'payer_id', 'payer_email', 'base_inr', 'tax_inr', 'amount_inr', 'currency', 'created_at_utc', 'paid_at_utc'],
                $range(DB::table('payment_orders')->join('users', 'users.id', '=', 'payment_orders.payer_id')->select('payment_orders.*', 'users.email as payer_email'), 'payment_orders.created_at'), 'payment_orders.id',
                fn ($o) => [$o->provider_ref, $o->purpose, $o->status, $o->payer_id, $o->payer_email, $inr($o->base_minor), $inr($o->tax_minor), $inr($o->amount_minor), $o->currency, $o->created_at, $o->paid_at]],
            'refunds' => [['id', 'order_reference', 'booking_id', 'amount_inr', 'status', 'reason', 'created_at_utc', 'updated_at_utc'],
                $range(DB::table('refunds')->join('payment_orders', 'payment_orders.id', '=', 'refunds.payment_order_id')->select('refunds.*', 'payment_orders.provider_ref'), 'refunds.created_at'), 'refunds.id',
                fn ($r) => [$r->id, $r->provider_ref, $r->booking_id, $inr($r->amount_minor), $r->status, $r->reason, $r->created_at, $r->updated_at]],
            'payouts' => [['id', 'user_id', 'amount_inr', 'status', 'provider_reference', 'resolution_note', 'created_at_utc'],
                $range(DB::table('payouts'), 'created_at'), 'id', fn ($p) => [$p->id, $p->user_id, $inr($p->amount_minor), $p->status, $p->provider_ref, $p->resolution_note, $p->created_at]],
            'ledger' => [['id', 'user_id', 'booking_id', 'payout_id', 'bucket', 'kind', 'amount_inr', 'reference', 'created_at_utc'],
                $range(DB::table('ledger_entries'), 'created_at'), 'id', fn ($l) => [$l->id, $l->user_id, $l->booking_id, $l->payout_id, $l->bucket, $l->kind, $inr($l->amount_minor), $l->reference, $l->created_at]],
            'accounts' => [['id', 'public_id', 'name', 'email', 'account_type', 'account_status', 'email_verified', 'created_at_utc'],
                $range(DB::table('users')->whereIn('account_type', ['lawyer', 'client', 'staff']), 'created_at'), 'id',
                fn ($u) => [$u->id, $u->public_id, $u->name, $u->email, $u->account_type, $u->account_status, $u->email_verified_at ? 'yes' : 'no', $u->created_at]],
            'practices' => [['id', 'name', 'owner_id', 'members', 'created_at_utc'],
                $range(DB::table('practices')->select('practices.*', DB::raw("(select count(*) from memberships where memberships.practice_id = practices.id and memberships.status = 'active') as members")), 'created_at'), 'id',
                fn ($p) => [$p->id, $p->name, $p->owner_id, $p->members, $p->created_at]],
        };
        $file = 'highepsilon-'.$name.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($header, $query, $key, $map) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header);
            $query->chunkById(500, function ($chunk) use ($out, $map) {
                foreach ($chunk as $row) {
                    fputcsv($out, array_map(fn ($v) => self::safe($v), $map($row)));
                }
            }, $key, str_contains($key, '.') ? substr($key, strrpos($key, '.') + 1) : $key);
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** A spreadsheet runs cells that start with = + - @ as formulas; prefix them so exported names can not carry one. */
    private static function safe(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && ! is_numeric($v) && str_contains('=+-@	
', $v[0]) ? "'".$v : $v;
    }
}
