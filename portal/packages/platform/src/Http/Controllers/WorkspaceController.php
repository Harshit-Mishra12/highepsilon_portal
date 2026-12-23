<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Services\TeamService;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Money;
use HighEpsilon\Platform\Support\Notices;
use HighEpsilon\Platform\Support\PracticeAccess;
use HighEpsilon\Platform\Support\PracticeAccess as Access;
use HighEpsilon\Platform\Support\Reminders;
use HighEpsilon\Platform\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkspaceController extends Controller
{
    public function index(Request $request)
    {
        $practices = DB::table('practices')->join('memberships', 'practices.id', '=', 'memberships.practice_id')
            ->where('memberships.user_id', $request->user()->id)->where('memberships.status', 'active')->select('practices.*', 'memberships.role')->get();
        $invitations = DB::table('team_invitations')->join('practices', 'practices.id', '=', 'team_invitations.practice_id')
            ->where('team_invitations.email', $request->user()->email)->whereIn('team_invitations.status', ['pending', 'awaiting_approval'])
            ->where('team_invitations.expires_at', '>', now())->select('team_invitations.*', 'practices.name')->get();

        return view('platform::workspaces', compact('practices', 'invitations'));
    }

    public function createPractice(Request $request)
    {
        abort_unless($request->user()->account_type === 'lawyer' && DB::table('lawyer_applications')->where(['user_id' => $request->user()->id, 'status' => 'approved'])->exists(), 403);
        $data = $request->validate(['name' => 'required|string|max:150']);
        $id = DB::transaction(function () use ($request, $data) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            abort_if(DB::table('practices')->where('owner_id', $request->user()->id)->exists(), 409, 'Your independent practice already exists.');
            $id = DB::table('practices')->insertGetId(['name' => $data['name'], 'owner_id' => $request->user()->id, 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('memberships')->insert(['practice_id' => $id, 'user_id' => $request->user()->id, 'role' => 'firm_administrator', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            Audit::record($request->user()->id, 'practice.created_pending_plan', 'practice', $id);

            return $id;
        });

        return redirect('/practices/'.$id)->with('status', 'Practice created. A verified eligible plan is required before starting restricted work.');
    }

    public function overview(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice);
        $record = DB::table('practices')->find($practice);
        $cases = Access::cases($request->user(), $member)->get(['legal_cases.id', 'legal_cases.title', 'legal_cases.reference', 'legal_cases.next_date', 'legal_cases.status']);
        $caseIds = $cases->pluck('id');
        $tasks = DB::table('practice_tasks')->whereIn('legal_case_id', $caseIds)->when($member->role !== 'firm_administrator', fn ($q) => $q->where('assigned_to', $request->user()->id))->where('status', '!=', 'completed')->orderBy('deadline')->limit(12)->get();
        $plan = DB::table('practice_entitlements')->where('practice_id', $practice)->first();

        return view('platform::practice', compact('record', 'member', 'cases', 'tasks', 'plan'));
    }

    public function clients(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice);
        Access::require($member, 'case_records');
        $clients = DB::table('practice_clients')->where('practice_id', $practice)
            ->when($member->role !== 'firm_administrator', fn ($q) => $q->whereIn('id', Access::cases($request->user(), $member)->select('practice_client_id')))->orderBy('name')->paginate(30);

        return view('platform::clients', compact('practice', 'member', 'clients'));
    }

    public function saveClient(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice, true);
        Access::require($member, 'manage_cases');
        $data = $request->validate(['name' => 'required|string|max:150', 'email' => 'nullable|email|max:255', 'mobile' => 'nullable|string|max:30']);
        $id = DB::table('practice_clients')->insertGetId([...$data, 'practice_id' => $practice, 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'client.record_created', 'practice_client', $id);

        return back()->with('status', 'Internal client created. This does not create a portal account or grant record access.');
    }

    public function linkClient(Request $request, int $practice, int $client)
    {
        $member = Access::membership($request->user(), $practice, true);
        Access::require($member, 'share');
        $record = DB::table('practice_clients')->where(['practice_id' => $practice, 'id' => $client])->first();
        abort_unless($record, 404);
        if ($member->role !== 'firm_administrator') {
            abort_unless(Access::cases($request->user(), $member)->where('practice_client_id', $client)->exists(), 404);
        }
        $data = $request->validate(['client_id' => 'required|string|max:100', 'confirm_recipient' => 'accepted']);
        $target = User::where(['public_id' => $data['client_id'], 'account_type' => 'client', 'account_status' => 'active'])->whereNotNull('email_verified_at')->first();
        abort_unless($target, 422, 'An active verified Client ID is required.');
        abort_if($record->portal_user_id, 409, 'This client record already has a confirmed link.');
        DB::table('practice_clients')->where('id', $client)->update(['pending_portal_user_id' => $target->id, 'updated_at' => now()]);
        Audit::record($request->user()->id, 'client.link_requested', 'practice_client', $client);
        Notices::send($target->id, 'client.link.'.$client, 'Your lawyer asked to link with you. Please confirm it.', '/shared-with-me');

        return back()->with('status', 'Link requested. The Client must confirm it in their own account before any share.');
    }

    public function clientInbox(Request $request)
    {
        abort_unless($request->user()->account_type === 'client', 403);
        $links = DB::table('practice_clients')->join('practices', 'practices.id', '=', 'practice_clients.practice_id')
            ->where('pending_portal_user_id', $request->user()->id)->select('practice_clients.id', 'practices.name')->get();
        $updates = DB::table('case_updates')->where('recipient_id', $request->user()->id)->whereNull('revoked_at')->orderByDesc('id')->paginate(20);
        $requests = DB::table('confirmation_requests')->join('draft_revisions', 'draft_revisions.id', '=', 'confirmation_requests.draft_revision_id')
            ->join('drafts', 'drafts.id', '=', 'draft_revisions.draft_id')->join('practices', 'practices.id', '=', 'drafts.practice_id')
            ->where('confirmation_requests.client_user_id', $request->user()->id)->orderByDesc('confirmation_requests.id')->limit(30)
            ->get(['confirmation_requests.*', 'draft_revisions.title', 'draft_revisions.revision', 'practices.name as practice']);
        $sharedFiles = DB::table('file_shares')->join('stored_files', 'stored_files.id', '=', 'file_shares.stored_file_id')
            ->where(['file_shares.direction' => 'to_client', 'file_shares.recipient_user_id' => $request->user()->id])->whereNull('file_shares.revoked_at')->whereNull('stored_files.deleted_at')
            ->select('stored_files.*', 'file_shares.created_at as shared_at')->orderByDesc('file_shares.id')->limit(20)->get();

        return view('platform::client-inbox', compact('links', 'updates', 'requests', 'sharedFiles'));
    }

    public function confirmLink(Request $request, int $client)
    {
        abort_unless($request->user()->account_type === 'client', 403);
        DB::transaction(function () use ($request, $client) {
            $record = DB::table('practice_clients')->where('id', $client)->lockForUpdate()->first();
            abort_unless($record && $record->pending_portal_user_id === $request->user()->id && ! $record->portal_user_id, 404);
            DB::table('practice_clients')->where('id', $client)->update(['portal_user_id' => $request->user()->id, 'pending_portal_user_id' => null, 'linked_at' => now(), 'updated_at' => now()]);
            Audit::record($request->user()->id, 'client.link_confirmed', 'practice_client', $client);
        });

        return back()->with('status', 'Practice relationship confirmed. Only explicitly shared items are accessible.');
    }

    public function cases(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice);
        Access::require($member, 'case_records');
        $data = $request->validate(['q' => 'nullable|string|max:150', 'status' => 'nullable|in:active,inactive,closed']);
        $cases = Access::cases($request->user(), $member)
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($nested) => $nested->where('title', 'like', '%'.$term.'%')->orWhere('reference', 'like', '%'.$term.'%')))
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->orderByDesc('id')->paginate(25)->withQueryString();
        $clients = DB::table('practice_clients')->where('practice_id', $practice)->orderBy('name')->get(['id', 'name']);
        // Creating a matter is restricted to the owner here; assigned senior lawyers edit their permitted matters.
        if ($member->role !== 'firm_administrator') {
            $clients = collect();
        }

        return view('platform::cases', compact('practice', 'member', 'cases', 'clients'));
    }

    public function createCase(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice, true);
        abort_unless($member->role === 'firm_administrator', 403);
        $data = $this->caseData($request, $practice);
        abort_unless(DB::table('practice_clients')->where(['id' => $data['practice_client_id'], 'practice_id' => $practice])->exists(), 422);
        $id = DB::transaction(function () use ($data, $practice, $request) {
            $id = DB::table('legal_cases')->insertGetId([...$data, 'practice_id' => $practice, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('case_assignments')->insert(['legal_case_id' => $id, 'user_id' => $request->user()->id, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            Audit::record($request->user()->id, 'case.created', 'legal_case', $id);

            return $id;
        });

        return redirect("/practices/$practice/cases/$id");
    }

    private function caseData(Request $request, int $practice, ?int $case = null): array
    {
        return $request->validate(['practice_client_id' => 'required|integer', 'reference' => ['required', 'string', 'max:100', Rule::unique('legal_cases')->where('practice_id', $practice)->ignore($case)],
            'title' => 'required|string|max:200', 'case_type' => 'required|string|max:100', 'court' => 'required|string|max:200',
            'parties' => 'required|string|max:10000', 'status' => 'required|in:active,inactive,closed', 'next_date' => 'nullable|date_format:Y-m-d',
            'private_notes' => 'nullable|string|max:20000']);
    }

    public function showCase(Request $request, int $practice, int $case)
    {
        [$member, $record] = Access::matter($request->user(), $practice, $case);
        $client = DB::table('practice_clients')->find($record->practice_client_id);
        $members = DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')->where('practice_id', $practice)
            ->where('memberships.status', 'active')->select('users.id', 'users.name', 'memberships.role')->get();
        $assigned = DB::table('case_assignments')->where('legal_case_id', $case)->where('active', true)->pluck('user_id')->all();
        $tasks = DB::table('practice_tasks')->where('legal_case_id', $case)->get();
        $events = DB::table('calendar_events')->where('legal_case_id', $case)->orderBy('starts_at')->get();
        $updates = Access::allows($member, 'share') ? DB::table('case_updates')->where('legal_case_id', $case)->get() : collect();
        $files = DB::table('stored_files')->where(['practice_id' => $practice, 'legal_case_id' => $case])->whereNull('deleted_at')->orderByDesc('id')->get();
        $fileShares = Access::allows($member, 'share') ? DB::table('file_shares')->join('stored_files', 'stored_files.id', '=', 'file_shares.stored_file_id')
            ->where(['file_shares.legal_case_id' => $case, 'file_shares.direction' => 'to_client'])->select('file_shares.*', 'stored_files.original_name')->orderByDesc('file_shares.id')->get() : collect();
        $drafts = Access::allows($member, 'legal') ? DB::table('drafts')->where(['practice_id' => $practice, 'legal_case_id' => $case])->orderByDesc('id')->get() : collect();
        $activity = DB::table('audit_events')->where(fn ($q) => $q->where(['subject_type' => 'legal_case', 'subject_id' => (string) $case]))->orderByDesc('id')->limit(20)->get();
        $links = Settings::officialLinks();
        $perms = collect(['fees', 'legal', 'share', 'assign', 'notes', 'tasks'])->mapWithKeys(fn ($a) => [$a => PracticeAccess::allows($member, $a)])->all();

        return view('platform::case', compact('practice', 'case', 'member', 'record', 'client', 'members', 'assigned', 'tasks', 'events', 'updates', 'files', 'fileShares', 'drafts', 'activity', 'links', 'perms'));
    }

    public function editCase(Request $request, int $practice, int $case)
    {
        [$member] = Access::matter($request->user(), $practice, $case, 'case_records', true);
        $request->validate(['revision' => 'required|integer|min:1']);
        if (Access::allows($member, 'notes')) {
            $data = $this->caseData($request, $practice, $case);
            abort_unless(DB::table('practice_clients')->where(['id' => $data['practice_client_id'], 'practice_id' => $practice])->exists(), 422);
        } else {
            $data = $request->validate(['status' => 'required|in:active,inactive,closed', 'next_date' => 'nullable|date_format:Y-m-d']);
        }
        DB::transaction(function () use ($request, $case, $data) {
            $record = DB::table('legal_cases')->where('id', $case)->lockForUpdate()->first();
            abort_unless($record->revision === (int) $request->revision, 409, 'Case changed. Reload before saving.');
            DB::table('legal_cases')->where('id', $case)->update([...$data, 'revision' => $record->revision + 1, 'updated_at' => now()]);
            Audit::record($request->user()->id, 'case.updated', 'legal_case', $case);
        });

        return back()->with('status', 'Case updated; previous audit history retained.');
    }

    public function assign(Request $request, int $practice, int $case)
    {
        Access::matter($request->user(), $practice, $case, 'assign', true);
        $data = $request->validate(['user_id' => 'required|integer', 'active' => 'required|boolean']);
        $this->eligibleAssignee($practice, (int) $data['user_id']);
        $had = DB::table('case_assignments')->where(['legal_case_id' => $case, 'user_id' => $data['user_id'], 'active' => true])->exists();
        DB::table('case_assignments')->updateOrInsert(['legal_case_id' => $case, 'user_id' => $data['user_id']], ['active' => $data['active'], 'created_at' => now(), 'updated_at' => now()]);
        DB::table('calendar_events')->where('legal_case_id', $case)->whereNull('cancelled_at')->where('starts_at', '>', now())->pluck('id')->each(fn ($id) => Reminders::plan($id));
        Audit::record($request->user()->id, 'case.assignment_changed', 'legal_case', $case);
        if ($data['active'] && ! $had && (int) $data['user_id'] !== $request->user()->id) {
            Notices::send((int) $data['user_id'], "case.assigned.$case.{$data['user_id']}.".now()->timestamp, 'A case has been assigned to you.', "/practices/$practice/cases/$case");
        }

        return back()->with('status', 'Assignment changed. Removed users lose assignment-based retrieval.');
    }

    private function eligibleAssignee(int $practice, int $user): void
    {
        $target = User::find($user);
        abort_unless($target, 422);
        Access::membership($target, $practice);
    }

    public function share(Request $request, int $practice, int $case)
    {
        [, $record] = Access::matter($request->user(), $practice, $case, 'share', true);
        $client = DB::table('practice_clients')->find($record->practice_client_id);
        abort_unless($client->portal_user_id && $client->linked_at, 409, 'The Client must confirm the account link first.');
        $data = $request->validate(['title' => 'required|string|max:200', 'body' => 'required|string|max:10000', 'confirm_recipient' => 'accepted']);
        $id = DB::table('case_updates')->insertGetId(['legal_case_id' => $case, 'author_id' => $request->user()->id, 'recipient_id' => $client->portal_user_id,
            'title' => $data['title'], 'body' => $data['body'], 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'case.update_shared', 'case_update', $id);
        Notices::send($client->portal_user_id, 'case.update.'.$id, 'A practice shared a case update with you.', '/shared-with-me');

        return back()->with('status', 'Only the selected update was shared with the confirmed Client.');
    }

    public function revoke(Request $request, int $practice, int $case, int $update)
    {
        Access::matter($request->user(), $practice, $case, 'share', true);
        abort_unless(DB::table('case_updates')->where(['id' => $update, 'legal_case_id' => $case])->update(['revoked_at' => now(), 'updated_at' => now()]), 404);
        Audit::record($request->user()->id, 'case.update_revoked', 'case_update', $update);

        return back()->with('status', 'Future Client retrieval revoked.');
    }

    public function fees(Request $request, int $practice, int $case)
    {
        [$member, $record] = Access::matter($request->user(), $practice, $case, 'fees');
        $entries = DB::table('case_fee_entries')->where('legal_case_id', $case)->orderBy('entry_date')->get();
        $balance = $entries->where('kind', 'charge')->sum('amount_minor') - $entries->where('kind', 'receipt')->sum('amount_minor');

        return view('platform::fees', compact('practice', 'case', 'record', 'member', 'entries', 'balance'));
    }

    public function addFee(Request $request, int $practice, int $case)
    {
        Access::matter($request->user(), $practice, $case, 'fees', true);
        $data = $request->validate(['kind' => 'required|in:charge,receipt', 'amount' => 'required|string', 'description' => 'required|string|max:2000', 'entry_date' => 'required|date_format:Y-m-d']);
        $minor = Money::minor($data['amount']);
        abort_unless($minor > 0, 422);
        $id = DB::table('case_fee_entries')->insertGetId(['legal_case_id' => $case, 'recorded_by' => $request->user()->id, 'kind' => $data['kind'],
            'amount_minor' => $minor, 'currency' => 'INR', 'source' => 'manual', 'reference' => 'MAN-'.strtoupper(bin2hex(random_bytes(6))),
            'description' => $data['description'], 'entry_date' => $data['entry_date'], 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($request->user()->id, 'fee.manual_recorded', 'case_fee_entry', $id);

        return back()->with('status', 'Manual record saved. This does not confirm a bank transaction.');
    }

    public function feeOutput(Request $request, int $practice, int $case, int $entry)
    {
        [, $record] = Access::matter($request->user(), $practice, $case, 'fees');
        $fee = DB::table('case_fee_entries')->where(['id' => $entry, 'legal_case_id' => $case])->first();
        abort_unless($fee, 404);
        Audit::record($request->user()->id, 'fee.output_viewed', 'case_fee_entry', $entry);

        return response()->view('platform::fee-output', compact('record', 'fee'))->header('Cache-Control', 'no-store');
    }

    public function addTask(Request $request, int $practice, int $case)
    {
        Access::matter($request->user(), $practice, $case, 'assign', true);
        $data = $request->validate(['title' => 'required|string|max:200', 'assigned_to' => 'required|integer', 'priority' => 'required|in:low,normal,high', 'deadline' => 'required|date']);
        $data['deadline'] = self::utc($data['deadline']);
        $this->eligibleAssignee($practice, (int) $data['assigned_to']);
        abort_unless(DB::table('case_assignments')->where(['legal_case_id' => $case, 'user_id' => $data['assigned_to'], 'active' => true])->exists(), 422, 'Assign the member to this case first.');
        $id = DB::table('practice_tasks')->insertGetId([...$data, 'legal_case_id' => $case, 'created_by' => $request->user()->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        Notices::send((int) $data['assigned_to'], 'task.assigned.'.$id, 'A task has been assigned to you.', "/practices/$practice/cases/$case");
        Audit::record($request->user()->id, 'task.assigned', 'practice_task', $id);

        return back()->with('status', 'Task assigned and the member notified.');
    }

    public function updateTask(Request $request, int $practice, int $case, int $task)
    {
        [$member] = Access::matter($request->user(), $practice, $case, 'tasks', true);
        $record = DB::table('practice_tasks')->where(['id' => $task, 'legal_case_id' => $case])->first();
        abort_unless($record, 404);
        abort_unless($record->assigned_to === $request->user()->id || Access::allows($member, 'assign'), 403);
        $data = $request->validate(['status' => 'required|in:pending,in_progress,completed']);
        DB::table('practice_tasks')->where('id', $task)->update([...$data, 'updated_at' => now()]);
        Audit::record($request->user()->id, 'task.status_changed', 'practice_task', $task);

        return back()->with('status', 'Task progress updated.');
    }

    /** Form date-times are entered in the display timezone (IST) and stored in UTC. */
    private static function utc(string $value): Carbon
    {
        return Carbon::parse($value, config('workspace.display_timezone'))->utc();
    }

    private function eventData(Request $request, bool $withType = true): array
    {
        $rules = ['title' => 'required|string|max:200', 'starts_at' => 'required|date', 'venue' => 'nullable|string|max:255', 'external_url' => 'nullable|url:http,https|max:2048'];
        $data = $request->validate($withType ? [...$rules, 'type' => 'required|in:hearing,meeting'] : $rules);
        $data['starts_at'] = self::utc($data['starts_at']);

        return $data;
    }

    /** Tells everyone else assigned to the case. The title carries no case facts. */
    private function notifyAssigned(int $actor, int $practice, int $case, string $key, string $title): void
    {
        foreach (DB::table('case_assignments')->where(['legal_case_id' => $case, 'active' => true])->where('user_id', '!=', $actor)->pluck('user_id') as $user) {
            Notices::send($user, $key, $title, "/practices/$practice/cases/$case");
        }
    }

    private function assertNoClash(int $case, $startsAt, ?int $except = null): void
    {
        abort_if(DB::table('calendar_events')->where('legal_case_id', $case)->whereNull('cancelled_at')->where('starts_at', $startsAt)
            ->when($except, fn ($q) => $q->where('id', '!=', $except))->exists(), 409, 'Another event for this case is already scheduled at that time.');
    }

    public function addEvent(Request $request, int $practice, int $case)
    {
        Access::matter($request->user(), $practice, $case, 'legal', true);
        $data = $this->eventData($request);
        $id = DB::transaction(function () use ($data, $practice, $case, $request) {
            DB::table('legal_cases')->where('id', $case)->lockForUpdate()->first();
            $this->assertNoClash($case, $data['starts_at']);
            $id = DB::table('calendar_events')->insertGetId([...$data, 'legal_case_id' => $case, 'created_by' => $request->user()->id, 'source' => 'practice-entered', 'created_at' => now(), 'updated_at' => now()]);
            Reminders::plan($id);
            Reminders::notifyTodayHearing($id);
            Audit::record($request->user()->id, 'calendar.event_recorded', 'calendar_event', $id);
            $this->notifyAssigned($request->user()->id, $practice, $case, "event.$id.1", 'A '.$data['type'].' was scheduled on your case.');

            return $id;
        });

        return back()->with('status', 'Practice-entered calendar event saved and reminders scheduled for assigned members.');
    }

    public function editEvent(Request $request, int $practice, int $case, int $event)
    {
        Access::matter($request->user(), $practice, $case, 'legal', true);
        $data = $this->eventData($request, false);
        $request->validate(['revision' => 'required|integer']);
        DB::transaction(function () use ($request, $practice, $case, $event, $data) {
            $record = DB::table('calendar_events')->where(['id' => $event, 'legal_case_id' => $case])->lockForUpdate()->first();
            abort_unless($record && ! $record->cancelled_at, 404);
            abort_unless($record->revision === (int) $request->revision, 409, 'Event changed. Reload before saving.');
            $this->assertNoClash($case, $data['starts_at'], $event);
            DB::table('calendar_events')->where('id', $event)->update([...$data, 'revision' => $record->revision + 1, 'updated_at' => now()]);
            Reminders::plan($event);
            Reminders::notifyTodayHearing($event);
            Audit::record($request->user()->id, 'calendar.event_changed', 'calendar_event', $event);
            $this->notifyAssigned($request->user()->id, $practice, $case, "event.$event.".($record->revision + 1), 'A '.$record->type.' on your case was changed.');
        });

        return back()->with('status', 'Event updated. Earlier reminders were superseded and new ones scheduled.');
    }

    public function cancelEvent(Request $request, int $practice, int $case, int $event)
    {
        Access::matter($request->user(), $practice, $case, 'legal', true);
        $request->validate(['revision' => 'required|integer']);
        DB::transaction(function () use ($request, $practice, $case, $event) {
            $record = DB::table('calendar_events')->where(['id' => $event, 'legal_case_id' => $case])->lockForUpdate()->first();
            abort_unless($record && ! $record->cancelled_at, 404);
            abort_unless($record->revision === (int) $request->revision, 409, 'Event changed. Reload before cancelling.');
            DB::table('calendar_events')->where('id', $event)->update(['cancelled_at' => now(), 'cancelled_by' => $request->user()->id, 'revision' => $record->revision + 1, 'updated_at' => now()]);
            Reminders::plan($event);
            Reminders::notifyTodayHearing($event);
            Audit::record($request->user()->id, 'calendar.event_cancelled', 'calendar_event', $event);
            $this->notifyAssigned($request->user()->id, $practice, $case, "event.$event.".($record->revision + 1), 'A '.$record->type.' on your case was cancelled.');
        });

        return back()->with('status', 'Event cancelled and its pending reminders withdrawn.');
    }

    public function calendar(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice);
        Access::require($member, 'case_records');
        $cases = Access::cases($request->user(), $member)->pluck('id');
        $events = DB::table('calendar_events')->whereIn('legal_case_id', $cases)->whereNull('cancelled_at')->orderBy('starts_at')->paginate(40);
        $tasks = DB::table('practice_tasks')->whereIn('legal_case_id', $cases)->when(! Access::allows($member, 'assign'), fn ($q) => $q->where('assigned_to', $request->user()->id))->orderBy('deadline')->limit(40)->get();

        return view('platform::calendar', compact('practice', 'member', 'events', 'tasks'));
    }

    public function team(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice);
        Access::require($member, 'manage_team');
        $members = DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')->where('practice_id', $practice)->select('memberships.*', 'users.name', 'users.email')->get();
        $invitations = DB::table('team_invitations')->where('practice_id', $practice)->orderByDesc('id')->get();
        $plan = DB::table('practice_entitlements')->where('practice_id', $practice)->first();
        $seats = ['used' => PracticeAccess::usedSeats($practice), 'reserved' => PracticeAccess::reservedSeats($practice), 'capacity' => $plan->lawyer_seats ?? null];

        return view('platform::team', compact('practice', 'member', 'members', 'invitations', 'plan', 'seats'));
    }

    public function invite(Request $request, int $practice, TeamService $teams)
    {
        $data = $request->validate(['email' => 'required|email|max:255', 'role' => 'required|in:senior_lawyer,junior_lawyer,clerk,accountant', 'fees' => 'sometimes|accepted']);
        $teams->invite($request->user(), $practice, $data['email'], $data['role'], $request->boolean('fees') ? ['fees'] : []);

        return back()->with('status', 'Invitation reserved and email queued. The recipient must verify their matching account and accept from My practices.');
    }

    public function acceptInvitation(Request $request, int $invitation, TeamService $teams)
    {
        $teams->accept($request->user(), $invitation);

        return redirect('/practices')->with('status', 'Invitation processed. Pending lawyer approval cannot be bypassed.');
    }

    public function cancelInvitation(Request $request, int $practice, int $invitation, TeamService $teams)
    {
        $teams->cancel($request->user(), $practice, $invitation);

        return back()->with('status', 'Invitation cancelled and its reservation released.');
    }

    public function changeMember(Request $request, int $practice, int $user, TeamService $teams)
    {
        $data = $request->validate(['status' => 'required|in:active,inactive']);
        $teams->changeMember($request->user(), $practice, $user, $data['status']);

        return back()->with('status', 'Membership updated. Deactivation removes case assignments; reactivation requires fresh assignment.');
    }
}
