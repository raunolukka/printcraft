#!/usr/bin/env bash
# Printcrafti esmane paigaldus Zone.ee virtuaalserverisse.
# Käivita serveris SSH kaudu:  bash install.sh
# Muutujad saab ette anda: APP_DIR, REPO, DOCROOT, PHP_BIN
set -euo pipefail

APP_DIR="${APP_DIR:-$HOME/printcraft}"
REPO="${REPO:-git@github.com:raunolukka/printcraft.git}"
PHP_BIN="${PHP_BIN:-php}"

say() { printf '\n\033[1m%s\033[0m\n' "$*"; }
ask() { local prompt="$1" default="${2:-}" answer; read -r -p "$prompt${default:+ [$default]}: " answer; echo "${answer:-$default}"; }
set_env() { # võti väärtus [quote] — PHP-ga, et erimärgid (& | \ $) ei läheks katki
    "$PHP_BIN" -r '
        [$_, $file, $key, $value, $quote] = $argv + [4 => ""];
        if ($quote === "quote") { $value = "\"".addcslashes($value, "\"\\")."\""; }
        $content = file_exists($file) ? file_get_contents($file) : "";
        $pattern = "/^#?\s*".preg_quote($key, "/")."=.*$/m";
        $line = $key."=".$value;
        $content = preg_match($pattern, $content)
            ? preg_replace_callback($pattern, fn () => $line, $content, 1)
            : rtrim($content)."\n".$line."\n";
        file_put_contents($file, $content);
    ' "$ENV_FILE" "$@"
}

say "1/7 Kontrollin PHP versiooni"
"$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' \
    || { echo "Vaja on PHP 8.3 või uuemat, praegu $("$PHP_BIN" -r 'echo PHP_VERSION;'). Vali Zone halduspaneelis domeenile ja SSH-le uuem PHP."; exit 1; }
"$PHP_BIN" -v | head -1
command -v composer >/dev/null || { echo "composer puudub"; exit 1; }

say "2/7 Laen koodi GitHubist"
if [ ! -d "$APP_DIR/.git" ]; then
    git clone "$REPO" "$APP_DIR"
fi
cd "$APP_DIR"
git pull --ff-only
ENV_FILE="$APP_DIR/.env"

say "3/7 Seadistan .env faili"
if [ ! -f .env ]; then
    cp .env.example .env
    set_env APP_NAME Printcraft
    set_env APP_ENV production
    set_env APP_DEBUG false
    set_env APP_URL "$(ask 'Rakenduse aadress' 'https://app.printcraft.ee')"
    set_env APP_LOCALE et
    set_env APP_FALLBACK_LOCALE et
    set_env APP_FAKER_LOCALE et_EE
    set_env LOG_LEVEL warning
    set_env DB_CONNECTION mariadb
    set_env DB_HOST "$(ask 'Andmebaasi server' 'd113226.mysql.zonevs.eu')"
    set_env DB_PORT 3306
    set_env DB_DATABASE "$(ask 'Andmebaasi nimi')"
    set_env DB_USERNAME "$(ask 'Andmebaasi kasutaja')"
    read -r -s -p "Andmebaasi parool: " DBPASS; echo
    set_env DB_PASSWORD "$DBPASS" quote
    set_env QUEUE_CONNECTION sync
    echo ".env loodud. Slice'imise programmide teed lisab slicers.sh."
else
    echo ".env on juba olemas, jätan alles."
fi

say "4/7 Paigaldan PHP paketid"
composer install --no-dev --optimize-autoloader --no-interaction
grep -q '^APP_KEY=base64' .env || "$PHP_BIN" artisan key:generate --force

say "5/7 Ehitan kujunduse (CSS ja JavaScript)"
if command -v npm >/dev/null; then
    npm ci --no-audit --no-fund
    npm run build
else
    echo "npm puudub serveris. Ehita oma arvutis (npm run build) ja kopeeri kaust public/build serverisse:"
    echo "  scp -r public/build <kasutaja>@<server>:$APP_DIR/public/"
fi

say "6/7 Andmebaas"
"$PHP_BIN" artisan migrate --force
if [ "$(ask 'Kas lisada algandmed (printerid, materjalid)? Vasta ei, kui impordid andmed oma arvutist' 'jah')" = "jah" ]; then
    "$PHP_BIN" artisan db:seed --class=PrintcraftSeeder --force
fi
mkdir -p storage/fonts storage/app/private/models storage/app/private/quotes
"$PHP_BIN" artisan optimize

say "7/7 Suunan veebikausta rakendusele"
DOCROOT="${DOCROOT:-$(ask 'Domeeni veebikaust (HTTPS kataloog Zone paneelis)')}"
if [ -e "$DOCROOT" ] && [ ! -L "$DOCROOT" ]; then
    mv "$DOCROOT" "$DOCROOT.vana-$(date +%Y%m%d%H%M%S)"
fi
ln -sfn "$APP_DIR/public" "$DOCROOT"
echo "Veebikaust $DOCROOT -> $APP_DIR/public"

say "Valmis. Loo kasutajad käsuga:  cd $APP_DIR && $PHP_BIN artisan printcraft:kasutaja"
