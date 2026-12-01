# Image de la compétition : la même sur le Mac et sur le PC Windows (Docker
# Desktop). Construite par docker-compose.yml, voir docs/docker.md.

# 1. Styles et scripts (Vite). Les valeurs Reverb sont intégrées au JS.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
COPY app/Models ./app/Models
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST=localhost
ARG VITE_REVERB_PORT=8080
ARG VITE_REVERB_SCHEME=http
RUN npm run build

# 2. Dépendances PHP (sans les outils de développement).
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# 3. L'application.
FROM php:8.4-cli-bookworm
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql pcntl bcmath intl zip opcache gd \
    && apt-get update && apt-get install -y --no-install-recommends default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www
COPY --from=vendor /app /var/www
COPY --from=assets /app/public/build /var/www/public/build
COPY docker/php.ini /usr/local/etc/php/conf.d/competition.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint

RUN chmod +x /usr/local/bin/entrypoint \
    && rm -f .env bootstrap/cache/*.php \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

# Le serveur web de PHP, avec plusieurs processus (tablettes, écrans et OBS
# interrogent le site en même temps).
ENV PHP_CLI_SERVER_WORKERS=8
# Outils interactifs (tinker…) : leur config dans un dossier inscriptible.
ENV XDG_CONFIG_HOME=/tmp
USER www-data
EXPOSE 8000 8080
ENTRYPOINT ["entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]
