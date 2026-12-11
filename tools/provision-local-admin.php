<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use HighEpsilon\Platform\Models\User;
use HighEpsilon\Platform\Support\Audit;

// Operator-authorised local development setup only. No production credentials are seeded.
require __DIR__.'/../portal/admin/vendor/autoload.php';
$app = require __DIR__.'/../portal/admin/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('local') || ! str_starts_with(config('database.connections.mysql.database'), 'om_epsilon_dev_')) {
    throw new RuntimeException('Local development database required.');
}
$email = 'admin@om-epsilon.test';
$path = __DIR__.'/../portal/storage/local-setup/LOCAL-ACCESS.txt';
if (User::where('email', $email)->exists()) {
    throw new RuntimeException('Account already exists; existing credentials were not changed.');
}
$password = 'Dev-'.bin2hex(random_bytes(12)).'-7';
DB::transaction(function () use ($email, $password) {
    $user = new User(['name' => 'Local Development Administrator', 'email' => $email, 'password' => $password]);
    $user->forceFill(['account_type' => 'admin', 'admin_role' => 'super_admin', 'account_status' => 'active', 'email_verified_at' => now()])->save();
    Audit::record($user->id, 'admin.local_operator_provisioned', 'user', $user->id);
});
file_put_contents($path, "LOCAL DEVELOPMENT ONLY — do not commit or reuse for production\nAdmin URL: http://127.0.0.1:8082/login\nEmail: $email\nPassword: $password\nMailpit: http://127.0.0.1:8025\n");
echo "Local Admin provisioned. Generated credentials saved only in the ignored private local-access file.\n";
