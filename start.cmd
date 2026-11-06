@echo off
setlocal

set "CELMS_STARTER=%~dp0..\celms-prod-private\scripts\celms-start.cmd"
if not exist "%CELMS_STARTER%" (
    echo ERROR: CELMS local database launcher was not found:
    echo %CELMS_STARTER%
    pause
    exit /b 1
)

call "%CELMS_STARTER%" %*
set "CELMS_EXIT_CODE=%ERRORLEVEL%"
endlocal & exit /b %CELMS_EXIT_CODE%
