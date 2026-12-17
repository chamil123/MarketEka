#!/usr/bin/env bash
# Once, on a new server, after server-setup.sh and init-env.sh and with deploy/.env filled in:
#
#   bash deploy/scripts/first-run.sh
#
# 1. checks deploy/.env, 2. builds the images, 3. creates the databases and their users (it asks for
# the database administrator's password once; nothing is stored), 4. creates the tables,
# 5. loads the catalogue, places and policy texts and builds the search index, 6. starts everything,
# 7. creates the first staff administrator (it asks for the name and a password).
# Safe to run again: every step checks what is already there.
set -euo pipefail
cd "$(dirname "$0")/.."

get() { grep -E "^$1=" .env | head -1 | cut -d= -f2-; }

echo "== 1/7 Settings"
if [ ! -f .env ]; then
    echo "No deploy/.env: run bash deploy/scripts/init-env.sh, then fill it in." >&2
    exit 1
fi
# The way in (EDGE): the Cloudflare tunnel, or the server's own ports before there is a domain there.
files=(-f compose.yaml)
edge_key=TUNNEL_TOKEN
if [ "$(get EDGE)" = "direct" ]; then
    files+=(-f compose.direct.yaml)
    edge_key=ACME_EMAIL
fi
for key in DOMAIN "$edge_key" DB_HOST APP_KEY DB_PASSWORD DB_AUDIT_PASSWORD; do
    if [ -z "$(get "$key")" ]; then
        echo "deploy/.env: $key is empty. Fill it (nano deploy/.env), then run this again." >&2
        exit 1
    fi
done
for key in TURNSTILE_SITE_KEY TURNSTILE_SECRET; do
    [ -n "$(get "$key")" ] || echo "  Warning: $key is empty: nobody can ask for a sign-in code until it is set (then run deploy.sh)."
done
for key in AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY AWS_ENDPOINT; do
    [ -n "$(get "$key")" ] || echo "  Warning: $key is empty: the nightly backup will fail and send an alert until the R2 backup bucket is set."
done

db_host=$(get DB_HOST)
db_name=$(get DB_DATABASE)
db_user=$(get DB_USERNAME)
db_audit_user=$(get DB_AUDIT_USERNAME)
drill_db=$(get BACKUP_DRILL_DATABASE)

profile=()
if [ "$db_host" = "mysql" ]; then
    profile=(--profile localdb)
fi
compose() { docker compose "${files[@]}" "${profile[@]}" "$@"; }

echo "== 2/7 Build (10-20 minutes the first time on a 2-core server)"
compose build

echo "== 3/7 Databases and users"
compose up -d valkey meilisearch
if [ "$db_host" = "mysql" ]; then
    compose up -d mysql
    admin_user=root
    admin_password=$(get MYSQL_ROOT_PASSWORD)
    echo "  Waiting for MySQL to start..."
    for _ in $(seq 1 60); do
        if MYSQL_PWD="$admin_password" compose exec -T -e MYSQL_PWD mysql mysqladmin ping -h 127.0.0.1 -u root --silent > /dev/null 2>&1; then break; fi
        sleep 2
    done
else
    read -r -p "  Database administrator's user name (MySQL HeatWave, usually admin): " admin_user
    read -r -s -p "  Its password (not shown, not stored): " admin_password
    echo
fi

# Runs SQL as the administrator, through the MySQL client in the API image. The password travels in
# the environment, never on a command line.
admin_sql() {
    MYSQL_PWD="$admin_password" compose run --rm --no-deps -T -e MYSQL_PWD --entrypoint mysql api \
        --ssl -h "$db_host" -u "$admin_user" --batch
}

admin_sql <<SQL
CREATE DATABASE IF NOT EXISTS \`$db_name\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS \`$drill_db\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$db_user'@'%' IDENTIFIED BY '$(get DB_PASSWORD)';
ALTER USER '$db_user'@'%' IDENTIFIED BY '$(get DB_PASSWORD)';
GRANT ALL PRIVILEGES ON \`$db_name\`.* TO '$db_user'@'%';
GRANT ALL PRIVILEGES ON \`$drill_db\`.* TO '$db_user'@'%';
SQL
echo "  The databases \"$db_name\" and \"$drill_db\" and the user \"$db_user\" are ready."

echo "== 4/7 Tables"
compose run --rm api php artisan migrate --force

# The audit log's own user may only add and read entries, so the application cannot change or
# delete them (11 §13). Its table exists only after the migrations.
admin_sql <<SQL
CREATE USER IF NOT EXISTS '$db_audit_user'@'%' IDENTIFIED BY '$(get DB_AUDIT_PASSWORD)';
ALTER USER '$db_audit_user'@'%' IDENTIFIED BY '$(get DB_AUDIT_PASSWORD)';
GRANT INSERT, SELECT ON \`$db_name\`.\`audit_logs\` TO '$db_audit_user'@'%';
SQL
echo "  The audit log's user \"$db_audit_user\" is ready."
unset admin_password

echo "== 5/7 Catalogue, places, policy texts and the search index"
compose run --rm api php artisan catalogue:import
compose run --rm api php artisan catalogue:icons
compose run --rm api php artisan search:rebuild

echo "== 6/7 Start"
compose up -d --remove-orphans
for _ in $(seq 1 30); do
    if compose exec -T api curl -fsS http://127.0.0.1:8080/up > /dev/null 2>&1; then break; fi
    sleep 5
done

echo "== 7/7 The first staff administrator"
read -r -p "  Their work email (the back office sign-in name): " staff_email
compose exec api php artisan staff:create "$staff_email" --role=super_administrator

domain=$(get DOMAIN)
echo
echo "Done."
echo "  Website:      https://www.$domain"
echo "  Back office:  https://api.$domain/$(get STAFF_PATH)  (set up the authenticator app at the first sign-in)"
echo "  Next checks:  deploy/README.md, \"After the first run\"."
