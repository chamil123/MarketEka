#!/usr/bin/env bash
# Makes deploy/.env from deploy/.env.example (once) and fills every empty secret marked (auto) with a
# new random value. It never replaces a value that is already there, so it is safe to run again.
#
#   bash deploy/scripts/init-env.sh
set -euo pipefail
cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
    cp .env.example .env
    echo "Made deploy/.env"
fi
chmod 600 .env

hex() { openssl rand -hex "$1"; }

# fill KEY VALUE: only when the line is exactly "KEY=" (empty).
fill() {
    if grep -q "^$1=$" .env; then
        sed -i "s|^$1=$|$1=$2|" .env
        echo "  $1: made"
    fi
}

fill APP_KEY "base64:$(openssl rand -base64 32)"
fill DB_PASSWORD "$(hex 24)"
fill DB_AUDIT_PASSWORD "$(hex 24)"
fill MYSQL_ROOT_PASSWORD "$(hex 24)"
fill MEILISEARCH_KEY "$(hex 32)"
fill REVERB_APP_ID "$(shuf -i 100000-999999 -n 1)"
fill REVERB_APP_KEY "$(hex 16)"
fill REVERB_APP_SECRET "$(hex 32)"
fill WEBSITE_HOOK_SECRET "$(hex 32)"
fill LIMITS_WEBSITE_KEY "$(hex 32)"
fill VISION_TOKEN "$(hex 32)"
fill BACKUP_KEY "$(openssl rand -base64 32)"

echo
echo "Still to fill by hand (nano deploy/.env):"
missing=0
# The way in decides which of the two is needed: the tunnel's token, or an email for certificates.
edge_key=TUNNEL_TOKEN
if grep -q '^EDGE=direct$' .env; then
    edge_key=ACME_EMAIL
fi
for key in DOMAIN "$edge_key" DB_HOST TURNSTILE_SITE_KEY TURNSTILE_SECRET AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY AWS_ENDPOINT ALERT_EMAILS; do
    if grep -q "^$key=$" .env; then
        echo "  - $key"
        missing=1
    fi
done
[ "$missing" -eq 0 ] && echo "  nothing: deploy/.env is complete."
echo
echo "Copy BACKUP_KEY somewhere safe outside this server (a password manager): without it no backup can be opened."
