<?php

namespace HighEpsilon\Platform\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SA-05 protected audit log. Events are append-only (database triggers refuse updates and deletes) and carry actor, role, practice
 * when known, subject, server time and the observed IP. Never record legal text, chat contents, credentials or bank secrets here.
 */
final class Audit
{
    /** Tables whose rows belong to a practice, and how to find it. */
    private const PRACTICE_OF = [
        'practice' => null, 'team_invitation' => ['team_invitations', 'practice_id'], 'practice_client' => ['practice_clients', 'practice_id'],
        'legal_case' => ['legal_cases', 'practice_id'], 'stored_file' => ['stored_files', 'practice_id'], 'draft' => ['drafts', 'practice_id'],
        'conversation' => ['conversations', 'practice_id'],
    ];

    private const VIA_CASE = ['calendar_event' => 'calendar_events', 'practice_task' => 'practice_tasks', 'case_update' => 'case_updates', 'case_fee_entry' => 'case_fee_entries'];

    public static function record(?int $actor, string $action, string $type, int|string $id, ?int $practice = null): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => $actor, 'actor_role' => self::roleOf($actor), 'practice_id' => $practice ?? self::practiceOf($type, $id),
            'action' => $action, 'subject_type' => $type, 'subject_id' => (string) $id, 'ip_address' => request()->ip(), 'created_at' => now(),
        ]);
    }

    private static function roleOf(?int $actor): ?string
    {
        if (! $actor) {
            return null;
        }
        $user = DB::table('users')->where('id', $actor)->first(['account_type', 'admin_role']);

        return $user ? ($user->account_type === 'admin' ? ($user->admin_role ?: 'admin') : $user->account_type) : null;
    }

    private static function practiceOf(string $type, int|string $id): ?int
    {
        if (! ctype_digit((string) $id)) {
            return null;
        }
        if ($type === 'practice') {
            return (int) $id;
        }
        if (isset(self::PRACTICE_OF[$type])) {
            [$table, $column] = self::PRACTICE_OF[$type];

            return DB::table($table)->where('id', $id)->value($column);
        }
        if (isset(self::VIA_CASE[$type]) && Schema::hasColumn(self::VIA_CASE[$type], 'legal_case_id')) {
            $case = DB::table(self::VIA_CASE[$type])->where('id', $id)->value('legal_case_id');

            return $case ? DB::table('legal_cases')->where('id', $case)->value('practice_id') : null;
        }

        return null;
    }
}
