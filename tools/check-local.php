<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

require __DIR__.'/../portal/website/vendor/autoload.php';
$app = require __DIR__.'/../portal/website/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('local')) {
    throw new RuntimeException('This diagnostic is for the local development profile only.');
}
$failures = 0;
$report = function (bool $passed, string $label) use (&$failures): void {
    echo ($passed ? '[OK] ' : '[FAIL] ').$label.PHP_EOL;
    if (! $passed) {
        $failures++;
    }
};
try {
    DB::select('SELECT 1');
    $report(Schema::hasTable('users') && Schema::hasTable('sessions'), 'Project MySQL connection and account/session tables');
} catch (Throwable $exception) {
    $report(false, 'Project MySQL connection — check Laragon MySQL is running (credentials omitted)');
}
foreach (['Website' => 'http://127.0.0.1:8080/', 'Admin login' => 'http://127.0.0.1:8082/login', 'Mailpit' => 'http://127.0.0.1:8025/api/v1/info'] as $label => $url) {
    try {
        $response = Http::connectTimeout(3)->timeout(8)->get($url);
        $report($response->successful(), $label.' HTTP '.$response->status());
    } catch (Throwable $exception) {
        $report(false, $label.' is unreachable');
    }
}
$socket = @fsockopen('127.0.0.1', 1025, $errorCode, $errorMessage, 3);
$report(is_resource($socket), 'Local Mailpit SMTP listener');
if (is_resource($socket)) {
    fclose($socket);
}
$scanner = config('credentials.scanner_binary');
$report(is_string($scanner) && is_file($scanner), 'Credential scanner executable configured');
if (is_string($scanner) && is_file($scanner) && config('credentials.scanner_database')) {
    $probe = __DIR__.'/../portal/storage/local-setup/diagnostic-clean.txt';
    file_put_contents($probe, 'Benign local scanner health-check fixture.');
    try {
        $process = new Process([$scanner, '--no-summary', '--database='.config('credentials.scanner_database'), '--', realpath($probe)]);
        $process->setTimeout(60);
        $process->run();
        $report($process->getExitCode() === 0, 'Credential scanner and definitions: benign fixture scan');
    } catch (Throwable $exception) {
        $report(false, 'Credential scanner health check failed');
    }
}
echo 'Local diagnostics finished. Secrets and message contents were not printed.'.PHP_EOL;
exit($failures === 0 ? 0 : 1);
