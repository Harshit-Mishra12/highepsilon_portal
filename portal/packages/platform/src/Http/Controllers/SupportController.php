<?php

namespace OmEpsilon\Platform\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OmEpsilon\Platform\Support\AdminAccess;
use OmEpsilon\Platform\Support\Audit;
use OmEpsilon\Platform\Support\Notices;

/** SA-05 support: requesters see only their own tickets; staff with the support capability work the queue (Admin app). */
class SupportController extends Controller
{
    public const CATEGORIES = ['account' => 'Account and sign-in', 'verification' => 'Lawyer verification', 'files' => 'Files and sharing', 'documents' => 'Drafts and documents',
        'practice' => 'Practice workspace', 'privacy' => 'Privacy and deletion', 'other' => 'Something else'];

    public const STATUSES = ['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];

    public function index(Request $request)
    {
        $tickets = DB::table('support_tickets')->where('requester_id', $request->user()->id)->orderByDesc('updated_at')->paginate(20);

        return view('platform::support', ['tickets' => $tickets, 'categories' => self::CATEGORIES]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['category' => 'required|in:'.implode(',', array_keys(self::CATEGORIES)), 'subject' => 'required|string|max:150', 'body' => 'required|string|max:5000']);
        $id = DB::transaction(function () use ($request, $data) {
            $id = DB::table('support_tickets')->insertGetId(['requester_id' => $request->user()->id, 'category' => $data['category'], 'subject' => $data['subject'],
                'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('support_replies')->insert(['support_ticket_id' => $id, 'author_id' => $request->user()->id, 'body' => $data['body'], 'created_at' => now()]);
            Audit::record($request->user()->id, 'support.ticket_created', 'support_ticket', $id);

            return $id;
        });

        return redirect('/support/'.$id)->with('status', 'Ticket created. Do not include passwords or one-time codes in support messages.');
    }

    public static function thread(int $id)
    {
        return DB::table('support_replies')->join('users', 'users.id', '=', 'support_replies.author_id')->where('support_ticket_id', $id)->orderBy('support_replies.id')
            ->get(['support_replies.*', 'users.name', 'users.account_type']);
    }

    public function show(Request $request, int $id)
    {
        $ticket = DB::table('support_tickets')->where(['id' => $id, 'requester_id' => $request->user()->id])->first();
        abort_unless($ticket, 404);

        return view('platform::support-ticket', ['ticket' => $ticket, 'replies' => self::thread($id), 'staff' => false, 'categories' => self::CATEGORIES]);
    }

    public function reply(Request $request, int $id)
    {
        $data = $request->validate(['body' => 'required|string|max:5000']);
        $ticket = DB::table('support_tickets')->where(['id' => $id, 'requester_id' => $request->user()->id])->first();
        abort_unless($ticket, 404);
        abort_if($ticket->status === 'closed', 409, 'This ticket is closed. Open a new ticket.');
        DB::table('support_replies')->insert(['support_ticket_id' => $id, 'author_id' => $request->user()->id, 'body' => $data['body'], 'created_at' => now()]);
        DB::table('support_tickets')->where('id', $id)->update(['status' => $ticket->status === 'resolved' ? 'open' : $ticket->status, 'updated_at' => now()]);
        if ($ticket->assigned_to) {
            Notices::send($ticket->assigned_to, 'support.reply.'.$id.'.'.now()->format('YmdHi'), 'A requester replied to a support ticket.', null, false);
        }

        return back()->with('status', 'Reply sent.');
    }

    // ---- staff (Admin app) ---------------------------------------------------

    public function queue(Request $request)
    {
        $data = $request->validate(['status' => 'nullable|in:'.implode(',', array_keys(self::STATUSES)), 'mine' => 'nullable|boolean']);
        $tickets = DB::table('support_tickets')->join('users', 'users.id', '=', 'support_tickets.requester_id')->leftJoin('users as staff', 'staff.id', '=', 'support_tickets.assigned_to')
            ->where('support_tickets.status', $data['status'] ?? 'open')->when($data['mine'] ?? false, fn ($q) => $q->where('support_tickets.assigned_to', $request->user()->id))
            ->orderBy('support_tickets.updated_at')->select('support_tickets.*', 'users.name as requester', 'users.account_type', 'staff.name as assignee')->paginate(30)->withQueryString();

        return view('platform::support-queue', ['tickets' => $tickets, 'filters' => $data, 'categories' => self::CATEGORIES]);
    }

    public function staffShow(Request $request, int $id)
    {
        $ticket = DB::table('support_tickets')->join('users', 'users.id', '=', 'support_tickets.requester_id')->where('support_tickets.id', $id)
            ->first(['support_tickets.*', 'users.name as requester', 'users.email as requester_email', 'users.account_type']);
        abort_unless($ticket, 404);
        $staff = DB::table('users')->where(['account_type' => 'admin', 'account_status' => 'active'])->get()->filter(fn ($u) => AdminAccess::can(\OmEpsilon\Platform\Models\User::find($u->id), 'support'))->values();
        Audit::record($request->user()->id, 'support.ticket_viewed', 'support_ticket', $id);

        return view('platform::support-ticket', ['ticket' => $ticket, 'replies' => self::thread($id), 'staff' => true, 'staffList' => $staff, 'categories' => self::CATEGORIES]);
    }

    public function staffUpdate(Request $request, int $id)
    {
        $data = $request->validate(['body' => 'nullable|string|max:5000', 'status' => 'required|in:'.implode(',', array_keys(self::STATUSES)), 'assigned_to' => 'nullable|integer']);
        $ticket = DB::table('support_tickets')->find($id);
        abort_unless($ticket, 404);
        if ($data['assigned_to'] ?? null) {
            $assignee = \OmEpsilon\Platform\Models\User::find($data['assigned_to']);
            abort_unless($assignee && AdminAccess::can($assignee, 'support'), 422, 'Assign only to staff with the support capability.');
        }
        // PL-06: support chat is limited to assigned duties. Only the member of staff the ticket ends up assigned to can write to the requester.
        abort_if(trim((string) ($data['body'] ?? '')) !== '' && (int) ($data['assigned_to'] ?? 0) !== (int) $request->user()->id, 403, 'Only the assigned staff member can reply. Assign the ticket to yourself first.');
        DB::transaction(function () use ($request, $id, $data) {
            if (trim((string) ($data['body'] ?? '')) !== '') {
                DB::table('support_replies')->insert(['support_ticket_id' => $id, 'author_id' => $request->user()->id, 'body' => $data['body'], 'created_at' => now()]);
            }
            DB::table('support_tickets')->where('id', $id)->update(['status' => $data['status'], 'assigned_to' => $data['assigned_to'] ?? null, 'updated_at' => now()]);
            Audit::record($request->user()->id, 'support.ticket_updated', 'support_ticket', $id);
        });
        if (trim((string) ($data['body'] ?? '')) !== '' || $data['status'] !== $ticket->status) {
            Notices::send($ticket->requester_id, 'support.update.'.$id.'.'.now()->format('YmdHi'), 'Your support ticket was updated.', '/support/'.$id);
        }

        return back()->with('status', 'Ticket updated.');
    }
}
