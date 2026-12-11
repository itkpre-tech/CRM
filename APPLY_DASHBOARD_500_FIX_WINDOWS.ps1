$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$target = Join-Path $root 'app\Http\Controllers\DashboardController.php'
if (-not (Test-Path -LiteralPath $target)) {
    Write-Host '[ERROR] Laravel project not found. Extract this ZIP into the project root (where artisan is).' -ForegroundColor Red
    exit 1
}
$before = [System.IO.File]::ReadAllText($target)
$old = '$max=max(1,...array_column($chart,''value''));'
$new = '$max=max([1,...array_column($chart,''value'')]);'
if ($before.Contains($new)) {
    Write-Host '[OK] Dashboard chart fix is already present.' -ForegroundColor Green
    exit 0
}
if (-not $before.Contains($old)) {
    Write-Host '[ERROR] Could not find the expected line. No files changed. See README or edit line 20 manually.' -ForegroundColor Red
    exit 1
}
$backupDir = Join-Path $root 'storage\app\crm-fix-backups'
New-Item -ItemType Directory -Path $backupDir -Force | Out-Null
$backup = Join-Path $backupDir ('DashboardController_' + (Get-Date -Format 'yyyyMMdd_HHmmss') + '.php.bak')
Copy-Item -LiteralPath $target -Destination $backup -Force
$after = $before.Replace($old, $new)
[System.IO.File]::WriteAllText($target, $after, (New-Object System.Text.UTF8Encoding($false)))
Write-Host '[OK] Patched DashboardController.php safely.' -ForegroundColor Green
Write-Host ('[INFO] Backup: ' + $backup)
if (Get-Command php -ErrorAction SilentlyContinue) {
    & php -l $target
    if ($LASTEXITCODE -ne 0) {
        Copy-Item -LiteralPath $backup -Destination $target -Force
        Write-Host '[ERROR] PHP lint failed. Original file restored.' -ForegroundColor Red
        exit 1
    }
    Push-Location $root
    try {
        & php artisan optimize:clear
        if ($LASTEXITCODE -ne 0) {
            Write-Host '[WARN] Cache clearing failed. The PHP fix is saved; try php artisan optimize:clear manually.' -ForegroundColor Yellow
        }
    } finally {
        Pop-Location
    }
}
Write-Host '[DONE] Start CRM and open /dashboard as a restricted employee.' -ForegroundColor Green
