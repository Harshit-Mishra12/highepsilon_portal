<?php

namespace App\Http\Controllers;

use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Notifications\AccountLink;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Entitlements;
use HighEpsilon\Platform\Support\Health;
use HighEpsilon\Platform\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OperationsController extends Controller
{
    public function practices()
    {
        $practices = DB::table('practices')->orderByDesc('id')->paginate(25);
        $capacity = $practices->getCollection()->mapWithKeys(fn ($p) => [$p->id => Entitlements::capacity($p->id)]);
        $history = DB::table('practice_entitlement_history')->leftJoin('users', 'users.id', '=', 'practice_entitlement_history.actor_id')
            ->whereIn('practice_id', $practices->pluck('id'))->orderByDesc('practice_entitlement_history.id')
            ->select('practice_entitlement_history.*', 'users.name as actor_name')->get()->groupBy('practice_id');

        return view('operations.practices', ['practices' => $practices, 'capacity' => $capacity, 'history' => $history, 'canRecord' => (bool) config('workspace.admin_plan_assignment')]);
    }

    public function recordPlan(Request $request, int $practice)
    {
        $data = $request->validate(['lawyer_seats' => 'required|integer|min:1|max:500', 'expires_on' => 'required|date|after:today',
            'payment_reference' => 'required|string|min:4|max:120', 'reason' => 'required|string|min:10|max:2000', 'confirm_verified' => 'accepted']);
        $action = Entitlements::record($request->user(), $practice, (int) $data['lawyer_seats'], Carbon::parse($data['expires_on'], config('workspace.display_timezone'))->endOfDay()->utc(),
            $data['payment_reference'], $data['reason']);

        return back()->with('status', "Plan term recorded ($action). Seat limits apply to invitations, approvals and reactivations immediately.");
    }

    public function rates()
    {
        $rates = DB::table('category_rates')->leftJoin('users', 'users.id', '=', 'category_rates.created_by')->select('category_rates.*', 'users.name as author')->orderByDesc('category_rates.id')->limit(100)->get();

        return view('operations.rates', ['rates' => $rates, 'categories' => self::RATE_CATEGORIES]);
    }

    public const RATE_CATEGORIES = ['application' => 'Applications (guided or custom)', 'profile_pdf' => 'Public lawyer-profile PDF', 'land_record' => 'Supplied land-record PDF copy'];

    public function saveRate(Request $request)
    {
        $data = $request->validate(['category' => 'required|in:'.implode(',', array_keys(self::RATE_CATEGORIES)), 'amount' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'tax_percent' => 'nullable|numeric|min:0|max:100', 'effective_from' => 'required|date|after_or_equal:today', 'note' => 'nullable|string|max:1000']);
        $id = DB::table('category_rates')->insertGetId(['category' => $data['category'], 'rate_minor' => (int) round(((float) $data['amount']) * 100), 'tax_percent' => $data['tax_percent'] ?? null,
            'effective_from' => $data['effective_from'], 'note' => $data['note'] ?? null, 'created_by' => $request->user()->id, 'created_at' => now()]);
        Audit::record($request->user()->id, 'rate.version_created', 'category_rate', $id);

        return back()->with('status', 'New rate version saved. It prices application exports from its effective date (pages × rate + tax); earlier versions stay on record.');
    }

    public function health()
    {
        $checks = Health::checks();
        $failed = DB::table('failed_jobs')->orderByDesc('id')->limit(10)->get(['id', 'queue', 'payload', 'failed_at'])
            ->map(fn ($j) => ['queue' => $j->queue, 'job' => json_decode($j->payload, true)['displayName'] ?? 'unknown', 'failed_at' => $j->failed_at]);
        $dictation = DB::table('dictation_reports')->where('created_at', '>=', now()->subDays(30))->select('outcome', 'language', 'mode', 'browser', 'platform', DB::raw('count(*) as total'))
            ->groupBy('outcome', 'language', 'mode', 'browser', 'platform')->orderByDesc('total')->limit(40)->get();

        return view('operations.health', ['checks' => $checks, 'overall' => Health::worst($checks), 'failed' => $failed, 'dictation' => $dictation]);
    }

    public function accounts(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:150', 'status' => 'nullable|in:active,unverified,suspended']);
        $accounts = DB::table('users')->whereIn('account_type', ['lawyer', 'client', 'staff'])
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($part) => $part->where('name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%')->orWhere('public_id', $term)))
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('account_status', $status))->orderByDesc('id')->paginate(25)->withQueryString();
        $actions = DB::table('account_actions')->join('users as admins', 'admins.id', '=', 'account_actions.actor_id')->whereIn('account_actions.user_id', $accounts->pluck('id'))
            ->orderByDesc('account_actions.id')->get(['account_actions.*', 'admins.name as admin_name'])->groupBy('user_id');

        return view('operations.accounts', compact('accounts', 'actions'));
    }

    public function account(Request $request, int $user)
    {
        $data = $request->validate(['status' => 'required|in:active,suspended', 'previous_status' => 'required|in:active,suspended', 'reason' => 'required|string|min:10|max:2000']);
        DB::transaction(function () use ($request, $user, $data) {
            $record = DB::table('users')->where('id', $user)->lockForUpdate()->first();
            abort_unless($record && in_array($record->account_type, ['lawyer', 'client', 'staff'], true), 404);
            abort_unless($record->email_verified_at, 409, 'Account email must be verified by its owner.');
            abort_unless($record->account_status === $data['previous_status'], 409, 'Account state changed. Reload before acting.');
            abort_if($record->account_status === $data['status'], 409, 'No account state change.');
            DB::table('users')->where('id', $user)->update(['account_status' => $data['status'], 'remember_token' => null, 'updated_at' => now()]);
            DB::table('sessions')->where('user_id', $user)->delete();
            DB::table('personal_access_tokens')->where(['tokenable_type' => User::class, 'tokenable_id' => $user])->delete();
            $id = DB::table('account_actions')->insertGetId(['user_id' => $user, 'actor_id' => $request->user()->id, 'previous_status' => $record->account_status, 'status' => $data['status'], 'reason' => $data['reason'], 'created_at' => now()]);
            Audit::record($request->user()->id, 'account.'.$data['status'], 'account_action', $id);
            // Sent directly: a suspended account cannot sign in to read an in-app notice. The reason stays internal.
            $suspended = $data['status'] === 'suspended';
            User::findOrFail($user)->notify((new AccountLink($suspended ? 'Your account has been suspended' : 'Your account has been reactivated',
                $suspended ? 'Your account was suspended, so you cannot sign in for now. Contact support if you think this is a mistake.'
                    : 'Your account is active again. You can sign in.', null, null))->afterCommit());
        });

        return back()->with('status', 'Account state changed and sessions revoked. Professional approval and plan requirements still apply.');
    }

    public function plans()
    {
        $plans = DB::table('subscription_plans')->orderByDesc('id')->paginate(25);

        return view('operations.plans', compact('plans'));
    }

    public function createPlan(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'term' => 'required|in:monthly,yearly', 'amount' => 'required|string', 'lawyer_seats' => 'required|integer|min:1|max:100000']);
        $minor = Money::minor($data['amount']);
        abort_unless($minor > 0, 422);
        DB::transaction(function () use ($data, $minor, $request) {
            $id = DB::table('subscription_plans')->insertGetId(['name' => $data['name'], 'term' => $data['term'], 'price_minor' => $minor, 'currency' => 'INR', 'lawyer_seats' => $data['lawyer_seats'], 'active' => false, 'created_at' => now(), 'updated_at' => now()]);
            Audit::record($request->user()->id, 'plan.draft_version_created', 'subscription_plan', $id);
        });

        return back()->with('status', 'Immutable draft plan version created. Billing/provider activation remains unavailable; no practice entitlement was granted.');
    }

    public function setPlanActive(Request $request, int $id, string $state)
    {
        abort_unless(in_array($state, ['activate', 'deactivate'], true), 404);
        $plan = DB::table('subscription_plans')->where('id', $id)->first();
        abort_unless($plan, 404);
        DB::table('subscription_plans')->where('id', $id)->update(['active' => $state === 'activate', 'updated_at' => now()]);
        Audit::record($request->user()->id, 'plan.'.$state.'d', 'subscription_plan', $id);

        return back()->with('status', $state === 'activate' ? 'Plan version offered for purchase wherever payments are enabled.' : 'Plan version withdrawn. Existing terms are unchanged.');
    }

    private function auditQuery(Request $request)
    {
        $data = $request->validate(['action' => 'nullable|string|max:150', 'actor' => 'nullable|string|max:190', 'practice' => 'nullable|integer|min:1', 'subject_type' => 'nullable|string|max:60',
            'subject_id' => 'nullable|string|max:60', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        $tz = config('workspace.display_timezone');
        $query = DB::table('audit_events')->leftJoin('users', 'users.id', '=', 'audit_events.actor_id')->select('audit_events.*', 'users.email as actor_email')
            ->when($data['action'] ?? null, fn ($q, $v) => $q->where('audit_events.action', 'like', str_replace(['%', '_'], ['\\%', '\\_'], $v).'%'))
            ->when($data['actor'] ?? null, fn ($q, $v) => ctype_digit($v) ? $q->where('audit_events.actor_id', (int) $v) : $q->where('users.email', $v))
            ->when($data['practice'] ?? null, fn ($q, $v) => $q->where('audit_events.practice_id', $v))
            ->when($data['subject_type'] ?? null, fn ($q, $v) => $q->where('audit_events.subject_type', $v))
            ->when($data['subject_id'] ?? null, fn ($q, $v) => $q->where('audit_events.subject_id', $v))
            ->when($data['from'] ?? null, fn ($q, $v) => $q->where('audit_events.created_at', '>=', Carbon::parse($v, $tz)->startOfDay()->utc()))
            ->when($data['to'] ?? null, fn ($q, $v) => $q->where('audit_events.created_at', '<=', Carbon::parse($v, $tz)->endOfDay()->utc()))
            ->orderByDesc('audit_events.id');

        return [$query, $data];
    }

    public function audit(Request $request)
    {
        [$query, $filters] = $this->auditQuery($request);
        if ($request->query('format') === 'csv') {
            $request->validate(['to' => 'required_with:from']);
            Audit::record($request->user()->id, 'audit.exported', 'audit_event', 'csv');
            $tz = config('workspace.display_timezone');

            return response()->streamDownload(function () use ($query, $tz) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['id', 'time_ist', 'actor_id', 'actor_email', 'actor_role', 'practice_id', 'action', 'subject_type', 'subject_id', 'observed_ip']);
                foreach ($query->limit(5000)->get() as $e) {
                    fputcsv($out, [$e->id, Carbon::parse($e->created_at, 'UTC')->timezone($tz)->format('Y-m-d H:i:s'), $e->actor_id, $e->actor_email, $e->actor_role, $e->practice_id, $e->action, $e->subject_type, $e->subject_id, $e->ip_address]);
                }
                fclose($out);
            }, 'audit-events.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
        }
        $events = $query->paginate(50)->withQueryString();

        return view('operations.audit', ['events' => $events, 'filters' => $filters]);
    }
}
