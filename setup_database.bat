@echo off
cd /d "%~dp0"
echo.
echo === Create / reset database: databasesystemsfinal ===
echo (old data will be removed and demo data loaded)
echo.

rem ---- find mysql.exe (PATH first, then any version under Program Files) ----
set "MYSQL="
where mysql >nul 2>nul && set "MYSQL=mysql"
if not defined MYSQL for /d %%d in ("C:\Program Files\MySQL\MySQL Server *") do if exist "%%d\bin\mysql.exe" set "MYSQL=%%d\bin\mysql.exe"
if not defined MYSQL (
  echo Cannot find mysql.exe. Is MySQL installed?
  goto end
)

rem ---- php is needed to create the app account ----
where php >nul 2>nul || (
  echo Cannot run "php". Please add C:\PHP to the PATH environment variable.
  goto end
)

echo Type YOUR OWN MySQL root password, then press Enter:
(type sql\schema.sql & php sql\app_user.php & type sql\seed.sql) 2>nul | "%MYSQL%" -u root -p --default-character-set=utf8mb4
if errorlevel 1 (
  echo.
  echo FAILED. Usually a wrong password, or MySQL is not running. Just run it again.
) else (
  echo.
  echo DONE! Open http://localhost/databasesystemsfinal/
)

:end
echo.
pause
