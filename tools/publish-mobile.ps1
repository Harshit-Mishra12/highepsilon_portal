<#
 Publishes the mobile app to Expo (EAS Update, branch "preview") so Expo Go on a phone can open it
 with this PC off. The app uses the live API from mobile/app.json. Needs `eas login` once.
 Usage: powershell -File tools/publish-mobile.ps1 -Message "what changed"
#>
param([string]$Message = 'Preview update')
$root = Split-Path -Parent $PSScriptRoot
Set-Location (Join-Path $root 'mobile')
$node22 = Get-ChildItem "$env:APPDATA\nvm" -Directory -Filter 'v22.*' -ErrorAction SilentlyContinue | Sort-Object { [version]$_.Name.Substring(1) } | Select-Object -Last 1
if ($node22) { $env:PATH = "$($node22.FullName);$env:PATH" }
Remove-Item Env:EXPO_PUBLIC_API_URL -ErrorAction SilentlyContinue  # a leftover local URL would be baked into the bundle
npx --yes eas-cli@latest update --branch preview --environment preview --message $Message
