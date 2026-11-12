@echo off
rem Double-clic sur le PC serveur (Windows) : lance la compétition sous Docker,
rem les écrans salle et chargeurs, puis ouvre l'administration.
rem Fermer la fenêtre n'arrête pas le site : « Arrêter la compétition.bat ».
chcp 65001 >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\demarrer-competition.ps1" %*
if errorlevel 1 pause
