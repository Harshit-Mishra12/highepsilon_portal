<?php

namespace HighEpsilon\Platform\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Account security messages (email change, deletion confirmation). */
class AccountLink extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $subject, public string $text, public ?string $url, public ?string $button) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('HighEpsilon: '.$this->subject)->line($this->text);

        return $this->url ? $mail->action($this->button ?? 'Open', $this->url) : $mail;
    }
}
