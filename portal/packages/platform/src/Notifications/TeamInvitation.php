<?php

namespace OmEpsilon\Platform\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class TeamInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $invitation) {}

    public function via(object $notifiable): array { return ['mail']; }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return DB::table('team_invitations')->where('id', $this->invitation)->whereIn('status', ['pending', 'awaiting_approval'])->where('expires_at', '>', now())->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $invite = DB::table('team_invitations')->find($this->invitation);
        $url = in_array($invite->role, ['clerk', 'accountant'], true)
            ? \OmEpsilon\Platform\Api\Links::signed('team.setup', ['invitation' => $invite->id, 'hash' => sha1($invite->email)], \Illuminate\Support\Carbon::parse($invite->expires_at, 'UTC'))
            : rtrim(config('platform.website_url'), '/').'/register/lawyer';
        return (new MailMessage)->subject('Om Epsilon team invitation')
            ->line('You have received an individual practice invitation. Lawyer access still requires professional review.')
            ->line('If you already have the matching account, sign in and open My practices to accept. Otherwise use the setup link below, verify your email, then accept there.')
            ->action('Open account setup', $url)->line('This invitation expires at '.$invite->expires_at.' UTC. Ignore it if unexpected.');
    }
}
