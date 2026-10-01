#!/usr/bin/env bash
# Démarre tout ce qu'il faut le jour J, en une commande :
#   - le site (admin, régie, écran TV, classement) ;
#   - le serveur temps réel (Reverb) ;
# accessibles depuis les tablettes et la TV sur le réseau local.
# Arrêt : Ctrl+C (arrête les deux).
#
# Usage : ./scripts/demarrer-competition.sh      (ou : composer competition)
set -euo pipefail
cd "$(dirname "$0")/.."

WEB_PORT="${WEB_PORT:-8000}"
REVERB_PORT="$(grep -E '^REVERB_PORT=' .env 2>/dev/null | cut -d= -f2 | tr -d '"' || true)"
REVERB_PORT="${REVERB_PORT:-8080}"
IP="$(ipconfig getifaddr en0 2>/dev/null || ipconfig getifaddr en1 2>/dev/null || hostname -I 2>/dev/null | awk '{print $1}' || true)"
IP="${IP:-localhost}"

ok()   { printf '  \033[32m✓\033[0m %s\n' "$1"; }
fail() { printf '  \033[31m✗\033[0m %s\n' "$1"; exit 1; }

echo "Vérifications avant démarrage"

[ -f .env ] || fail "Fichier .env absent : copie .env.example vers .env et configure la base."

STATUS="$(php artisan migrate:status 2>&1)" || fail "Base de données injoignable : démarre MAMP (MySQL), puis relance ce script."
ok "Base de données joignable"
if grep -q "Pending" <<<"$STATUS"; then
  fail "Des migrations sont en attente : lance « php artisan migrate » puis relance ce script."
fi
ok "Structure de la base à jour"

if [ ! -f public/build/manifest.json ]; then
  echo "  … compilation des styles et scripts (première fois)"
  npm run build >/dev/null
fi
ok "Styles et scripts compilés"

for port in "$WEB_PORT" "$REVERB_PORT"; do
  if lsof -iTCP:"$port" -sTCP:LISTEN >/dev/null 2>&1; then
    fail "Le port $port est déjà utilisé : un serveur tourne déjà ? Ferme-le puis relance."
  fi
done
ok "Ports $WEB_PORT (site) et $REVERB_PORT (temps réel) libres"

cat <<INFO

Adresses à ouvrir (réseau local, tablettes et TV sur le même Wi-Fi que ce Mac)
  Écran TV       http://$IP:$WEB_PORT/live
  Classement     http://$IP:$WEB_PORT/classement
  Régie          http://$IP:$WEB_PORT/regie
  Administration http://$IP:$WEB_PORT/admin

Si macOS demande d'autoriser les connexions entrantes pour « php », accepte.
Ctrl+C arrête le site et le temps réel.

INFO

exec npx --no-install concurrently --kill-others --names "site,temps-réel" --prefix-colors "red,gray" \
  "php artisan serve --host=0.0.0.0 --port=$WEB_PORT" \
  "php artisan reverb:start --host=0.0.0.0 --port=$REVERB_PORT"
