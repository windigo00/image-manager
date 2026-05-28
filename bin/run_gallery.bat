@echo off
REM AI Image Gallery - PHP Built-in Server Launcher
REM Set PORT environment variable or pass as argument to change port

set PORT=%~1
if "%PORT%"=="" set PORT=8080

echo ========================================
echo  AI Image Gallery Server
echo ========================================
echo  Port: %PORT%
echo  URL:  http://localhost:%PORT%
echo ========================================
echo  Press Ctrl+C to stop the server
echo ========================================
echo.

cd /d "%~dp0..\web"
php -S localhost:%PORT%
