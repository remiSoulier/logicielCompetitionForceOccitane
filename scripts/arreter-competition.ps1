# Arrête la compétition (Docker). Les données restent dans la base.
Set-Location (Split-Path -Parent $PSScriptRoot)
docker compose --profile en-ligne stop
Write-Host 'Compétition arrêtée. Les données sont conservées ; relancer avec « Lancer la compétition.bat ».'
