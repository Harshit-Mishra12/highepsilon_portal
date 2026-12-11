<?php

namespace HighEpsilon\Platform\Support;

use HighEpsilon\Platform\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Single decision point for every stored-file read: owner, practice/case permission, or an active explicit share. */
final class FileAccess
{
    public static function canRead(User $user, object $file): bool
    {
        if ($file->deleted_at || $user->account_status !== 'active' || ! $user->hasVerifiedEmail()) {
            return false;
        }
        if ($file->owner_id === $user->id && $file->scope === 'personal') {
            return true;
        }
        if ($file->practice_id && self::practiceCanRead($user, $file)) {
            return true;
        }
        // Explicit share to this user (practice -> client).
        if (DB::table('file_shares')->where(['stored_file_id' => $file->id, 'direction' => 'to_client', 'recipient_user_id' => $user->id])->whereNull('revoked_at')->exists()) {
            return true;
        }
        // Client submission to a practice relationship: readable by members who can access that client's records.
        $submissions = DB::table('file_shares')->join('practice_clients', 'practice_clients.id', '=', 'file_shares.practice_client_id')
            ->where(['file_shares.stored_file_id' => $file->id, 'file_shares.direction' => 'from_client'])->whereNull('file_shares.revoked_at')
            ->whereColumn('practice_clients.portal_user_id', 'file_shares.granted_by')->get(['practice_clients.practice_id', 'practice_clients.id']);
        foreach ($submissions as $submission) {
            if (self::clientRecordVisible($user, $submission->practice_id, $submission->id)) {
                return true;
            }
        }

        return false;
    }

    public static function practiceCanRead(User $user, object $file): bool
    {
        $member = self::member($user, $file->practice_id);
        if (! $member || ! PracticeAccess::allows($member, 'case_records')) {
            return false;
        }
        if ($file->legal_case_id) {
            return PracticeAccess::cases($user, $member)->where('legal_cases.id', $file->legal_case_id)->exists();
        }

        return true;
    }

    public static function clientRecordVisible(User $user, int $practice, int $client): bool
    {
        $member = self::member($user, $practice);
        if (! $member || ! PracticeAccess::allows($member, 'case_records')) {
            return false;
        }

        return $member->role === 'firm_administrator' || PracticeAccess::cases($user, $member)->where('practice_client_id', $client)->exists();
    }

    private static function member(User $user, int $practice): ?object
    {
        try {
            return PracticeAccess::membership($user, $practice);
        } catch (HttpException) {
            return null;
        }
    }
}
