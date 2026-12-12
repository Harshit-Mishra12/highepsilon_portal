<?php

namespace HighEpsilon\Platform\Support;

use HighEpsilon\Platform\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * PL-06 membership rules. Eligibility is recomputed on every access, so a revoked link, assignment or membership removes
 * access immediately; history stays with the conversation and is not copied to anyone.
 */
final class Chat
{
    /** Booking states that count as a confirmed booking. Unpaid, cancelled and refunded ones do not. */
    public const BOOKED = ['confirmed', 'completed', 'needs_resolution'];

    /** @return list<int> */
    public static function eligible(object $conversation): array
    {
        if ($conversation->type === 'booking') {
            $pair = [(int) $conversation->client_id, (int) $conversation->lawyer_id];
            $booked = DB::table('bookings')->where(['client_id' => $pair[0], 'lawyer_id' => $pair[1]])->whereIn('status', self::BOOKED)->exists();

            return $booked && DB::table('users')->whereIn('id', $pair)->where('account_status', 'active')->count() === 2 ? $pair : [];
        }
        $admins = DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')
            ->where(['memberships.practice_id' => $conversation->practice_id, 'memberships.status' => 'active', 'memberships.role' => 'firm_administrator', 'users.account_status' => 'active'])
            ->pluck('users.id')->all();
        if ($conversation->type === 'practice_client') {
            $client = DB::table('practice_clients')->where('id', $conversation->practice_client_id)->first();
            $portal = $client && $client->portal_user_id && $client->linked_at
                && DB::table('users')->where(['id' => $client->portal_user_id, 'account_status' => 'active'])->exists() ? [$client->portal_user_id] : [];
            $lawyers = DB::table('case_assignments')->join('legal_cases', 'legal_cases.id', '=', 'case_assignments.legal_case_id')
                ->join('memberships', fn ($j) => $j->on('memberships.user_id', '=', 'case_assignments.user_id')->on('memberships.practice_id', '=', 'legal_cases.practice_id'))
                ->join('users', 'users.id', '=', 'case_assignments.user_id')
                ->where(['legal_cases.practice_client_id' => $conversation->practice_client_id, 'case_assignments.active' => true, 'memberships.status' => 'active', 'users.account_status' => 'active'])
                ->whereIn('memberships.role', ['senior_lawyer', 'junior_lawyer'])->pluck('users.id')->all();

            return $portal ? array_values(array_unique([...$portal, ...$admins, ...$lawyers])) : [];
        }
        $chosen = DB::table('conversation_members')->join('memberships', 'memberships.user_id', '=', 'conversation_members.user_id')
            ->join('users', 'users.id', '=', 'conversation_members.user_id')
            ->where(['conversation_members.conversation_id' => $conversation->id, 'conversation_members.active' => true, 'memberships.practice_id' => $conversation->practice_id,
                'memberships.status' => 'active', 'users.account_status' => 'active'])->pluck('users.id')->all();

        return array_values(array_unique([...$admins, ...$chosen]));
    }

    public static function sync(object $conversation): array
    {
        $eligible = self::eligible($conversation);
        DB::table('conversation_members')->where('conversation_id', $conversation->id)->whereNotIn('user_id', $eligible ?: [0])->where('active', true)
            ->update(['active' => false, 'updated_at' => now()]);
        foreach ($eligible as $user) {
            $updated = DB::table('conversation_members')->where(['conversation_id' => $conversation->id, 'user_id' => $user])->update(['active' => true, 'updated_at' => now()]);
            if (! $updated && ! DB::table('conversation_members')->where(['conversation_id' => $conversation->id, 'user_id' => $user])->exists()) {
                DB::table('conversation_members')->insertOrIgnore(['conversation_id' => $conversation->id, 'user_id' => $user, 'active' => true,
                    'last_read_message_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        return $eligible;
    }

    /** Returns the conversation when the user may read it now, else null. */
    public static function access(User $user, int $conversationId): ?object
    {
        $conversation = DB::table('conversations')->find($conversationId);
        if (! $conversation || $user->account_status !== 'active') {
            return null;
        }

        return in_array($user->id, self::sync($conversation), true) ? $conversation : null;
    }

    public static function forClient(int $practiceClientId, int $creator): object
    {
        $client = DB::table('practice_clients')->find($practiceClientId);
        DB::table('conversations')->insertOrIgnore(['type' => 'practice_client', 'practice_id' => $client->practice_id, 'practice_client_id' => $client->id,
            'title' => $client->name, 'created_by' => $creator, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('conversations')->where(['type' => 'practice_client', 'practice_client_id' => $client->id])->first();
    }

    public static function forBooking(object $booking, int $creator): object
    {
        $pair = ['type' => 'booking', 'client_id' => $booking->client_id, 'lawyer_id' => $booking->lawyer_id];
        DB::table('conversations')->insertOrIgnore([...$pair, 'title' => 'Consultation', 'created_by' => $creator, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('conversations')->where($pair)->first();
    }

    public static function unread(int $userId): int
    {
        return (int) DB::table('conversation_members')->join('messages', 'messages.conversation_id', '=', 'conversation_members.conversation_id')
            ->where(['conversation_members.user_id' => $userId, 'conversation_members.active' => true])->whereColumn('messages.id', '>', 'conversation_members.last_read_message_id')
            ->where('messages.sender_id', '!=', $userId)->count();
    }
}
