#!/usr/bin/env bash
# Arrête la compétition (Docker). Les données restent dans la base.
cd "$(dirname "$0")/.." || exit 1
docker compose --profile en-ligne stop
echo "Compétition arrêtée. Les données sont conservées ; relancer avec « Lancer la compétition »."
