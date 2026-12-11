<?php

namespace HighEpsilon\Platform\Support;

use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Payments\Payments;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PracticeAccess
{
    public const LAWYERS = ['firm_administrator', 'senior_lawyer', 'junior_lawyer'];

    public const ROLES = ['firm_administrator', 'senior_lawyer', 'junior_lawyer', 'clerk', 'accountant'];

    public static function membership(User $user, int $practice, bool $write = false): object
    {
        abort_unless($user->account_status === 'active' && $user->hasVerifiedEmail(), 403);
        abort_if(DB::table('practices')->where('id', $practice)->where('is_demo', true)->exists() && ! app()->environment(['local', 'testing']), 403);
        $member = DB::table('memberships')->where(['practice_id' => $practice, 'user_id' => $user->id, 'status' => 'active'])->first();
        abort_unless($member && in_array($member->role, self::ROLES, true), 404);
        if (in_array($member->role, self::LAWYERS, true)) {
            abort_unless($user->account_type === 'lawyer' && DB::table('lawyer_applications')->where(['user_id' => $user->id, 'status' => 'approved'])->exists(), 403, 'Approved lawyer credentials are required.');
        } else {
            abort_unless($user->account_type === 'staff', 403);
        }
        if ($write) {
            self::entitlement($practice);
        }

        return $member;
    }

    public static function entitlement(int $practice): object
    {
        $record = DB::table('practice_entitlements')->where('practice_id', $practice)->where('starts_at', '<=', now())->where('expires_at', '>', now())->first();
        $demo = $record && $record->source === 'local_demo' && app()->environment(['local', 'testing'])
            && DB::table('practices')->where('id', $practice)->where('is_demo', true)->exists();
        $recorded = $record && $record->source === 'admin_recorded' && config('workspace.admin_plan_assignment') && $record->verified_payment_reference;
        $simulated = $record && $record->source === 'simulated' && Payments::simulated() && $record->verified_payment_reference;
        abort_unless($record && ($demo || $recorded || $simulated || ($record->source === 'provider' && $record->verified_payment_reference)), 403, 'Your practice needs an active plan to do this. Open your practice, choose a plan under Plan & billing, then try again.');
        abort_if(self::usedSeats($practice) > $record->lawyer_seats, 409, 'Resolve excess lawyer memberships.');

        return $record;
    }

    public static function usedSeats(int $practice): int
    {
        return DB::table('memberships')->where(['practice_id' => $practice, 'status' => 'active'])->whereIn('role', self::LAWYERS)->count();
    }

    public static function reservedSeats(int $practice): int
    {
        return DB::table('team_invitations')->where('practice_id', $practice)->where('reserves_seat', true)
            ->whereIn('status', ['pending', 'awaiting_approval'])->where('expires_at', '>', now())->count();
    }

    public static function allows(object $member, string $action): bool
    {
        if ($member->role === 'firm_administrator') {
            return true;
        }
        $permissions = json_decode($member->permissions ?? '[]', true) ?: [];

        return match ($action) {
            'manage_team' => false,
            'fees' => $member->role === 'senior_lawyer' || ($member->role === 'accountant' && in_array('fees', $permissions, true)),
            'manage_cases', 'assign' => $member->role === 'senior_lawyer',
            'legal', 'share', 'notes' => in_array($member->role, ['senior_lawyer', 'junior_lawyer'], true),
            'case_records', 'tasks' => in_array($member->role, ['senior_lawyer', 'junior_lawyer', 'clerk'], true),
            default => false,
        };
    }

    public static function require(object $member, string $action): void
    {
        abort_unless(self::allows($member, $action), 403, 'Your role does not permit this action.');
    }

    public static function cases(User $user, object $member): Builder
    {
        $query = DB::table('legal_cases')->where('practice_id', $member->practice_id);
        if ($member->role !== 'firm_administrator') {
            $query->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('case_assignments')
                ->whereColumn('case_assignments.legal_case_id', 'legal_cases.id')->where('case_assignments.user_id', $user->id)->where('case_assignments.active', true));
        }

        return $query;
    }

    public static function matter(User $user, int $practice, int $case, string $action = 'case_records', bool $write = false): array
    {
        $member = self::membership($user, $practice, $write);
        self::require($member, $action);
        $record = self::cases($user, $member)->where('legal_cases.id', $case)->first();
        abort_unless($record, 404);

        return [$member, $record];
    }
}
