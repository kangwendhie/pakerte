@echo off
REM Menjalankan PakRT di komputer Windows. Butuh PHP 8.1+ (mis. dari XAMPP) di PATH.
cd /d "%~dp0"
set PHP=php
if exist "C:\xampp\php\php.exe" set PHP=C:\xampp\php\php.exe
echo PakRT berjalan di http://localhost:8000  (tutup jendela ini untuk berhenti)
start "" http://localhost:8000
%PHP% -S localhost:8000 -t public
pause
