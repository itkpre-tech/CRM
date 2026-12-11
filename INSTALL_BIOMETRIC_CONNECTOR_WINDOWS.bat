@echo off
setlocal
cd /d "%~dp0"
echo KINGS PALACE HR - Install optional ZKTeco protocol connector
where python >nul 2>nul
if not errorlevel 1 (
   python -m pip install pyzk
   if errorlevel 1 exit /b 1
   echo [OK] pyzk installed for Python on PATH.
   exit /b 0
)
where py >nul 2>nul
if not errorlevel 1 (
   py -m pip install pyzk
   if errorlevel 1 exit /b 1
   echo [OK] pyzk installed. If necessary set BIOMETRIC_PYTHON to the python.exe path in .env
   exit /b 0
)
echo [ERROR] Install Python 3 first, then run this script again.
exit /b 1
