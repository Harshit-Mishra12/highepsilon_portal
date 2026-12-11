<?php

namespace HighEpsilon\Platform\Support;

use HighEpsilon\Platform\Jobs\SendPush;
use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Notifications\PlatformNotice;
use HighEpsilon\Platform\Push\Push;
use Illuminate\Support\Facades\DB;

/** In-app notice with a unique event key (deduplicated) plus optional privacy-safe email. Delivery never changes business state. */
final class Notices
{
    public static function send(int $userId, string $eventKey, string $title, ?string $url = null, bool $email = true): bool
    {
        $inserted = DB::table('platform_notices')->insertOrIgnore(['user_id' => $userId, 'event_key' => mb_substr($eventKey, 0, 255), 'title' => $title,
            'url' => $url, 'created_at' => now(), 'updated_at' => now()]) > 0;
        if ($inserted) {
            $id = (int) DB::table('platform_notices')->where(['user_id' => $userId, 'event_key' => mb_substr($eventKey, 0, 255)])->value('id');
            if (Push::sender()) {
                try {
                    SendPush::dispatch($userId, $id)->afterCommit();
                } catch (\Throwable) {
                    // As with mail, a delivery problem never alters the underlying record.
                }
            }
        }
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
