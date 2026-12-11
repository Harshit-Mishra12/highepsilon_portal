<?php

namespace App\Http\Controllers;

use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Notifications\AccountLink;
use HighEpsilon\Platform\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PL-01/SA-05 deletion requests. Completing a request closes the account, signs it out everywhere, revokes its access paths and hides
 * public listings. Erasure or anonymisation of retained records follows the owner-approved retention policy, which is not yet published,
 * so records are retained and the resolution must say what was done.
 */
class LifecycleController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['status' => 'nullable|in:requested,verified,completed,rejected']);
        $requests = DB::table('deletion_requests')->join('users', 'users.id', '=', 'deletion_requests.user_id')->where('deletion_requests.status', $data['status'] ?? 'verified')
            ->orderBy('deletion_requests.created_at')->select('deletion_requests.*', 'users.name', 'users.email', 'users.account_type', 'users.account_status', 'users.public_id')
            ->paginate(30)->withQueryString();

        return view('governance.deletions', ['requests' => $requests, 'status' => $data['status'] ?? 'verified']);
    }

    public function decide(Request $request, int $id)
    {
        $data = $request->validate(['decision' => 'required|in:completed,rejected', 'resolution' => 'required|string|min:10|max:2000']);
        $user = DB::transaction(function () use ($request, $id, $data) {
            $record = DB::table('deletion_requests')->where('id', $id)->lockForUpdate()->first();
            abort_unless($record, 404);
            abort_unless($record->status === 'verified', 409, 'Only verified requests can be processed.');
            $user = DB::table('users')->where('id', $record->user_id)->lockForUpdate()->first();
            abort_if($user->account_type === 'admin', 409);
            DB::table('deletion_requests')->where('id', $id)->update(['status' => $data['decision'], 'resolution' => $data['resolution'], 'processed_by' => $request->user()->id,
                'processed_at' => now(), 'updated_at' => now()]);
            if ($data['decision'] === 'completed') {
                DB::table('users')->where('id', $user->id)->update(['account_status' => 'closed', 'remember_token' => null, 'pending_email' => null, 'updated_at' => now()]);
                DB::table('sessions')->where('user_id', $user->id)->delete();
                DB::table('personal_access_tokens')->where(['tokenable_type' => User::class, 'tokenable_id' => $user->id])->delete();
                DB::table('file_shares')->where('recipient_user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
                DB::table('lawyer_profiles')->where('user_id', $user->id)->update(['visible' => false, 'updated_at' => now()]);
                DB::table('availability_slots')->where('user_id', $user->id)->where('status', 'open')->update(['status' => 'cancelled', 'updated_at' => now()]);
                DB::table('conversation_members')->where('user_id', $user->id)->update(['active' => false, 'updated_at' => now()]);
                DB::table('account_actions')->insert(['user_id' => $user->id, 'actor_id' => $request->user()->id, 'previous_status' => $user->account_status, 'status' => 'closed',
                    'reason' => 'Deletion request '.$id.': '.$data['resolution'], 'created_at' => now()]);
            }
            Audit::record($request->user()->id, 'account.deletion_'.$data['decision'], 'deletion_request', $id);

            return $user;
        });
        try {
            User::find($user->id)?->notify(new AccountLink($data['decision'] === 'completed' ? 'Your account was closed' : 'Your deletion request was not completed',
                $data['decision'] === 'completed' ? 'Your account deletion request was processed and the account is closed.' : 'Your deletion request was reviewed and not completed. Contact support for details.', null, null));
        } catch (\Throwable) {
        }

        return back()->with('status', $data['decision'] === 'completed' ? 'Account closed, sessions revoked and access paths removed.' : 'Request rejected.');
    }
}
