#Requires -RunAsAdministrator
<#
  Point IIS /car_booking at public\ and let the AppPool write storage\.
  Run on the web server itself (not over the Z: share):
    powershell -ExecutionPolicy Bypass -File <local path>\car_booking\setup-iis.ps1          # preview only
    powershell -ExecutionPolicy Bypass -File <local path>\car_booking\setup-iis.ps1 -Apply   # make the changes
  -Apply first backs up IIS configuration (Restore-WebConfiguration -Name <backup> to undo).
#>
param([switch]$Apply)
$ErrorActionPreference = 'Stop'
Import-Module WebAdministration

$projectRoot = $PSScriptRoot
$publicPath  = Join-Path $projectRoot 'public'
$storagePath = Join-Path $projectRoot 'storage'
if (-not (Test-Path (Join-Path $publicPath 'index.php'))) { throw "public\index.php not found under $projectRoot" }

# Find the site whose physical root contains this project as \car_booking
$site = Get-Website | Where-Object {
    $sitePath = [Environment]::ExpandEnvironmentVariables($_.PhysicalPath).TrimEnd('\')
    (Join-Path $sitePath 'car_booking') -ieq $projectRoot.TrimEnd('\')
} | Select-Object -First 1
if ($null -eq $site) {
    Get-Website | Select-Object Name, PhysicalPath | Format-Table -AutoSize | Out-String | Write-Host
    throw "No IIS site has '$projectRoot' as its \car_booking folder. Pick the site manually."
}

$existingApp = Get-WebApplication -Site $site.Name -Name 'car_booking' -ErrorAction SilentlyContinue
$existingVdir = Get-WebVirtualDirectory -Site $site.Name -Name 'car_booking' -ErrorAction SilentlyContinue
$appPool = if ($existingApp) { $existingApp.ApplicationPool } else { $site.ApplicationPool }

Write-Host "Site          : $($site.Name)"
Write-Host "Project root  : $projectRoot"
Write-Host "Current /car_booking : $(if ($existingApp) { 'Application -> ' + $existingApp.PhysicalPath } elseif ($existingVdir) { 'Virtual directory -> ' + $existingVdir.PhysicalPath } else { 'plain folder under site root' })"
Write-Host "Target        : Application /car_booking -> $publicPath (pool: $appPool)"
Write-Host "Storage grant : IIS AppPool\$appPool  Modify  on $storagePath"

if (-not $Apply) { Write-Host "`nPreview only. Re-run with -Apply to make these changes." -ForegroundColor Yellow; return }

$backup = 'car_booking-' + (Get-Date -Format 'yyyyMMdd-HHmmss')
Backup-WebConfiguration -Name $backup | Out-Null
Write-Host "IIS config backed up as '$backup'"

if ($existingVdir -and -not $existingApp) { Remove-WebVirtualDirectory -Site $site.Name -Name 'car_booking' }
if ($existingApp) {
    Set-ItemProperty "IIS:\Sites\$($site.Name)\car_booking" -Name physicalPath -Value $publicPath
} else {
    New-WebApplication -Site $site.Name -Name 'car_booking' -PhysicalPath $publicPath -ApplicationPool $appPool | Out-Null
}

& icacls $storagePath /grant "IIS AppPool\${appPool}:(OI)(CI)M" | Out-Host
if ($LASTEXITCODE -ne 0) { throw "icacls failed ($LASTEXITCODE)" }

$app = Get-WebApplication -Site $site.Name -Name 'car_booking'
Write-Host "`nDone: /car_booking -> $($app.PhysicalPath) (pool: $($app.ApplicationPool))" -ForegroundColor Green
Write-Host "Undo IIS change: Restore-WebConfiguration -Name '$backup'"
