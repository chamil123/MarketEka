# syntax=docker/dockerfile:1
#
# The API, the back office, the queue workers, the scheduler and Reverb: one image, several commands
# (deploy/compose.yaml). Built from the repository root, on the server itself (arm64) until a CI
# build replaces it (docs/marketplace-research/HOSTING-ORACLE-CLOUD.md §7 step 9).
#
#   docker compose -f deploy/compose.yaml build api

# 1. The back office's JavaScript and CSS (Vite) -> public/build
FROM node:22-bookworm-slim AS assets
WORKDIR /build
COPY apps/api/package.json apps/api/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY apps/api/ ./
RUN npm run build

# 2. PHP packages, without the development ones
FROM composer:2 AS vendor
WORKDIR /build
COPY apps/api/composer.json apps/api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY apps/api/ ./
RUN composer dump-autoload --no-dev --optimize --no-scripts

# 3. The running image: PHP 8.4 served by FrankenPHP
FROM dunglas/frankenphp:1-php8.4-bookworm

# Extensions the code uses (pdo_mysql, redis, gd with WebP for photos, intl for NFC and dates, zip,
# bcmath, exif, pcntl for clean worker stops). mbstring, sodium and openssl are built in.
RUN install-php-extensions pdo_mysql redis gd intl zip bcmath exif pcntl opcache \
    # mysqldump for the nightly backup (backup:run) and the restore drill; curl for health checks.
    && apt-get update \
    && apt-get install -y --no-install-recommends mariadb-client curl \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY deploy/api/php.ini "$PHP_INI_DIR/conf.d/zz-marketeka.ini"
COPY deploy/api/mysql-client.cnf /etc/mysql/mariadb.conf.d/90-marketeka.cnf
COPY deploy/api/Caddyfile /etc/frankenphp/marketeka.Caddyfile
COPY --chmod=0755 deploy/api/entrypoint.sh /usr/local/bin/marketeka-entrypoint

WORKDIR /app
COPY --from=vendor /build /app
COPY --from=assets /build/public/build /app/public/build
# The seed data packs (catalogue, places, policy) for catalogue:import and catalogue:icons.
COPY data /opt/marketeka-data
ENV CATALOGUE_SEED_PATH=/opt/marketeka-data

# Hand the writable folders to the user the server runs as. FrankenPHP keeps its own state in /data
# and /config. Laravel's package list (bootstrap/cache/packages.php) is made at the first start, from
# vendor/composer/installed.json, so it lists no development package; no artisan command runs here,
# as the settings (deploy/.env) exist only when the container starts.
RUN mkdir -p storage/app/private storage/app/media storage/framework/cache storage/framework/sessions \
       storage/framework/views storage/logs bootstrap/cache /data/caddy /config/caddy \
    && chown -R www-data:www-data storage bootstrap/cache /data /config

USER www-data
EXPOSE 8080

ENTRYPOINT ["marketeka-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/marketeka.Caddyfile"]
