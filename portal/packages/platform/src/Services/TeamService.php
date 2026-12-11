<?php

namespace HighEpsilon\Platform\Services;

use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Notifications\TeamInvitation;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\PracticeAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

final class TeamService
{
    public function invite(User $actor, int $practice, string $email, string $role, array $permissions = []): int
    {
        return DB::transaction(function () use ($actor, $practice, $email, $role, $permissions) {
            DB::table('practices')->where('id', $practice)->lockForUpdate()->first();
            $member = PracticeAccess::membership($actor, $practice, true);
            PracticeAccess::require($member, 'manage_team');
            abort_unless(in_array($role, ['senior_lawyer', 'junior_lawyer', 'clerk', 'accountant'], true), 422);
            $email = mb_strtolower(trim($email));
            abort_if(DB::table('team_invitations')->where(['practice_id' => $practice, 'email' => $email])
                ->whereIn('status', ['pending', 'awaiting_approval'])->where('expires_at', '>', now())->exists(), 409, 'An invitation is already pending.');
            $existing = User::where('email', $email)->first();
            abort_if($existing && DB::table('memberships')->where(['practice_id' => $practice, 'user_id' => $existing->id, 'status' => 'active'])->exists(), 409, 'This user is already a member.');
            $lawyer = in_array($role, PracticeAccess::LAWYERS, true);
            $plan = PracticeAccess::entitlement($practice);
            abort_if($lawyer && PracticeAccess::usedSeats($practice) + PracticeAccess::reservedSeats($practice) >= $plan->lawyer_seats, 409, 'No lawyer seats available.');
            $id = DB::table('team_invitations')->insertGetId(['practice_id' => $practice, 'invited_by' => $actor->id, 'email' => $email,
                'role' => $role, 'status' => 'pending', 'reserves_seat' => $lawyer, 'permissions' => json_encode($role === 'accountant' ? array_values(array_intersect($permissions, ['fees'])) : []),
                'expires_at' => now()->addDays(config('workspace.invitation_days', 7)), 'created_at' => now(), 'updated_at' => now()]);
            Audit::record($actor->id, 'team.invited', 'team_invitation', $id);
            Notification::route('mail', $email)->notify((new TeamInvitation($id))->afterCommit());

            return $id;
        });
    }

    public function accept(User $actor, int $invitation): void
    {
        DB::transaction(function () use ($actor, $invitation) {
            $initial = DB::table('team_invitations')->find($invitation);
            abort_unless($initial, 404);
            DB::table('practices')->where('id', $initial->practice_id)->lockForUpdate()->first();
            $invite = DB::table('team_invitations')->where('id', $invitation)->lockForUpdate()->first();
            abort_unless(strcasecmp($invite->email, $actor->email) === 0 && $actor->account_status === 'active' && $actor->hasVerifiedEmail(), 403);
            abort_unless(in_array($invite->status, ['pending', 'awaiting_approval'], true) && now()->lt($invite->expires_at), 409, 'Invitation expired or already handled.');
            $lawyer = in_array($invite->role, PracticeAccess::LAWYERS, true);
            abort_unless($actor->account_type === ($lawyer ? 'lawyer' : 'staff'), 403, 'The invitation requires the matching account type.');
            $plan = PracticeAccess::entitlement($invite->practice_id);
            if ($lawyer && ! DB::table('lawyer_applications')->where(['user_id' => $actor->id, 'status' => 'approved'])->exists()) {
                DB::table('team_invitations')->where('id', $invitation)->update(['status' => 'awaiting_approval', 'updated_at' => now()]);

                return;
            }
            abort_if($lawyer && PracticeAccess::usedSeats($invite->practice_id) + PracticeAccess::reservedSeats($invite->practice_id) > $plan->lawyer_seats, 409, 'Seat capacity changed.');
            DB::table('memberships')->updateOrInsert(['practice_id' => $invite->practice_id, 'user_id' => $actor->id],
                ['role' => $invite->role, 'status' => 'active', 'permissions' => $invite->permissions, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('team_invitations')->where('id', $invitation)->update(['status' => 'accepted', 'updated_at' => now()]);
            Audit::record($actor->id, 'team.accepted', 'team_invitation', $invitation);
        });
    }

    public function cancel(User $actor, int $practice, int $id): void
    {
        DB::transaction(function () use ($actor, $practice, $id) {
            DB::table('practices')->where('id', $practice)->lockForUpdate()->first();
            PracticeAccess::require(PracticeAccess::membership($actor, $practice), 'manage_team');
            $changed = DB::table('team_invitations')->where(['id' => $id, 'practice_id' => $practice])->whereIn('status', ['pending', 'awaiting_approval'])
                ->update(['status' => 'cancelled', 'updated_at' => now()]);
            abort_unless($changed, 409);
            Audit::record($actor->id, 'team.invitation_cancelled', 'team_invitation', $id);
        });
    }

    public function changeMember(User $actor, int $practice, int $user, string $status): void
    {
        DB::transaction(function () use ($actor, $practice, $user, $status) {
            $record = DB::table('practices')->where('id', $practice)->lockForUpdate()->first();
            PracticeAccess::require(PracticeAccess::membership($actor, $practice), 'manage_team');
            abort_unless(in_array($status, ['active', 'inactive'], true), 422);
            abort_if($user === $record->owner_id, 409, 'The practice owner cannot be deactivated here.');
            $member = DB::table('memberships')->where(['practice_id' => $practice, 'user_id' => $user])->lockForUpdate()->first();
            abort_unless($member, 404);
            if ($member->status === $status) {
                return;
            }
            if ($status === 'active') {
                $plan = PracticeAccess::entitlement($practice);
                $target = User::findOrFail($user);
                abort_unless($target->account_status === 'active' && $target->hasVerifiedEmail(), 403);
                if (in_array($member->role, PracticeAccess::LAWYERS, true)) {
                    abort_unless($target->account_type === 'lawyer' && DB::table('lawyer_applications')->where(['user_id' => $user, 'status' => 'approved'])->exists(), 403);
                    abort_if(PracticeAccess::usedSeats($practice) + PracticeAccess::reservedSeats($practice) >= $plan->lawyer_seats, 409, 'No lawyer seat available for reactivation.');
                } else {
                    abort_unless($target->account_type === 'staff', 403);
                }
            } else {
                DB::table('case_assignments')->where('user_id', $user)->whereIn('legal_case_id', DB::table('legal_cases')->where('practice_id', $practice)->select('id'))
                    ->update(['active' => false, 'updated_at' => now()]);
            }
            DB::table('memberships')->where('id', $member->id)->update(['status' => $status, 'updated_at' => now()]);
            Audit::record($actor->id, 'team.member_'.$status, 'membership', $member->id);
        });
    }
}
