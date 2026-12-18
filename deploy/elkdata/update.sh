#!/usr/bin/env bash
# Uue versiooni paigaldus Elkdatas pärast uuenda.bat-i (git push) sinu arvutis:
#   bash ~/printcraft/deploy/elkdata/update.sh
set -euo pipefail

APP_DIR="${APP_DIR:-$HOME/printcraft}"
PHP_BIN="${PHP_BIN:-/usr/local/php84/bin/php}"
COMPOSER_PHAR="$(command -v composer || true)"
if [ -z "$COMPOSER_PHAR" ] || ! head -c 300 "$COMPOSER_PHAR" | grep -q php; then
    COMPOSER_PHAR="$HOME/bin/composer.phar"
fi
cd "$APP_DIR"

"$PHP_BIN" artisan down --retry=15 || true
trap '"$PHP_BIN" artisan up' EXIT

git pull --ff-only
"$PHP_BIN" "$COMPOSER_PHAR" install --no-dev --optimize-autoloader --no-interaction
if command -v npm >/dev/null; then
    npm ci --no-audit --no-fund
    npm run build
    rm -rf node_modules
fi
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan optimize

echo "Uuendatud: $(git log -1 --format='%h %s')"
