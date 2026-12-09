<?php

namespace OmEpsilon\Platform\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use OmEpsilon\Platform\Api\Links;

class VerifyAccount extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    protected function verificationUrl($notifiable)
    {
        return Links::signed('verification.verify', ['id' => $notifiable->getKey(), 'hash' => sha1($notifiable->getEmailForVerification())],
            now()->addMinutes((int) config('auth.verification.expire', 60)));
    }
}
