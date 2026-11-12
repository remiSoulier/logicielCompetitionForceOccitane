# Couverture de code

```bash
./scripts/couverture.sh                                # rapport détaillé par classe
./scripts/couverture.sh --only-summary-for-coverage-text   # résumé seul
```

## Pourquoi un autre PHP

Le PHP de Laravel Herd (celui qui fait tourner le site) est compilé de façon
statique : il ne peut pas charger d'extension externe comme PCOV. La mesure
utilise donc le PHP de Homebrew (`/opt/homebrew/bin/php`), avec un module PCOV
compilé dans `~/.php-ext/` — rien n'est installé dans le système.

## Recompiler PCOV (après une mise à jour de PHP par Homebrew)

```bash
cd /tmp && pecl download pcov && tar xzf pcov-*.tgz && cd pcov-*/
phpize && ./configure --with-php-config=/opt/homebrew/bin/php-config CPPFLAGS="-I$(brew --prefix pcre2)/include"
make && mkdir -p ~/.php-ext && cp modules/pcov.so ~/.php-ext/pcov-php85.so
```

Si la version de PHP change de version mineure (8.5 → 8.6), adapter le nom du
fichier ou passer `PCOV=~/.php-ext/mon-module.so ./scripts/couverture.sh`.
