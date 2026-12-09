<#
 Convenience: opens admin, website and (optionally) mobile each in its own window. Each can still be run alone.
#>
param([switch]$Mobile, [int]$ApiPort = 8002, [int]$WebPort = 8000)
$d = $PSScriptRoot
Start-Process powershell -ArgumentList '-NoExit','-File',"$d\run-admin.ps1",'-Port',$ApiPort
Start-Sleep 3
Start-Process powershell -ArgumentList '-NoExit','-File',"$d\run-web.ps1",'-Port',$WebPort,'-ApiPort',$ApiPort
if ($Mobile) { Start-Process powershell -ArgumentList '-NoExit','-File',"$d\run-mobile.ps1",'-ApiPort',$ApiPort,'-Android' }
