<?php

namespace HighEpsilon\Platform\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class ResetAccountPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;

    protected function resetUrl($notifiable)
    {
        $base = $notifiable->account_type === 'admin' ? config('platform.admin_url') : config('platform.website_url');

        return rtrim($base, '/').'/reset-password/'.$this->token.'?'.http_build_query(['email' => $notifiable->email]);
    }
}
