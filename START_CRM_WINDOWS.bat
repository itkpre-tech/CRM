@echo off
setlocal
cd /d "%~dp0"
where php >nul 2>nul || (echo PHP 8.2+ with pdo_mysql is required. & exit /b 1)
if not exist vendor\autoload.php (echo Run composer install first. & exit /b 1)
if not exist .env (echo Configure .env using docs\MYSQL_SETUP.md first. & exit /b 1)
php artisan crm:db-check || exit /b 1
php artisan migrate:status || exit /b 1
php artisan serve --host=127.0.0.1 --port=8000
