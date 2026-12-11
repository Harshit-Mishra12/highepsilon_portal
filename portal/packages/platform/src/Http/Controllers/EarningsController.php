<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Payments\Settlement;
use HighEpsilon\Platform\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** LW-06 earnings: held, available, reserved and paid-out values come from the ledger only. */
class EarningsController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->account_type === 'lawyer', 403);
        $ledger = DB::table('ledger_entries')->where('user_id', $user->id)->orderByDesc('id')->paginate(15);

        return view('platform::earnings', ['balances' => Settlement::balances($user->id), 'ledger' => $ledger, 'beneficiary' => DB::table('beneficiaries')->where('user_id', $user->id)->first(['holder_name', 'ifsc', 'account_masked', 'status']),
            'payouts' => DB::table('payouts')->where('user_id', $user->id)->orderByDesc('id')->limit(20)->get(), 'enabled' => Payments::enabled(), 'token' => (string) Str::uuid()]);
    }

    public function beneficiary(Request $request)
    {
        abort_unless($request->user()->account_type === 'lawyer', 403);
        $data = $request->validate(['holder_name' => 'required|string|max:120', 'account_number' => ['required', 'regex:/^\d{9,18}$/'], 'ifsc' => ['required', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/']]);
        Settlement::saveBeneficiary($request->user(), $data['holder_name'], $data['account_number'], $data['ifsc']);

        return back()->with('status', Payments::enabled() ? 'Bank account saved and verified (simulated verification).' : 'Bank account saved. It must be verified by the provider before payouts.');
    }

    public function withdraw(Request $request)
    {
        abort_unless($request->user()->account_type === 'lawyer' && Payments::enabled(), 403);
        $data = $request->validate(['amount' => 'required', 'token' => 'required|uuid']);
        $id = Settlement::withdraw($request->user(), Money::minor((string) $data['amount']), $data['token']);
        $status = DB::table('payouts')->where('id', $id)->value('status');

        return back()->with('status', match ($status) {
            'paid' => 'Withdrawal paid (simulated).', 'failed' => 'The provider rejected the payout. The amount is available again.',
            default => 'The payout outcome is not confirmed yet. The amount stays reserved until it is reconciled.',
        });
    }
}
