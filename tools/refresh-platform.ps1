# Fast refresh of the mirrored shared package in both Laravel apps (copy, no network). Use tools/refresh-platform.sh (composer) before a release.
$root = Join-Path $PSScriptRoot '..\portal'
foreach ($app in 'admin', 'website') {
    robocopy (Join-Path $root 'packages\platform') (Join-Path $root "$app\vendor\highepsilon\platform") /MIR /XD vendor node_modules .git /NFL /NDL /NJH /NJS | Out-Null
}
Write-Host 'platform package copied into admin and website vendor'
