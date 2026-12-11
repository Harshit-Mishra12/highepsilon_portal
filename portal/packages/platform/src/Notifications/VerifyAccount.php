<?php

namespace HighEpsilon\Platform\Notifications;

use HighEpsilon\Platform\Api\Links;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class VerifyAccount extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    protected function verificationUrl($notifiable)
    {
        return Links::signed('verification.verify', ['id' => $notifiable->getKey(), 'hash' => sha1($notifiable->getEmailForVerification())],
            now()->addMinutes((int) config('auth.verification.expire', 60)));
    }
}
