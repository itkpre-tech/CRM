@echo off
setlocal
cd /d "%~dp0"
echo =============================================
echo   KINGS PALACE CRM - HR V20 PATCH VERIFIER
 echo =============================================
if not exist artisan (
  echo [ERROR] Place patch contents inside the Laravel project root (artisan file).
  exit /b 1
)
if not exist bootstrap\cache mkdir bootstrap\cache
if not exist storage\framework\views mkdir storage\framework\views
if not exist storage\framework\cache\data mkdir storage\framework\cache\data
if not exist storage\framework\sessions mkdir storage\framework\sessions
if not exist storage\logs mkdir storage\logs
php -l app\Http\Controllers\BiometricSyncController.php || exit /b 1
php -l app\Http\Controllers\AttendanceBulkController.php || exit /b 1
php -l app\Http\Controllers\AttendanceMonthlyController.php || exit /b 1
php artisan optimize:clear
if errorlevel 1 exit /b 1
echo.
echo [OK] HR V20 patch files verified.
echo [NOTE] No database migrations or destructive actions were executed.
echo [NEXT] Run INSTALL_BIOMETRIC_CONNECTOR_WINDOWS.bat once if using device sync.
endlocal
