<#
 Mobile app (Expo). Separate from the web apps. Start tools/run-admin.ps1 first.
 Usage: powershell -File tools/run-mobile.ps1 [-ApiPort 8002] [-ExpoPort 8091] [-Android]
 Android emulator: -Android runs `adb reverse` so 127.0.0.1 in the app reaches this PC's backend.
#>
param([int]$ApiPort = 8002, [int]$ExpoPort = 8091, [switch]$Android, [string]$ApiUrl = '')
$root = Split-Path -Parent $PSScriptRoot
Set-Location (Join-Path $root 'mobile')
# Expo SDK 58 needs Node 22.13+; use the nvm-installed Node 22 for this window only.
$node22 = Get-ChildItem "$env:APPDATA\nvm" -Directory -Filter 'v22.*' -ErrorAction SilentlyContinue | Sort-Object { [version]$_.Name.Substring(1) } | Select-Object -Last 1
if ($node22) { $env:PATH = "$($node22.FullName);$env:PATH" }
if ($Android) { adb reverse tcp:$ApiPort tcp:$ApiPort; adb reverse tcp:$ExpoPort tcp:$ExpoPort }
$env:EXPO_PUBLIC_API_URL = if ($ApiUrl) { $ApiUrl } else { "http://127.0.0.1:$ApiPort/api/v1" }
Write-Host "Mobile (Expo) -> port $ExpoPort   API $env:EXPO_PUBLIC_API_URL" -ForegroundColor Green
$args2 = @('expo','start','--port',"$ExpoPort"); if ($Android) { $args2 += '--android' }
npx @args2
