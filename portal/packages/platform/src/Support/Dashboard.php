<?php

namespace HighEpsilon\Platform\Support;

use HighEpsilon\Platform\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** LW-01 dashboard aggregates. Every figure is computed per practice from the viewer's current permissions only. */
final class Dashboard
{
    public static function practice(User $user): array
    {
        $tz = config('workspace.display_timezone');
        $dayStart = Carbon::now($tz)->startOfDay()->utc();
        $dayEnd = Carbon::now($tz)->endOfDay()->utc();
        $rows = [];
        $memberships = DB::table('memberships')->join('practices', 'practices.id', '=', 'memberships.practice_id')
            ->where(['memberships.user_id' => $user->id, 'memberships.status' => 'active'])->get(['practices.id', 'practices.name']);
        foreach ($memberships as $practice) {
            try {
                $member = PracticeAccess::membership($user, $practice->id);
            } catch (HttpException) {
                continue;
            }
            $plan = DB::table('practice_entitlements')->where('practice_id', $practice->id)->first();
            $row = ['id' => $practice->id, 'name' => $practice->name, 'role' => $member->role,
                'plan' => $plan && now()->between($plan->starts_at, $plan->expires_at) ? 'Current until '.Carbon::parse($plan->expires_at)->timezone($tz)->format('d M Y') : 'No current plan',
                'today' => collect(), 'hearings' => collect(), 'tasks' => collect(), 'requests' => 0, 'outstanding' => null];
            if (PracticeAccess::allows($member, 'case_records') || PracticeAccess::allows($member, 'fees')) {
                $cases = PracticeAccess::cases($user, $member)->pluck('legal_cases.id');
                $events = DB::table('calendar_events')->join('legal_cases', 'legal_cases.id', '=', 'calendar_events.legal_case_id')->whereIn('calendar_events.legal_case_id', $cases)
                    ->whereNull('calendar_events.cancelled_at')->select('calendar_events.*', 'legal_cases.reference');
                $row['today'] = (clone $events)->whereBetween('starts_at', [$dayStart, $dayEnd])->orderBy('starts_at')->get();
                $row['hearings'] = (clone $events)->where('type', 'hearing')->whereBetween('starts_at', [now(), now()->addDays(7)])->orderBy('starts_at')->limit(10)->get();
                $row['tasks'] = DB::table('practice_tasks')->whereIn('legal_case_id', $cases)->where('assigned_to', $user->id)->where('status', '!=', 'completed')->orderBy('deadline')->limit(10)->get();
                $clients = $member->role === 'firm_administrator' ? DB::table('practice_clients')->where('practice_id', $practice->id)->pluck('id')
                    : PracticeAccess::cases($user, $member)->pluck('practice_client_id');
                $row['requests'] = DB::table('file_shares')->where('direction', 'from_client')->whereIn('practice_client_id', $clients)->whereNull('revoked_at')
                    ->where('created_at', '>', now()->subDays(30))->count();
                if (PracticeAccess::allows($member, 'fees')) {
                    $entries = DB::table('case_fee_entries')->whereIn('legal_case_id', $cases);
                    $row['outstanding'] = (clone $entries)->where('kind', 'charge')->sum('amount_minor') - (clone $entries)->where('kind', 'receipt')->sum('amount_minor');
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    public static function client(User $user): array
    {
        return [
            'links' => DB::table('practice_clients')->where('pending_portal_user_id', $user->id)->count(),
            'updates' => DB::table('case_updates')->where('recipient_id', $user->id)->whereNull('revoked_at')->count(),
            'files' => DB::table('file_shares')->where(['recipient_user_id' => $user->id, 'direction' => 'to_client'])->whereNull('revoked_at')->count(),
            'confirmations' => DB::table('confirmation_requests')->where(['client_user_id' => $user->id, 'status' => 'pending'])->count(),
        ];
    }
}
