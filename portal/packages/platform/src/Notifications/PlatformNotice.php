<?php

namespace HighEpsilon\Platform\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Generic text only: notices never contain case facts, document contents or payment details. */
class PlatformNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $title, public ?string $url = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('HighEpsilon notification')->line($this->title)
            ->action('Sign in to view', rtrim(config('platform.website_url'), '/').($this->url ?? '/dashboard'))
            ->line('Details are only available after you sign in.');
    }
}
