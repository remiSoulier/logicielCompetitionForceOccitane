#!/usr/bin/env bash
# Mesure la couverture de code des tests.
# Le PHP de Herd (celui du projet) est compilé sans extensions externes : la
# mesure passe par le PHP de Homebrew avec le module PCOV compilé dans
# ~/.php-ext (voir docs/couverture.md pour le recompiler si besoin).
set -euo pipefail
cd "$(dirname "$0")/.."

PHP_BIN="${PHP_BIN:-/opt/homebrew/bin/php}"
PCOV="${PCOV:-$HOME/.php-ext/pcov-php85.so}"

[ -x "$PHP_BIN" ] || { echo "PHP de Homebrew introuvable ($PHP_BIN)."; exit 1; }
[ -f "$PCOV" ] || { echo "Module PCOV introuvable ($PCOV) : voir docs/couverture.md."; exit 1; }

exec "$PHP_BIN" -d extension="$PCOV" -d pcov.enabled=1 -d pcov.directory="$PWD/app" -d memory_limit=1G \
  vendor/bin/phpunit --coverage-text "$@"
