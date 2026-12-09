<?php

namespace OmEpsilon\Platform\Support;

use Illuminate\Support\Facades\DB;
use OmEpsilon\Platform\Models\User;
use OmEpsilon\Platform\Notifications\PlatformNotice;

/** In-app notice with a unique event key (deduplicated) plus optional privacy-safe email. Delivery never changes business state. */
final class Notices
{
    public static function send(int $userId, string $eventKey, string $title, ?string $url = null, bool $email = true): bool
    {
        $inserted = DB::table('platform_notices')->insertOrIgnore(['user_id' => $userId, 'event_key' => mb_substr($eventKey, 0, 255), 'title' => $title,
            'url' => $url, 'created_at' => now(), 'updated_at' => now()]) > 0;
        if ($inserted && $email && config('workspace.email_notices')) {
            $user = User::find($userId);
            if ($user && $user->account_status === 'active' && $user->hasVerifiedEmail()) {
                try {
                    $user->notify((new PlatformNotice($title, $url))->afterCommit());
                } catch (\Throwable) {
                    // A mail failure is not allowed to alter the underlying record; the in-app notice remains.
                }
            }
        }

        return $inserted;
    }
}
