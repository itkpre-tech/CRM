@echo off
setlocal
cd /d "%~dp0"
echo =========================================
echo  KINGS PALACE CRM - HR V17
 echo =========================================
if not exist artisan (
 echo [ERROR] Run this file from the CRM project root beside artisan.
 pause
 exit /b 1
)
php -l app\Http\Controllers\ResourceController.php
if errorlevel 1 (
 echo [ERROR] PHP syntax check failed. No changes were made to the database.
 pause
 exit /b 1
)
php artisan view:clear
if errorlevel 1 (
 echo [ERROR] Could not clear Blade cache. Check PHP and bootstrap/cache permissions.
 pause
 exit /b 1
)
php artisan optimize:clear
if errorlevel 1 (
 echo [ERROR] Could not clear Laravel cache.
 pause
 exit /b 1
)
echo [OK] HR V17 installed. No migrations or database resets were run.
echo Run: .\START_CRM_WINDOWS.bat
pause
