#!/bin/sh
# Runs before every command of the API image (the web server, the queue, the scheduler, Reverb,
# artisan). The settings come from the environment (deploy/.env), so Laravel's caches are made here,
# at start, not when the image is built.
set -e

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is empty: run deploy/scripts/init-env.sh first (see deploy/README.md)." >&2
    exit 1
fi

# Config, routes, events and views in one go. A failure here must not stop the site: Laravel still
# works without its caches, only a little slower.
php artisan optimize --quiet || echo "marketeka: php artisan optimize failed; running without caches" >&2

exec "$@"
