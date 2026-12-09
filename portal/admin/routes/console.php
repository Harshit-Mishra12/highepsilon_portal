<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use OmEpsilon\Platform\Models\User;
use OmEpsilon\Platform\Support\Audit;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('app:create-admin {email} {--name=Platform Administrator}', function () {
    $email = $this->argument('email');
    $password = $this->secret('Choose an individual password (12+ characters, letters and numbers)');
    $validator = Validator::make(['email' => $email, 'password' => $password], [
        'email' => 'required|email|unique:users', 'password' => ['required', Password::min(12)->letters()->numbers()],
    ]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }
    $user = new User(['name' => $this->option('name'), 'email' => $email, 'password' => $password]);
    $user->forceFill(['account_type' => 'admin', 'admin_role' => 'super_admin', 'account_status' => 'active', 'email_verified_at' => now()])->save();
    Audit::record($user->id, 'admin.provisioned_by_operator', 'user', $user->id);
    $this->info('Individual administrator provisioned. No default credentials were created.');

    return 0;
})->purpose('Provision an administrator using authorised server access and a hidden password prompt');

// The backend runs queue workers and scheduled jobs (ADR-003): `php artisan schedule:work` (or cron calling schedule:run)
// beside `php artisan queue:work`.
Illuminate\Support\Facades\Schedule::command('platform:send-reminders')->everyMinute()->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('platform:expire-reservations')->everyMinute()->withoutOverlapping();
