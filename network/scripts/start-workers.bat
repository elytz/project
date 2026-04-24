@echo off
setlocal EnableDelayedExpansion
title Aana Network - Workers Launcher

REM ---------------------------------------------------------------------------
REM Aana Network - local workers launcher.
REM
REM Starts (in order):
REM   1. Ollama  - if it isn't already serving on localhost:11434
REM   2. moderate-worker.php  - long-running. Polls Mongo, runs LLM moderation,
REM                             auto-tags approved posts, populates user_matches.
REM
REM Each long-running process gets its own console window so you can watch the
REM logs and Ctrl+C any one of them independently. Closing this launcher window
REM does NOT stop the workers.
REM
REM Run by double-clicking, or:   scripts\start-workers.bat
REM ---------------------------------------------------------------------------

REM ---- Locate php.exe --------------------------------------------------------
REM Prefer whatever's on PATH (XAMPP usually adds it). Fall back to a known
REM XAMPP install path. Edit this if your PHP lives elsewhere.
set "PHP_EXE=php"
where %PHP_EXE% >nul 2>&1
if errorlevel 1 (
    set "PHP_EXE=D:\xampp\php\php.exe"
    if not exist "!PHP_EXE!" (
        echo [ERROR] php.exe not found in PATH or D:\xampp\php\
        echo Edit start-workers.bat and set PHP_EXE to your php.exe path.
        pause
        exit /b 1
    )
)

REM ---- Project root (two levels up from this script's folder is wrong;
REM      this script lives in scripts\, so root is one level up).
set "PROJECT_DIR=%~dp0.."
pushd "%PROJECT_DIR%" >nul
set "PROJECT_DIR=%CD%"
popd >nul

echo ============================================
echo   Aana Network - local workers launcher
echo ============================================
echo PHP        : %PHP_EXE%
echo Project    : %PROJECT_DIR%
echo.

REM ---- 1. Ollama -------------------------------------------------------------
echo [1/2] Checking Ollama at http://localhost:11434 ...
curl -s -o nul -w "%%{http_code}" http://localhost:11434/api/tags > "%TEMP%\an_ollama_chk.txt" 2>nul
set /p OLLAMA_STATUS=<"%TEMP%\an_ollama_chk.txt"
del "%TEMP%\an_ollama_chk.txt" >nul 2>&1

if "!OLLAMA_STATUS!"=="200" (
    echo       Ollama is already serving. OK.
) else (
    echo       Ollama not responding. Starting in a new window...
    start "Ollama" ollama serve
    echo       Waiting 4s for Ollama to come up...
    timeout /t 4 /nobreak >nul
)
echo.

REM ---- 2. Moderation + tagging + matching worker -----------------------------
echo [2/2] Starting moderation worker (also tags + matches new posts) ...
start "Aana Moderation Worker" /D "%PROJECT_DIR%" "%PHP_EXE%" workers\moderate-worker.php

echo.
echo --------------------------------------------
echo Done. Each worker is in its own console window.
echo - To stop a worker, focus its window and press Ctrl+C
echo - Closing THIS window will NOT stop the workers.
echo.
echo Reminder: archive-messages.php is a daily cron, not a long-running worker.
echo Schedule it via Windows Task Scheduler if you want old posts moved to
echo `messages_archive` automatically. Example command:
echo    "%PHP_EXE%" "%PROJECT_DIR%\workers\archive-messages.php"
echo --------------------------------------------
echo.
pause
endlocal
