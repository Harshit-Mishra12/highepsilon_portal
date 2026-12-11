<?php

namespace HighEpsilon\Platform\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PracticeController extends Controller
{
    public function show(Request $request, int $id)
    {
        $user = $request->user();
        $membership = DB::table('memberships')->where(['practice_id' => $id, 'user_id' => $user->id, 'status' => 'active'])->first();
        abort_unless($membership, 404);
        abort_unless($user->account_type === 'lawyer' && in_array($membership->role, ['firm_administrator', 'senior_lawyer', 'junior_lawyer']), 403);
        abort_unless(DB::table('lawyer_applications')->where(['user_id' => $user->id, 'status' => 'approved'])->exists(), 403, 'Approved professional credentials are required.');
        $entitlement = DB::table('practice_entitlements')->where('practice_id', $id)->whereNotNull('verified_payment_reference')
            ->where('starts_at', '<=', now())->where('expires_at', '>', now())->first();
        abort_unless($entitlement, 403, 'An eligible verified practice plan is required.');
        $used = DB::table('memberships')->where(['practice_id' => $id, 'status' => 'active'])
            ->whereIn('role', ['firm_administrator', 'senior_lawyer', 'junior_lawyer'])->count();
        abort_if($used > $entitlement->lawyer_seats, 403, 'Lawyer seat capacity must be resolved.');

        return response()->json(['practice' => DB::table('practices')->find($id), 'membership' => $membership]);
    }
}
