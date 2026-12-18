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
# Kujundus (public/build) tuleb GitHubist, ehitatud sinu arvutis uuenda.bat-iga
"$PHP_BIN" artisan migrate --force
# artisan optimize jätab Elkdatas lehe tühjaks (viga 500), seepärast vahemälu ei tehta
"$PHP_BIN" artisan optimize:clear

echo "Uuendatud: $(git log -1 --format='%h %s')"
