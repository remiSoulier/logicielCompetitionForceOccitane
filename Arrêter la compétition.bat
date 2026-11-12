@echo off
rem Double-clic : arrête la compétition (Docker). Les données sont conservées.
chcp 65001 >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\arreter-competition.ps1"
pause
