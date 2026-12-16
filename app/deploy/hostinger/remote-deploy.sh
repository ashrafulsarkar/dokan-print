#!/usr/bin/env bash
# Runs on the Hostinger server over SSH after the GitHub Action has uploaded the files.
# Pure PHP steps only: no exec()/queue workers/storage:link are needed (§3.1).
set -euo pipefail

APP_DIR="$1"        # ~/domains/<domain>/public_html

# Use PHP 8.3 for this run only; the account's default PHP serves the other sites.
if [ -x /opt/alt/php83/usr/bin/php ]; then
    export PATH="/opt/alt/php83/usr/bin:$PATH"
fi
PHP="${PHP_BIN:-php}"

cd "$APP_DIR"
test -f .env || { echo "Create $APP_DIR/.env first (see docs/deploy-hostinger.md)"; exit 1; }
chmod 600 .env   # passwords and keys: only this account may read it

"$PHP" artisan down --retry=15 || true
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
"$PHP" artisan migrate --force
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

# Signal files: the only folder under public/ PHP writes to.
mkdir -p public/sig
chmod 755 public/sig

"$PHP" artisan up
"$PHP" artisan dokanprint:doctor || true
