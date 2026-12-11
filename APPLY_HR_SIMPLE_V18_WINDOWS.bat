@echo off
setlocal
cd /d "%~dp0"
echo ==========================================================
echo   KINGS PALACE CRM - HR V18 UI PATCH
 echo ==========================================================
if not exist "artisan" (
 echo [ERROR] Put this batch file in your Kings Palace CRM project root.
 pause
 exit /b 1
)
if not exist "resources\views\crm\hr\employees\index.blade.php" (
 echo [ERROR] The HR employee directory is missing. Verify where you extracted the patch.
 pause
 exit /b 1
)
if not exist "public\assets\css\hr-simple-v18.css" (
 echo [ERROR] V18 styles are missing. Copy the ZIP folders to the project root first.
 pause
 exit /b 1
)
if not exist "bootstrap\cache" mkdir "bootstrap\cache"
if not exist "storage\framework\views" mkdir "storage\framework\views"
if not exist "storage\framework\cache\data" mkdir "storage\framework\cache\data"
if not exist "storage\framework\sessions" mkdir "storage\framework\sessions"
echo [INFO] Clearing cached views and configuration...
php artisan view:clear
if errorlevel 1 (
 echo [WARNING] Could not clear views. Check the PHP error output above.
 pause
 exit /b 1
)
php artisan optimize:clear
if errorlevel 1 (
 echo [WARNING] Cache clearing failed. Check the PHP error output above.
 pause
 exit /b 1
)
echo [OK] HR V18 UI installed. Start your app using START_CRM_WINDOWS.bat.
endlocal
