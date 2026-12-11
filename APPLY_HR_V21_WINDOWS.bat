@echo off
setlocal EnableExtensions
cd /d "%~dp0"
title Kings Palace CRM - HR V21 Setup
if not exist "artisan" (
 echo [ERROR] Extract this patch into the Laravel project root - artisan missing.
 exit /b 1
)
if not exist "bootstrap\cache" mkdir "bootstrap\cache"
if not exist "storage\framework\cache\data" mkdir "storage\framework\cache\data"
if not exist "storage\framework\sessions" mkdir "storage\framework\sessions"
if not exist "storage\framework\views" mkdir "storage\framework\views"
if not exist "storage\logs" mkdir "storage\logs"
if not exist "storage\app\backups" mkdir "storage\app\backups"
if exist "database\database.sqlite" (
  echo [BACKUP] Saving SQLite snapshot before shift migration...
  copy /Y "database\database.sqlite" "storage\app\backups\before_hr_v21.sqlite" >nul
  if errorlevel 1 echo [WARNING] Could not save SQLite backup. Please back up the database manually.
)
echo [1/3] Clearing Laravel caches...
php artisan optimize:clear
if errorlevel 1 exit /b 1
echo [2/3] Safely adding the employee shift field...
php artisan migrate --force
if errorlevel 1 exit /b 1
echo [3/3] Preparing fingerprint connection library, if Python exists...
set "KP_PY=python"
where py >nul 2>nul
if not errorlevel 1 set "KP_PY=py -3"
%KP_PY% -c "import sys;print(sys.version_info.major)" >nul 2>nul
if errorlevel 1 (
 echo [NOTE] Python 3 was not found; HR UI and manual CSV still work.
 echo [ACTION] Install Python 3 on the Laravel PC, rerun this batch once.
 goto done
)
%KP_PY% -c "from zk import ZK" >nul 2>nul
if not errorlevel 1 (
 echo [OK] Fingerprint pyzk library already available.
 goto done
)
echo [SETUP] Installing pyzk for the current Windows user...
%KP_PY% -m pip install --user --disable-pip-version-check pyzk
if errorlevel 1 (
 echo [NOTE] Automatic install failed, likely due to network/pip settings.
 echo [ACTION] Run: %KP_PY% -m pip install --user pyzk
) else (
 echo [OK] Fingerprint connector is installed.
)
:done
echo.
echo [READY] Start the CRM and open HR - Attendance - Fingerprint.
echo [IMPORTANT] Disconnect the old T-Supervisor PC client before pressing Update.
echo [IMPORTANT] Fingerprint device: 10.0.0.8 port 4370 (private LAN only).
exit /b 0
