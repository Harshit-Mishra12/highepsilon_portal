<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Api\Api;
use HighEpsilon\Platform\Events\MessagePosted;
use HighEpsilon\Platform\Meet\MeetLinks;
use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\Chat;
use HighEpsilon\Platform\Support\Notices;
use HighEpsilon\Platform\Support\PracticeAccess as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** PL-06 persistent chat: practice-Client, confirmed-booking and firm group conversations, with realtime delivery and a polling fallback. */
class ChatController extends Controller
{
    private function conversation(Request $request, int $id): object
    {
        $conversation = Chat::access($request->user(), $id);
        abort_unless($conversation, 404);

        return $conversation;
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $conversations = DB::table('conversation_members')->join('conversations', 'conversations.id', '=', 'conversation_members.conversation_id')
            ->leftJoin('practices', 'practices.id', '=', 'conversations.practice_id')->where(['conversation_members.user_id' => $user->id, 'conversation_members.active' => true])
            ->select('conversations.*', 'practices.name as practice', 'conversation_members.last_read_message_id',
                DB::raw('(select max(id) from messages where messages.conversation_id = conversations.id) as last_message_id'),
                DB::raw('(select count(*) from messages where messages.conversation_id = conversations.id and messages.id > conversation_members.last_read_message_id and messages.sender_id <> '.(int) $user->id.') as unread'))
            ->orderByDesc('last_message_id')->get()->filter(fn ($c) => Chat::access($user, $c->id))->map(fn ($c) => $this->named($c, $user))->values();
        // Relationships the user may start a conversation for.
        $startable = collect();
        if ($user->account_type === 'client') {
            $startable = DB::table('practice_clients')->join('practices', 'practices.id', '=', 'practice_clients.practice_id')
                ->where('practice_clients.portal_user_id', $user->id)->whereNotNull('practice_clients.linked_at')
                ->get(['practice_clients.id', 'practices.name as label']);
        } else {
            foreach (DB::table('memberships')->join('practices', 'practices.id', '=', 'memberships.practice_id')->where(['memberships.user_id' => $user->id, 'memberships.status' => 'active'])
                ->whereIn('memberships.role', Access::LAWYERS)->get(['memberships.*', 'practices.name as practice']) as $member) {
                $clients = DB::table('practice_clients')->where('practice_id', $member->practice_id)->whereNotNull('linked_at')->whereNotNull('portal_user_id')
                    ->when($member->role !== 'firm_administrator', fn ($q) => $q->whereIn('id', Access::cases($user, $member)->pluck('practice_client_id')))
                    ->orderBy('name')->get(['id', 'name']);
                foreach ($clients as $client) {
                    $startable->push((object) ['id' => $client->id, 'label' => $client->name.' — '.$member->practice]);
                }
            }
        }

        return view('platform::messages', ['conversations' => $conversations, 'startable' => $startable->reject(fn ($s) => $conversations->contains('practice_client_id', $s->id))->values()]);
    }

    /** A booking conversation is shown to each side under the other person's name. */
    private function named(object $conversation, User $viewer): object
    {
        if ($conversation->type === 'booking') {
            $other = $viewer->id === (int) $conversation->client_id ? $conversation->lawyer_id : $conversation->client_id;
            $conversation->title = (string) DB::table('users')->where('id', $other)->value('name');
            $conversation->practice = 'Consultation booking';
        }

        return $conversation;
    }

    public function startBooking(Request $request, int $booking)
    {
        $user = $request->user();
        $record = DB::table('bookings')->where('id', $booking)->whereIn('status', Chat::BOOKED)
            ->where(fn ($q) => $q->where('client_id', $user->id)->orWhere('lawyer_id', $user->id))->first();
        abort_unless($record, 404);
        $conversation = Chat::forBooking($record, $user->id);
        abort_unless(Chat::access($user, $conversation->id), 404);

        return redirect('/messages/'.$conversation->id);
    }

    public function start(Request $request, int $client)
    {
        $record = DB::table('practice_clients')->find($client);
        abort_unless($record && $record->linked_at && $record->portal_user_id, 404);
        $conversation = Chat::forClient($client, $request->user()->id);
        if (! Chat::access($request->user(), $conversation->id)) {
            abort(404);
        }

        return redirect('/messages/'.$conversation->id);
    }

    private function payload(object $message, int $viewer): array
    {
        return ['id' => $message->id, 'mine' => $message->sender_id === $viewer, 'sender' => $message->sender, 'body' => $message->body,
            'file' => $message->stored_file_id ? ['name' => $message->original_name, 'url' => '/messages/'.$message->conversation_id.'/files/'.$message->id] : null,
            'at' => Carbon::parse($message->created_at, 'UTC')->timezone(config('workspace.display_timezone'))->format('d M H:i'),
            'client_message_id' => $message->client_message_id];
    }

    private function messages(int $conversation, int $after, int $limit)
    {
        return DB::table('messages')->join('users', 'users.id', '=', 'messages.sender_id')->leftJoin('stored_files', 'stored_files.id', '=', 'messages.stored_file_id')
            ->where('messages.conversation_id', $conversation)->where('messages.id', '>', $after)
            ->select('messages.*', 'users.name as sender', 'stored_files.original_name');
    }

    private function markRead(int $conversation, int $user, int $upTo): void
    {
        DB::table('conversation_members')->where(['conversation_id' => $conversation, 'user_id' => $user])->where('last_read_message_id', '<', $upTo)
            ->update(['last_read_message_id' => $upTo, 'updated_at' => now()]);
    }

    private function attachable(Request $request, object $conversation)
    {
        $user = $request->user();
        $query = DB::table('stored_files')->whereNull('deleted_at')->where('scan_status', 'clean')->orderByDesc('id')->limit(50);
        if ($user->account_type === 'client' || $conversation->type === 'booking') {
            return $query->where(['owner_id' => $user->id, 'scope' => 'personal'])->get(['id', 'original_name']);
        }
        $member = DB::table('memberships')->where(['practice_id' => $conversation->practice_id, 'user_id' => $user->id, 'status' => 'active'])->first();
        if ($conversation->type === 'practice_client' && ! Access::allows($member, 'share')) {
            return collect();
        }
        $cases = Access::cases($user, $member)->when($conversation->type === 'practice_client', fn ($q) => $q->where('practice_client_id', $conversation->practice_client_id))->pluck('legal_cases.id');

        return $query->where('practice_id', $conversation->practice_id)->where(fn ($q) => $q->whereIn('legal_case_id', $cases)
            ->orWhere(fn ($p) => $p->whereNull('legal_case_id')->where('scope', 'practice')->when($conversation->type === 'practice_client', fn ($x) => $x->whereRaw('1 = 0'))))
            ->get(['id', 'original_name']);
    }

    public function show(Request $request, int $id)
    {
        $conversation = $this->conversation($request, $id);
        $messages = $this->messages($id, 0, 0)->orderByDesc('messages.id')->limit(50)->get()->reverse()->values();
        $this->markRead($id, $request->user()->id, (int) ($messages->last()->id ?? 0));
        $members = DB::table('conversation_members')->join('users', 'users.id', '=', 'conversation_members.user_id')
            ->where(['conversation_id' => $id, 'conversation_members.active' => true])->pluck('users.name');
        $conversation->practice = DB::table('practices')->where('id', $conversation->practice_id)->value('name');
        $practice = $this->named($conversation, $request->user())->practice;
        $realtime = config('broadcasting.default') === 'reverb' ? ['key' => config('broadcasting.connections.reverb.key'),
            'host' => config('broadcasting.connections.reverb.public.host'), 'port' => config('broadcasting.connections.reverb.public.port'),
            'scheme' => config('broadcasting.connections.reverb.public.scheme')] : null;

        return view('platform::conversation', ['conversation' => $conversation, 'practice' => $practice, 'members' => $members, 'realtime' => $realtime,
            'messages' => $messages->map(fn ($m) => $this->payload($m, $request->user()->id)), 'files' => $this->attachable($request, $conversation),
            'meet' => MeetLinks::enabled() && $this->maySendMeet($request->user(), $conversation)]);
    }

    public function poll(Request $request, int $id)
    {
        $this->conversation($request, $id);
        $after = max(0, (int) $request->query('after'));
        $messages = $this->messages($id, $after, 100)->orderBy('messages.id')->limit(100)->get();
        if ($messages->isNotEmpty()) {
            $this->markRead($id, $request->user()->id, (int) $messages->last()->id);
        }

        return response()->json(['messages' => $messages->map(fn ($m) => $this->payload($m, $request->user()->id))], 200, ['Cache-Control' => 'no-store']);
    }

    public function send(Request $request, int $id)
    {
        $conversation = $this->conversation($request, $id);
        $user = $request->user();
        // A booking is a paid commitment already made, so answering it does not depend on a practice plan.
        if ($user->account_type !== 'client' && $conversation->type !== 'booking') {
            Access::membership($user, $conversation->practice_id, true); // practice side needs a current verified plan to write
        }
        $data = $request->validate(['body' => 'nullable|required_without:stored_file_id|string|max:5000', 'stored_file_id' => 'nullable|integer', 'client_message_id' => 'required|uuid']);
        $existing = DB::table('messages')->where(['sender_id' => $user->id, 'client_message_id' => $data['client_message_id']])->first();
        if (! $existing) {
            if ($data['stored_file_id'] ?? null) {
                abort_unless($this->attachable($request, $conversation)->contains('id', (int) $data['stored_file_id']), 422, 'That file cannot be attached here.');
            }
            $existing = $this->post($id, $user->id, $data['client_message_id'], trim((string) ($data['body'] ?? '')) ?: null, $data['stored_file_id'] ?? null);
        }
        $this->markRead($id, $user->id, $existing->id);
        if (! Api::isPage($request)) {
            $message = $this->messages($id, $existing->id - 1, 1)->where('messages.id', $existing->id)->first();

            return response()->json(['message' => $this->payload($message, $user->id)]);
        }

        return redirect('/messages/'.$id);
    }

    /** Stores one message and tells the other members. */
    private function post(int $id, int $sender, string $key, ?string $body, mixed $file = null): object
    {
        DB::table('messages')->insertOrIgnore(['conversation_id' => $id, 'sender_id' => $sender, 'client_message_id' => $key,
            'body' => $body, 'stored_file_id' => $file, 'created_at' => now()]);
        $message = DB::table('messages')->where(['sender_id' => $sender, 'client_message_id' => $key])->first();
        abort_unless($message->conversation_id === $id, 409);
        DB::table('conversations')->where('id', $id)->update(['updated_at' => now()]);
        if ($message->stored_file_id) {
            Audit::record($sender, 'message.file_attached', 'stored_file', $message->stored_file_id);
        }
        foreach (DB::table('conversation_members')->where(['conversation_id' => $id, 'active' => true])->where('user_id', '!=', $sender)->pluck('user_id') as $recipient) {
            Notices::send($recipient, 'message.'.$id.'.'.now()->format('YmdH'), 'You have a new message.', '/messages/'.$id, false);
        }
        try {
            event(new MessagePosted($id, $message->id));
        } catch (\Throwable) {
            // Realtime delivery is best effort; the message is stored and polling delivers it.
        }

        return $message;
    }

    /** ADR-005: only a lawyer sends meeting links: their own consultation, or a practice conversation they belong to. */
    private function maySendMeet(User $user, object $conversation, bool $replace = false): bool
    {
        if ($user->account_type === 'client') {
            return ! $replace && in_array($conversation->type, ['booking', 'practice_client'], true);
        }
        if ($user->account_type !== 'lawyer') {
            return false;
        }
        if ($conversation->type === 'booking') {
            return (int) $conversation->lawyer_id === $user->id;
        }

        return DB::table('memberships')->where(['practice_id' => $conversation->practice_id, 'user_id' => $user->id, 'status' => 'active'])
            ->whereIn('role', Access::LAWYERS)->exists();
    }

    /** One lawyer and one client share the pair's link; anything with more people, or a team, has its own. */
    private function meetUrl(User $user, object $conversation, bool $replace): string
    {
        $lawyer = $user->account_type === 'lawyer' ? $user->id : null;
        $client = null;
        if ($conversation->type === 'booking') {
            $lawyer = (int) $conversation->lawyer_id;
            $client = (int) $conversation->client_id;
        } elseif ($conversation->type === 'practice_client') {
            $portal = (int) DB::table('practice_clients')->where('id', $conversation->practice_client_id)->value('portal_user_id');
            $others = array_values(array_diff(Chat::eligible($conversation), [$user->id]));
            if ($user->account_type === 'lawyer') {
                $client = $others === [$portal] ? $portal : null;
            } elseif ($user->id === $portal && count($others) === 1) {
                $lawyer = (int) $others[0];
                $client = $portal;
            }
        }
        if (! $lawyer || ! $client) {
            return MeetLinks::room($conversation->id, $replace);
        }

        return ($replace ? MeetLinks::replace($lawyer, $client) : MeetLinks::ensure($lawyer, $client))->url;
    }

    public function meet(Request $request, int $id)
    {
        $conversation = $this->conversation($request, $id);
        $user = $request->user();
        $data = $request->validate(['client_message_id' => 'required|uuid', 'replace' => 'nullable|boolean']);
        $replace = $request->boolean('replace');
        abort_unless($this->maySendMeet($user, $conversation, $replace), 403, $replace ? 'Only a lawyer can replace a meeting link.' : 'You cannot send a meeting link here.');
        abort_unless(MeetLinks::enabled(), 503, 'Google Meet links are not switched on.');
        if ($user->account_type === 'lawyer' && $conversation->type !== 'booking') {
            Access::membership($user, $conversation->practice_id, true);
        }
        // A double press carries the same key: one link, one message.
        if (! DB::table('messages')->where(['sender_id' => $user->id, 'client_message_id' => $data['client_message_id']])->exists()) {
            try {
                $url = $this->meetUrl($user, $conversation, $request->boolean('replace'));
            } catch (\Throwable $e) {
                report($e);
                abort(409, 'The meeting link could not be created right now. Please try again in a few minutes.');
            }
            $this->post($id, $user->id, $data['client_message_id'], 'Join our Google Meet: '.$url);
        }

        return redirect('/messages/'.$id);
    }

    public function file(Request $request, int $id, int $message)
    {
        $this->conversation($request, $id);
        $record = DB::table('messages')->where(['id' => $message, 'conversation_id' => $id])->whereNotNull('stored_file_id')->first();
        abort_unless($record, 404);
        $file = DB::table('stored_files')->where('id', $record->stored_file_id)->whereNull('deleted_at')->first();
        abort_unless($file && $file->scan_status === 'clean' && Storage::disk('local')->exists($file->path), 404);
        Audit::record($request->user()->id, 'message.file_downloaded', 'stored_file', $file->id);
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $file->original_name) ?: 'file-'.$file->id;

        return Storage::disk('local')->download($file->path, $name, ['Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store', 'Content-Security-Policy' => 'sandbox']);
    }

    // ---- firm groups ----------------------------------------------------------

    public function groups(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice);
        $groups = DB::table('conversations')->where(['practice_id' => $practice, 'type' => 'firm_group'])->orderBy('title')->get()
            ->filter(fn ($g) => $member->role === 'firm_administrator' || Chat::access($request->user(), $g->id))->values();
        $team = DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')->where(['memberships.practice_id' => $practice, 'memberships.status' => 'active'])
            ->orderBy('users.name')->get(['users.id', 'users.name', 'memberships.role']);
        $current = DB::table('conversation_members')->whereIn('conversation_id', $groups->pluck('id'))->where('active', true)->get()->groupBy('conversation_id');

        return view('platform::groups', compact('practice', 'member', 'groups', 'team', 'current'));
    }

    private function chosen(Request $request, int $practice): array
    {
        $data = $request->validate(['members' => 'nullable|array', 'members.*' => 'integer']);

        return DB::table('memberships')->where(['practice_id' => $practice, 'status' => 'active'])->whereIn('user_id', $data['members'] ?? [])->pluck('user_id')->all();
    }

    public function createGroup(Request $request, int $practice)
    {
        $member = Access::membership($request->user(), $practice, true);
        Access::require($member, 'manage_team');
        $data = $request->validate(['title' => 'required|string|max:120']);
        $users = $this->chosen($request, $practice);
        $id = DB::transaction(function () use ($request, $practice, $data, $users) {
            $id = DB::table('conversations')->insertGetId(['type' => 'firm_group', 'practice_id' => $practice, 'title' => $data['title'], 'created_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now()]);
            foreach (array_unique([...$users, $request->user()->id]) as $user) {
                DB::table('conversation_members')->insert(['conversation_id' => $id, 'user_id' => $user, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
            Audit::record($request->user()->id, 'chat.group_created', 'conversation', $id);

            return $id;
        });

        return redirect('/messages/'.$id);
    }

    public function groupMembers(Request $request, int $practice, int $group)
    {
        $member = Access::membership($request->user(), $practice, true);
        Access::require($member, 'manage_team');
        abort_unless(DB::table('conversations')->where(['id' => $group, 'practice_id' => $practice, 'type' => 'firm_group'])->exists(), 404);
        $users = $this->chosen($request, $practice);
        DB::transaction(function () use ($group, $users) {
            DB::table('conversation_members')->where('conversation_id', $group)->whereNotIn('user_id', $users ?: [0])->update(['active' => false, 'updated_at' => now()]);
            foreach ($users as $user) {
                DB::table('conversation_members')->updateOrInsert(['conversation_id' => $group, 'user_id' => $user], ['active' => true, 'updated_at' => now()]);
            }
        });
        Audit::record($request->user()->id, 'chat.group_members_changed', 'conversation', $group);

        return back()->with('status', 'Group members updated. Removed members lose access immediately; Firm Administrators always have access.');
    }
}
