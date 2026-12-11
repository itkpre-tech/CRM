@echo off
setlocal
cd /d "%~dp0"
title KINGS PALACE CRM - REMS ACCOUNTS DATABASE UPDATE
color 0F

echo ==========================================================
echo       KINGS PALACE CRM - REMS ACCOUNTS REPAIR
echo ==========================================================
where php >nul 2>nul
if errorlevel 1 (
  echo [ERROR] PHP CLI was not found in PATH.
  echo Add your PHP 8.2+ folder to PATH, then run this file again.
  pause
  exit /b 1
)
if not exist ".env" (
  echo [ERROR] .env was not found. Run START_CRM_WINDOWS.bat once to create it.
  pause
  exit /b 1
)
if not exist "vendor\autoload.php" (
  echo [ERROR] Laravel vendor files are missing. Run composer install first.
  pause
  exit /b 1
)

echo.
echo IMPORTANT: This applies pending migrations to the database configured in .env.
echo It does not delete or recreate your database. Back up the project and database first.
echo NEVER use migrate:fresh on an existing CRM database.
echo.
pause

echo [1/3] Clearing stale Laravel caches...
php artisan optimize:clear
if errorlevel 1 goto fail

echo [2/3] Applying pending database migrations...
php artisan migrate --force
if errorlevel 1 goto fail

echo [3/3] Checking REMS deal routes...
php artisan route:list --path=accounting/rems-deals
if errorlevel 1 goto fail

echo.
echo [SUCCESS] Pending migrations have been applied.
echo Restart the CRM and open Accounting - Accounts Department.
pause
exit /b 0

:fail
echo.
echo [ERROR] The update did not complete. Read the error above.
echo Check .env database settings and required PHP extensions, especially pdo_sqlite for SQLite.
pause
exit /b 1
