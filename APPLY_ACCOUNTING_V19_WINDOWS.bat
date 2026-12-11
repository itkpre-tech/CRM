@echo off
setlocal EnableExtensions
cd /d "%~dp0"
echo ===========================================================
echo   KINGS PALACE CRM - ACCOUNTING V19 PATCH INSTALLER
echo ===========================================================
if not exist "artisan" (
 echo [ERROR] Run from the CRM Laravel project root (artisan missing).
 exit /b 1
)
if not exist "vendor\autoload.php" (
 echo [ERROR] Composer dependencies missing. Run: composer install
 exit /b 1
)
if not exist "bootstrap\cache" mkdir "bootstrap\cache"
if not exist "storage\framework\views" mkdir "storage\framework\views"
if not exist "storage\framework\cache\data" mkdir "storage\framework\cache\data"
if not exist "storage\framework\sessions" mkdir "storage\framework\sessions"
if not exist "storage\logs" mkdir "storage\logs"
if exist "database\database.sqlite" (
 for /f %%i in ('powershell -NoProfile -Command "Get-Date -Format yyyyMMdd_HHmmss"') do set "stamp=%%i"
 if not defined stamp set "stamp=before_V19"
 echo [BACKUP] Saving SQLite database snapshot...
 copy /Y "database\database.sqlite" "database\database_V19_%stamp%.sqlite.bak" >nul
 if errorlevel 1 (
   echo [ERROR] Backup failed. Installation stopped.
   exit /b 1
 )
)
echo [INFO] MySQL deployments: make a database backup separately before running this script.
echo [SETUP] Installing additive database tables (no migrate:fresh)...
php artisan migrate --force --no-interaction
if errorlevel 1 (
 echo [ERROR] Migration failed. Database unchanged or partially migrated - inspect error before retrying.
 exit /b 1
)
echo [SETUP] Clearing Laravel caches...
php artisan optimize:clear
if errorlevel 1 exit /b 1
echo [OK] Accounting V19 patch applied. Start the CRM normally.
exit /b 0
