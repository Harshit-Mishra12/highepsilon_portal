<#
 Optional background services for the backend (own terminal): queue worker, scheduler.
 Realtime chat: set BROADCAST_CONNECTION=reverb in admin/.env and run `php artisan reverb:start` in admin/.
 Usage: powershell -File tools/run-worker.ps1 [-Mode queue|schedule]
#>
param([ValidateSet('queue','schedule')][string]$Mode = 'queue')
$root = Split-Path -Parent $PSScriptRoot
Set-Location (Join-Path $root 'portal/admin')
if ($Mode -eq 'queue') { php artisan queue:work --tries=3 --timeout=90 } else { php artisan schedule:work }
