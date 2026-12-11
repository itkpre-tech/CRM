@echo off
setlocal EnableExtensions
cd /d "%~dp0"
title Kings Palace CRM - Fingerprint Connection Test
set "VENV_PY=storage\app\biometric-env\Scripts\python.exe"
if not exist "%VENV_PY%" (
 echo [ERROR] Driver not prepared. Run SETUP_FINGERPRINT_V22_WINDOWS.bat first.
 exit /b 1
)
set "KP_DEVICE_IP=10.0.0.8"
set "KP_DEVICE_PORT=4370"
set "KP_DEVICE_PASSWORD=0"
set "KP_SYNC_DAYS=1"
echo Checking fingerprint device at %KP_DEVICE_IP%:%KP_DEVICE_PORT%...
echo Disconnect the old attendance program before this test.
"%VENV_PY%" "scripts\biometric_readonly_sync.py" --probe
echo.
echo OK true = device connected. DEVICE_UNREACHABLE = IP/port/Comm Key/protocol.
echo Probe never downloads or deletes attendance records.
