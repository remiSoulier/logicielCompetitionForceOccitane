#!/bin/sh
# Au démarrage du conteneur « app » (RUN_MIGRATIONS=1) : attendre la base,
# appliquer les migrations, préparer les caches. Puis lancer la commande.
set -e

if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then
  i=0
  until php -r 'new PDO("mysql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"));' 2>/dev/null; do
    i=$((i + 1))
    [ "$i" -ge 60 ] && { echo "Base de données injoignable." >&2; exit 1; }
    sleep 1
  done
  php artisan migrate --force
fi

php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan view:cache >/dev/null

exec "$@"
