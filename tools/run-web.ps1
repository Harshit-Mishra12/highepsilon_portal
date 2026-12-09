<#
 User panel (Lawyer / Client / Law firm website). Thin client: no database, talks to the backend API.
 Start tools/run-admin.ps1 first (same -ApiPort).
 Usage: powershell -File tools/run-web.ps1 [-Port 8000] [-ApiPort 8002]
#>
param([int]$Port = 8000, [int]$ApiPort = 8002, [string]$Bind = '127.0.0.1')
$root = Split-Path -Parent $PSScriptRoot
Set-Location (Join-Path $root 'portal/website')
$env:APP_URL = "http://127.0.0.1:$Port"
$env:BACKEND_API_URL = "http://127.0.0.1:$ApiPort/api/v1"
Write-Host "Website      -> http://127.0.0.1:$Port/   (backend $env:BACKEND_API_URL)" -ForegroundColor Green
php artisan serve --host=$Bind --port=$Port --no-reload
