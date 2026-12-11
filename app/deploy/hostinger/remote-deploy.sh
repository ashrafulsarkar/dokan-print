#!/usr/bin/env bash
# Runs on the Hostinger server over SSH after the GitHub Action has uploaded the files.
# Pure PHP steps only: no exec()/queue workers/storage:link are needed (§3.1).
set -euo pipefail

APP_DIR="$1"        # ~/domains/<domain>/dokanprint
PUBLIC_DIR="$2"     # ~/domains/<domain>/public_html
PHP="${PHP_BIN:-php}"

cd "$APP_DIR"
test -f .env || { echo "Create $APP_DIR/.env first (see README)"; exit 1; }

"$PHP" artisan down --retry=15 || true
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
"$PHP" artisan migrate --force
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

# Signal files: the only folder under public_html PHP writes to.
mkdir -p "$PUBLIC_DIR/sig"
chmod 755 "$PUBLIC_DIR/sig"

"$PHP" artisan up
"$PHP" artisan dokanprint:doctor || true
