#!/usr/bin/env bash
# Démarre la compétition sous Docker (Mac) : base, site, temps réel,
# sauvegardes automatiques, et classement en ligne s'il est configuré.
# Le site continue de tourner si on ferme la fenêtre ; pour l'arrêter :
# « Arrêter la compétition.command » (ou ./scripts/arreter-competition.sh).
#
# Usage : double-clic sur « Lancer la compétition.command »,
#         ou ./scripts/demarrer-competition.sh
#         --sans-navigateur : ne pas ouvrir l'administration dans le navigateur
set -euo pipefail
cd "$(dirname "$0")/.."

OPEN_BROWSER=1
[ "${1:-}" = "--sans-navigateur" ] && OPEN_BROWSER=0

ok()   { printf '  \033[32m✓\033[0m %s\n' "$1"; }
info() { printf '  … %s\n' "$1"; }
fail() { printf '  \033[31m✗\033[0m %s\n' "$1"; exit 1; }
env_value() { grep -E "^$1=" .env 2>/dev/null | tail -1 | cut -d= -f2- | tr -d '"' || true; }

# Variables d'environnement d'abord (comme docker compose), puis .env.
WEB_PORT="${WEB_PORT:-$(env_value WEB_PORT)}"; WEB_PORT="${WEB_PORT:-8000}"
REVERB_PORT="${REVERB_PORT:-$(env_value REVERB_PORT)}"; REVERB_PORT="${REVERB_PORT:-8080}"

echo "Vérifications avant démarrage"

[ -f .env ] || fail "Fichier .env absent : copie .env.example vers .env (voir docs/docker.md)."
[ -n "$(env_value REVERB_APP_KEY)" ] || fail "REVERB_APP_KEY est vide dans .env (voir docs/docker.md)."

# Mots de passe de la base Docker : créés une seule fois, dans .env (jamais
# commité). Ne jamais les changer ensuite : la base ne s'ouvrirait plus.
for key in DOCKER_DB_PASSWORD DOCKER_DB_ROOT_PASSWORD; do
  if [ -z "$(env_value "$key")" ]; then
    secret="$(openssl rand -hex 24)"
    if grep -qE "^$key=" .env; then
      sed -i '' "s/^$key=.*/$key=$secret/" .env
    else
      printf '\n%s=%s\n' "$key" "$secret" >> .env
    fi
    ok "$key créé dans .env"
  fi
done
command -v docker >/dev/null || fail "Docker introuvable : installe Docker Desktop (voir docs/docker.md)."

if ! docker info >/dev/null 2>&1; then
  info "Docker est arrêté : démarrage de Docker Desktop…"
  open -a Docker
  for _ in $(seq 1 90); do docker info >/dev/null 2>&1 && break; sleep 2; done
  docker info >/dev/null 2>&1 || fail "Docker ne démarre pas : ouvre Docker Desktop, attends qu'il soit prêt, puis relance."
fi
ok "Docker prêt"

# Un ancien lancement sans Docker (php artisan serve) occupe les ports ?
BUSY_PIDS="$(lsof -tiTCP:"$WEB_PORT" -sTCP:LISTEN 2>/dev/null; lsof -tiTCP:"$REVERB_PORT" -sTCP:LISTEN 2>/dev/null || true)"
NATIVE_PIDS=""
for pid in $BUSY_PIDS; do
  case "$(basename "$(ps -o comm= -p "$pid")")" in php*) NATIVE_PIDS="$NATIVE_PIDS $pid" ;; esac
done
if [ -n "${NATIVE_PIDS// /}" ]; then
  ANSWER="o"
  [ -t 0 ] && read -r -p "  ? Un ancien site (hors Docker) tourne sur ces ports. L'arrêter ? [O/n] " ANSWER
  [[ "${ANSWER:-o}" =~ ^[OoYy]?$ ]] || fail "Ports $WEB_PORT / $REVERB_PORT occupés : rien n'a été lancé."
  kill $NATIVE_PIDS 2>/dev/null || true
  sleep 2
  ok "Ancien site arrêté"
fi

# Adresse du poste sur le réseau : transmise au site pour les QR codes de la
# page « Connecter un appareil » (sauf adresse fixe dans .env).
IP="$(ipconfig getifaddr en0 2>/dev/null || ipconfig getifaddr en1 2>/dev/null || true)"
IP="${IP:-localhost}"
[ -z "$(env_value ADRESSE_RESEAU)" ] && [ "$IP" != localhost ] && export ADRESSE_RESEAU="$IP:$WEB_PORT"

PROFILES=()
[ -n "$(env_value CLASSEMENT_EN_LIGNE_URL)" ] && PROFILES=(--profile en-ligne)

# Reconstruit l'image si le code a changé (rapide sinon). Sans internet,
# on garde l'image déjà construite.
info "Préparation de l'application…"
if ! docker compose ${PROFILES[@]+"${PROFILES[@]}"} build --quiet >/dev/null 2>&1; then
  docker image inspect force-occitane:latest >/dev/null 2>&1 || fail "Construction impossible (internet nécessaire la première fois) : relance avec une connexion."
  info "Construction impossible (pas d'internet ?) : la version déjà installée est utilisée."
fi
docker compose ${PROFILES[@]+"${PROFILES[@]}"} up -d --remove-orphans >/dev/null 2>&1 || fail "Démarrage impossible : lance « docker compose up » pour voir l'erreur."

for _ in $(seq 1 60); do
  [ "$(docker compose ps app --format '{{.Health}}' 2>/dev/null)" = "healthy" ] && break
  sleep 2
done
[ "$(docker compose ps app --format '{{.Health}}' 2>/dev/null)" = "healthy" ] || fail "Le site ne répond pas : « docker compose logs app » pour voir l'erreur."
ok "Base, site, temps réel et sauvegardes démarrés"
[ -n "$(env_value CLASSEMENT_EN_LIGNE_URL)" ] && ok "Classement en ligne : $(env_value CLASSEMENT_EN_LIGNE_URL)"

BASE="http://$IP:$WEB_PORT"

# Écrans : les adresses propres à la compétition en cours (/c/{code}/…).
SCREEN_ALL="$(docker compose exec -T app php artisan fo:code-ecrans 2>/dev/null | tr -d '\r')"
SCREEN_INFO="$(printf '%s\n' "$SCREEN_ALL" | head -1)"
SCREEN_CODE="${SCREEN_INFO%%$'\t'*}"
SCREENS="$BASE"
SCREEN_TITLE="(aucune compétition : créer la compétition dans l'administration)"
if [ -n "$SCREEN_CODE" ]; then
  SCREENS="$BASE/c/$SCREEN_CODE"
  SCREEN_TITLE="de « ${SCREEN_INFO#*$'\t'} »"
fi
# Autres plateaux : leurs écrans sont à /c/{code}/p/{n}/…
PLATFORM_TEXT=""
while IFS=$'\t' read -r kind number name; do
  [ "$kind" = "plateau" ] || continue
  PLATFORM_TEXT="$PLATFORM_TEXT
  $name : $SCREENS/p/$number/live · /chargeurs · /chauffe · /ecran/passage"
done <<< "$SCREEN_ALL"

cat <<INFO

Adresses à ouvrir (tablettes, écrans et OBS sur le même réseau que ce poste)
  Régie          $BASE/acces   (code d'accès : page Accès de la compétition)
  Administration $BASE/admin   (pesée : $BASE/admin/pesee)
  QR codes       $BASE/appareils   (à scanner depuis les tablettes, à imprimer)

Écrans $SCREEN_TITLE
  Écran salle    $SCREENS/live
  Chargeurs      $SCREENS/chargeurs
  Salle chauffe  $SCREENS/chauffe
  Classement     $SCREENS/classement
  Scènes OBS     $SCREENS/ecran/preparation · /ecran/passage · /ecran/pause${PLATFORM_TEXT:+
Autres plateaux (écrans salle, chargeurs, chauffe, OBS)$PLATFORM_TEXT}

Le site tourne en arrière-plan : fermer cette fenêtre ne l'arrête pas.
Pour l'arrêter : « Arrêter la compétition.command ».

INFO

[ "$OPEN_BROWSER" = 1 ] && open "http://localhost:$WEB_PORT/admin"

# Journal en direct (Ctrl+C le ferme, le site continue).
echo "Journal du site (Ctrl+C pour fermer, le site continue) :"
docker compose logs -f --tail=0 --no-log-prefix app reverb | grep --line-buffered -v ' /up ' || true
