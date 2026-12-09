<#
 Admin panel + the single shared backend (REST API at /api/v1). Run in its own terminal.
 Usage: powershell -File tools/run-admin.ps1 [-Port 8002] [-Bind 127.0.0.1]
 Use -Bind 0.0.0.0 so a phone/emulator on the network can reach the API.
#>
param([int]$Port = 8002, [string]$Bind = '127.0.0.1')
$root = Split-Path -Parent $PSScriptRoot
Set-Location (Join-Path $root 'portal/admin')
$env:APP_URL = "http://127.0.0.1:$Port"
Write-Host "Admin + API  -> http://127.0.0.1:$Port/login   API: http://127.0.0.1:$Port/api/v1" -ForegroundColor Green
php artisan serve --host=$Bind --port=$Port --no-reload
