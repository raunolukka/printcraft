#!/usr/bin/env bash
# Uue versiooni paigaldus: bash ~/printcraft/deploy/zone/update.sh
set -euo pipefail

APP_DIR="${APP_DIR:-$HOME/printcraft}"
PHP_BIN="${PHP_BIN:-php}"
cd "$APP_DIR"

"$PHP_BIN" artisan down --retry=15 || true
trap '"$PHP_BIN" artisan up' EXIT

git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
if command -v npm >/dev/null; then
    npm ci --no-audit --no-fund
    npm run build
fi
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan optimize

echo "Uuendatud: $(git log -1 --format='%h %s')"
