<?php

namespace HighEpsilon\Platform\Push;

use Illuminate\Support\Facades\DB;

/**
 * PUSH-02: turns an in-app notice into a push to the user's active devices. The payload carries references only
 * (notice id and kind). Notice titles can name clients or cases, so they are never put in a push. The app reads the notice
 * after the user opens it. A delivery failure never changes business state.
 * Driver `none` (default) sends nothing; `fake` records messages (local/testing only); `fcm` delivers through Firebase.
 */
final class Push
{
    public static function sender(): ?Sender
    {
        return match (config('workspace.push_driver', 'none')) {
            'fake' => app()->environment(['local', 'testing']) ? app(FakeSender::class) : null,
            'fcm' => FcmSender::fromConfig(),
            default => null,
        };
    }

    public static function toUser(int $userId, int $noticeId): int
    {
        $sender = self::sender();
        if (! $sender) {
            return 0;
        }
        $sent = 0;
        $message = ['title' => 'HighEpsilon', 'body' => 'You have a new notification.', 'data' => ['type' => 'notice', 'notice_id' => $noticeId]];
        foreach (DB::table('device_tokens')->where('user_id', $userId)->whereNull('revoked_at')->get() as $device) {
            try {
                if ($sender->send($device->platform, $device->token, $message)) {
                    $sent++;
                } else {
                    DB::table('device_tokens')->where('id', $device->id)->update(['revoked_at' => now(), 'updated_at' => now()]);
                }
            } catch (\Throwable) {
                // Provider outage: the notice stays in the app.
            }
        }

        return $sent;
    }
}
