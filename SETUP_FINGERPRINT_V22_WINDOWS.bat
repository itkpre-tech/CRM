@echo off
setlocal EnableExtensions
cd /d "%~dp0"
title Kings Palace CRM - Fingerprint One-Time Setup
if not exist "artisan" (
 echo [ERROR] Copy this patch into your Laravel CRM folder first. artisan not found.
 exit /b 1
)
if not exist "scripts\biometric_readonly_sync.py" (
 echo [ERROR] Fingerprint connector script missing.
 exit /b 1
)
if not exist "storage\app" mkdir "storage\app"
set "VENV=storage\app\biometric-env"
set "VENV_PY=%VENV%\Scripts\python.exe"
echo.
echo === KINGS PALACE - FINGERPRINT DRIVER V22 ===
echo Device 10.0.0.8 port 4370 - read only
if not exist "%VENV_PY%" (
 echo [1/3] Preparing an isolated Python interpreter for CRM...
 where py >nul 2>nul
 if not errorlevel 1 (
    py -3 -m venv "%VENV%"
 ) else (
    python -m venv "%VENV%"
 )
 if errorlevel 1 (
    echo [ERROR] Python 3 with venv is required.
    echo [FIX] Install Python 3 from https://www.python.org/downloads/windows/
    echo [FIX] During installation enable Add Python to PATH.
    echo [FIX] Re-run this file after installing Python.
    exit /b 1
 )
)
if not exist "%VENV_PY%" (
 echo [ERROR] Python environment could not be created.
 exit /b 1
)
echo [2/3] Installing fingerprint driver in the SAME Python used by Laravel...
"%VENV_PY%" -m pip install --disable-pip-version-check "pyzk==0.9"
if errorlevel 1 (
 echo [ERROR] Driver download failed. Check internet or pip access.
 echo [FIX] Retry this setup on the computer that runs Laravel.
 exit /b 1
)
echo [3/3] Verifying the driver...
"%VENV_PY%" -c "from zk import ZK; print('OK - pyzk driver ready')"
if errorlevel 1 (
 echo [ERROR] Driver could not be loaded. Please re-run setup.
 exit /b 1
)
echo.
echo [SUCCESS] Fingerprint driver installed ONLY for this CRM.
echo [NEXT] Keep this PC on the office LAN. Disconnect the old attendance application.
echo [NEXT] In CRM open HR - Time and Attendance - Update Fingerprint.
echo [OPTIONAL] TEST_FINGERPRINT_V22_WINDOWS.bat checks the device connection.
exit /b 0
