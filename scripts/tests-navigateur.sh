#!/usr/bin/env bash
# Tests navigateur (Laravel Dusk) : un vrai Chrome clique dans la régie et
# l'ordre de passage. Ils tournent sur une base SQLite dédiée et un serveur
# dédié (port 8127) : la base de développement n'est jamais touchée.
set -euo pipefail
cd "$(dirname "$0")/.."

PORT=8127
DB="$PWD/database/dusk.sqlite"
: > "$DB"

# Même configuration que phpunit.dusk.xml, pour le serveur qui sert les pages.
# server.php sert le dossier courant : il doit être lancé depuis public/.
(cd public && DB_CONNECTION=sqlite DB_DATABASE="$DB" DB_URL= APP_ENV=local APP_URL="http://127.0.0.1:$PORT" \
BROADCAST_CONNECTION=null CACHE_STORE=database SESSION_DRIVER=file \
  exec php -S 127.0.0.1:$PORT ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php \
  >/dev/null 2>&1) &
SERVER=$!
trap 'kill $SERVER 2>/dev/null' EXIT
sleep 1

DB_DATABASE="$DB" vendor/bin/phpunit -c phpunit.dusk.xml "$@"
