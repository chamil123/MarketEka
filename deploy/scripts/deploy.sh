#!/usr/bin/env bash
# Every update after the first: get the newest code, build the images, update the database, restart.
#
#   bash deploy/scripts/deploy.sh             (pulls from GitHub first)
#   bash deploy/scripts/deploy.sh --no-pull   (builds what is on the server)
#
# Before launch this restarts the containers, so the site is away for a few seconds. Zero-downtime
# deploys come with the CI build (HOSTING-ORACLE-CLOUD.md §7 step 9, K-1-04).
set -euo pipefail
cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
    echo "No deploy/.env yet: run bash deploy/scripts/init-env.sh, then fill it in." >&2
    exit 1
fi

profile=()
if grep -q '^DB_HOST=mysql$' .env; then
    profile=(--profile localdb)
fi
# The way in (EDGE in deploy/.env): the Cloudflare tunnel, or the server's own ports 80 and 443.
files=(-f compose.yaml)
if grep -q '^EDGE=direct$' .env; then
    files+=(-f compose.direct.yaml)
elif grep -q '^TUNNEL_TOKEN=$' .env; then
    echo "deploy/.env: TUNNEL_TOKEN is empty. Fill it, or set EDGE=direct (deploy/STEP-BY-STEP.md)." >&2
    exit 1
fi
compose() { docker compose "${files[@]}" "${profile[@]}" "$@"; }

if [ "${1:-}" != "--no-pull" ]; then
    echo "== Newest code"
    git -C .. pull --ff-only
fi

echo "== Build (several minutes on a 2-core server)"
compose build

echo "== Database changes"
compose up -d valkey meilisearch
if [ ${#profile[@]} -gt 0 ]; then compose up -d mysql; fi
compose run --rm api php artisan migrate --force
# The catalogue's photo hints (D29: sentences and what follows from a model): only these two
# columns, safe after staff edits (unlike catalogue:import), so every deploy brings the pack's.
compose run --rm api php artisan catalogue:vision

echo "== Start"
compose up -d --remove-orphans

echo "== Check"
for _ in $(seq 1 30); do
    if compose exec -T api curl -fsS http://127.0.0.1:8080/up > /dev/null 2>&1; then
        echo "The API answers. Site: https://www.$(grep '^DOMAIN=' .env | cut -d= -f2-)"
        docker image prune -f > /dev/null
        exit 0
    fi
    sleep 5
done
echo "The API did not answer within 2.5 minutes. See: docker compose logs --tail=100 api" >&2
exit 1
