#!/bin/bash
# Double-clic dans le Finder : lance le site de compétition (site, temps réel,
# classement en ligne s'il est configuré) et ouvre l'administration.
# Fermer la fenêtre ou Ctrl+C arrête tout.
HERE="$(cd "$(dirname "$(readlink -f "$0" 2>/dev/null || echo "$0")")" && pwd)"
cd "$HERE" || exit 1

./scripts/demarrer-competition.sh "$@"
STATUS=$?

# En cas d'échec, la fenêtre reste ouverte pour lire le message.
if [ "$STATUS" -ne 0 ] && [ "$STATUS" -ne 130 ]; then
  echo
  read -r -n 1 -p "Appuie sur une touche pour fermer cette fenêtre."
fi
