#!/bin/bash
# Double-clic : arrête la compétition (Docker). Les données sont conservées.
HERE="$(cd "$(dirname "$(readlink -f "$0" 2>/dev/null || echo "$0")")" && pwd)"
"$HERE/scripts/arreter-competition.sh"
read -r -n 1 -p "Appuie sur une touche pour fermer cette fenêtre."
