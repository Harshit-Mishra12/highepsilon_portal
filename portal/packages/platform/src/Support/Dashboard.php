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

    public const HEARING_PERIODS = ['upcoming' => 'Today and later', 'today' => 'Today', 'week' => 'Next 7 days', 'month' => 'Next 30 days', 'past' => 'Past hearings'];

    /** Every hearing the viewer may see, across all their practices. Null when they have no access to case records anywhere. */
    public static function hearings(User $user, array $filters): ?array
    {
        $tz = config('workspace.display_timezone');
        $cases = collect();
        $practices = [];
        foreach (DB::table('memberships')->join('practices', 'practices.id', '=', 'memberships.practice_id')
            ->where(['memberships.user_id' => $user->id, 'memberships.status' => 'active'])->orderBy('practices.name')->get(['practices.id', 'practices.name']) as $practice) {
            try {
                $member = PracticeAccess::membership($user, $practice->id);
            } catch (HttpException) {
                continue;
            }
            if (! PracticeAccess::allows($member, 'case_records')) {
                continue;
            }
            $practices[$practice->id] = $practice->name;
            $cases = $cases->merge(PracticeAccess::cases($user, $member)->pluck('legal_cases.id'));
        }
        if (! $practices) {
            return null;
        }
        $when = $filters['when'] ?? 'upcoming';
        $chosen = (int) ($filters['practice'] ?? 0);
        $search = trim((string) ($filters['q'] ?? ''));
        $today = Carbon::now($tz)->startOfDay();
        $query = DB::table('calendar_events')->join('legal_cases', 'legal_cases.id', '=', 'calendar_events.legal_case_id')
            ->join('practices', 'practices.id', '=', 'legal_cases.practice_id')
            ->whereIn('calendar_events.legal_case_id', $cases)->where('calendar_events.type', 'hearing')->whereNull('calendar_events.cancelled_at');
        if ($when === 'past') {
            $query->where('starts_at', '<', $today->copy()->utc())->orderByDesc('starts_at');
        } else {
            $query->where('starts_at', '>=', $today->copy()->utc())->orderBy('starts_at');
            $days = ['today' => 0, 'week' => 6, 'month' => 29][$when] ?? null;
            if ($days !== null) {
                $query->where('starts_at', '<=', $today->copy()->addDays($days)->endOfDay()->utc());
            }
        }
        // A practice the viewer does not belong to simply matches nothing.
        if ($chosen) {
            $query->where('legal_cases.practice_id', $chosen);
        }
        if ($search !== '') {
            $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
            $query->where(function ($q) use ($like) {
                foreach (['calendar_events.title', 'calendar_events.venue', 'legal_cases.reference', 'legal_cases.title', 'legal_cases.court'] as $column) {
                    $q->orWhereRaw("lower($column) like ?", [$like]);
                }
            });
        }
        $list = $query->select('calendar_events.id', 'calendar_events.title', 'calendar_events.starts_at', 'calendar_events.venue', 'calendar_events.legal_case_id',
            'legal_cases.practice_id', 'legal_cases.reference', 'legal_cases.title as case_title', 'legal_cases.court', 'practices.name as practice_name')
            ->orderBy('calendar_events.id')->paginate(10, ['*'], 'hearings_page')->withQueryString();

        return ['list' => $list, 'practices' => collect($practices)->map(fn ($name, $id) => (object) ['id' => $id, 'name' => $name])->values(),
            'periods' => self::HEARING_PERIODS, 'filters' => ['when' => $when, 'practice' => $chosen, 'q' => $search]];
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

    /** Compact list of hearings in the next 3 days (today + 2 days in IST) for a lawyer/staff user. */
    public static function hearingsThreeDays(User $user)
    {
        $tz = config('workspace.display_timezone');
        $start = Carbon::now($tz)->startOfDay()->utc();
        $end = Carbon::now($tz)->addDays(2)->endOfDay()->utc();
        $cases = collect();
        foreach (DB::table('memberships')->where(['user_id' => $user->id, 'status' => 'active'])->pluck('practice_id') as $practiceId) {
            try {
                $member = PracticeAccess::membership($user, $practiceId);
            } catch (HttpException) {
                continue;
            }
            if (PracticeAccess::allows($member, 'case_records')) {
                $cases = $cases->merge(PracticeAccess::cases($user, $member)->pluck('legal_cases.id'));
            }
        }
        if ($cases->isEmpty()) {
            return collect();
        }

        return DB::table('calendar_events')->join('legal_cases', 'legal_cases.id', '=', 'calendar_events.legal_case_id')
            ->join('practices', 'practices.id', '=', 'legal_cases.practice_id')
            ->whereIn('calendar_events.legal_case_id', $cases)
            ->where('calendar_events.type', 'hearing')->whereNull('calendar_events.cancelled_at')
            ->whereBetween('calendar_events.starts_at', [$start, $end])
            ->orderBy('calendar_events.starts_at')
            ->limit(15)
            ->get(['calendar_events.id', 'calendar_events.title', 'calendar_events.starts_at', 'calendar_events.venue', 'calendar_events.legal_case_id',
                'legal_cases.practice_id', 'legal_cases.reference', 'legal_cases.title as case_title', 'legal_cases.court', 'practices.name as practice_name']);
    }

    /** Compact list of hearings in the next 3 days (today + 2 days in IST) for a confirmed linked Client. */
    public static function clientHearingsThreeDays(User $user)
    {
        $tz = config('workspace.display_timezone');
        $start = Carbon::now($tz)->startOfDay()->utc();
        $end = Carbon::now($tz)->addDays(2)->endOfDay()->utc();

        return DB::table('calendar_events')
            ->join('legal_cases', 'legal_cases.id', '=', 'calendar_events.legal_case_id')
            ->join('practice_clients', 'practice_clients.id', '=', 'legal_cases.practice_client_id')
            ->join('practices', 'practices.id', '=', 'legal_cases.practice_id')
            ->where('practice_clients.portal_user_id', $user->id)
            ->whereNotNull('practice_clients.linked_at')
            ->where('calendar_events.type', 'hearing')
            ->whereNull('calendar_events.cancelled_at')
            ->whereBetween('calendar_events.starts_at', [$start, $end])
            ->orderBy('calendar_events.starts_at')
            ->limit(15)
            ->get(['calendar_events.id', 'calendar_events.title', 'calendar_events.starts_at', 'calendar_events.venue',
                'legal_cases.reference', 'legal_cases.title as case_title', 'legal_cases.court', 'practices.name as practice_name']);
    }

    /** Full paginated hearings list with filters for a confirmed linked Client. */
    public static function clientHearings(User $user, array $filters): array
    {
        $tz = config('workspace.display_timezone');
        $when = $filters['when'] ?? 'upcoming';
        $search = trim((string) ($filters['q'] ?? ''));
        $today = Carbon::now($tz)->startOfDay();
        $query = DB::table('calendar_events')
            ->join('legal_cases', 'legal_cases.id', '=', 'calendar_events.legal_case_id')
            ->join('practice_clients', 'practice_clients.id', '=', 'legal_cases.practice_client_id')
            ->join('practices', 'practices.id', '=', 'legal_cases.practice_id')
            ->where('practice_clients.portal_user_id', $user->id)
            ->whereNotNull('practice_clients.linked_at')
            ->where('calendar_events.type', 'hearing')
            ->whereNull('calendar_events.cancelled_at');
        if ($when === 'past') {
            $query->where('calendar_events.starts_at', '<', $today->copy()->utc())->orderByDesc('calendar_events.starts_at');
        } else {
            $query->where('calendar_events.starts_at', '>=', $today->copy()->utc())->orderBy('calendar_events.starts_at');
            $days = ['today' => 0, 'week' => 6, 'month' => 29][$when] ?? null;
            if ($days !== null) {
                $query->where('calendar_events.starts_at', '<=', $today->copy()->addDays($days)->endOfDay()->utc());
            }
        }
        if ($search !== '') {
            $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
            $query->where(function ($q) use ($like) {
                foreach (['calendar_events.title', 'calendar_events.venue', 'legal_cases.reference', 'legal_cases.title', 'legal_cases.court'] as $column) {
                    $q->orWhereRaw("lower($column) like ?", [$like]);
                }
            });
        }
        $list = $query->select('calendar_events.id', 'calendar_events.title', 'calendar_events.starts_at', 'calendar_events.venue', 'calendar_events.legal_case_id',
            'legal_cases.practice_id', 'legal_cases.reference', 'legal_cases.title as case_title', 'legal_cases.court', 'practices.name as practice_name')
            ->orderBy('calendar_events.id')->paginate(10, ['*'], 'hearings_page')->withQueryString();

        return ['list' => $list, 'practices' => collect(), 'periods' => self::HEARING_PERIODS, 'filters' => ['when' => $when, 'practice' => 0, 'q' => $search]];
    }
}
