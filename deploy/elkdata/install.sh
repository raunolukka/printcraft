#!/usr/bin/env bash
# Printcrafti esmane paigaldus Elkdata veebimajutusse (printcraft.ee, aadress app.printcraft.ee).
#
# Esimesel korral kopeeri fail oma arvutist serverisse ja käivita seal (vt README.md):
#   scp -P 1022 deploy\elkdata\install.sh storage\app\private\siire.json vhost140541ssh@printcraft.ee:
#   ssh -p 1022 vhost140541ssh@printcraft.ee
#   bash install.sh
#
# Muutujad saab ette anda: APP_DIR, REPO, DOCROOT, PHP_BIN
set -euo pipefail

APP_DIR="${APP_DIR:-$HOME/printcraft}"
REPO="${REPO:-git@github.com:raunolukka/printcraft.git}"
PHP_BIN="${PHP_BIN:-/usr/local/php84/bin/php}"
DOCROOT="${DOCROOT:-/www/apache/domains/www.printcraft.ee/htdocs/printcraft-app}"
KEY="$HOME/.ssh/printcraft_github"

say() { printf '\n\033[1m%s\033[0m\n' "$*"; }
ask() { local prompt="$1" default="${2:-}" answer; read -r -p "$prompt${default:+ [$default]}: " answer; echo "${answer:-$default}"; }
set_env() { # võti väärtus [quote], PHP-ga, et erimärgid (& | \ $) ei läheks katki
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
    ' "$APP_DIR/.env" "$@"
}

say "1/8 Kontrollin PHP-d ja tööriistu"
[ -x "$PHP_BIN" ] || { echo "PHP-d ei leitud: $PHP_BIN"; exit 1; }
"$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.4.1", ">=") ? 0 : 1);' \
    || { echo "Vaja on PHP 8.4.1 või uuemat, $PHP_BIN on $("$PHP_BIN" -r 'echo PHP_VERSION;')."; exit 1; }
"$PHP_BIN" -v | head -1
command -v git >/dev/null || { echo "git puudub"; exit 1; }
case "$APP_DIR/" in
    */htdocs/*) echo "Rakenduse kaust $APP_DIR on veebikausta sees. Vali kaust väljaspool htdocs-i."; exit 1 ;;
esac

# Composer peab käima PHP 8.4-ga (vaikimisi PHP on serveris 8.3)
COMPOSER_PHAR="$(command -v composer || true)"
if [ -z "$COMPOSER_PHAR" ] || ! head -c 300 "$COMPOSER_PHAR" | grep -q php; then
    mkdir -p "$HOME/bin"
    COMPOSER_PHAR="$HOME/bin/composer.phar"
    [ -f "$COMPOSER_PHAR" ] || "$PHP_BIN" -r "copy('https://getcomposer.org/download/latest-stable/composer.phar', '$COMPOSER_PHAR');"
fi
composer() { "$PHP_BIN" "$COMPOSER_PHAR" "$@"; }
composer --version

say "2/8 GitHubi ligipääs (ainult lugemiseks)"
mkdir -p "$HOME/.ssh" && chmod 700 "$HOME/.ssh"
if [ ! -f "$KEY" ]; then
    ssh-keygen -q -t ed25519 -C "printcraft-elkdata" -f "$KEY" -N ""
fi
export GIT_SSH_COMMAND="ssh -i $KEY -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new"
if ! git ls-remote "$REPO" HEAD >/dev/null 2>&1; then
    echo "Lisa see võti GitHubis: raunolukka/printcraft -> Settings -> Deploy keys -> Add deploy key"
    echo "(pealkiri Elkdata, \"Allow write access\" jäta tühjaks):"
    echo
    cat "$KEY.pub"
    echo
    read -r -p "Vajuta Enter, kui võti on lisatud. " _
    if ! git ls-remote "$REPO" HEAD >/dev/null 2>&1; then
        # Mõnes serveris on väljaminev port 22 kinni, GitHub vastab ka pordil 443
        REPO="ssh://git@ssh.github.com:443/raunolukka/printcraft.git"
        git ls-remote "$REPO" HEAD >/dev/null || { echo "GitHubiga ei saa ühendust. Saada see väljund Claude'ile."; exit 1; }
    fi
fi

say "3/8 Laen koodi"
if [ ! -d "$APP_DIR/.git" ]; then
    git clone "$REPO" "$APP_DIR"
fi
cd "$APP_DIR"
git config core.sshCommand "$GIT_SSH_COMMAND"
git pull --ff-only

say "4/8 Seadistan .env faili"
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
    set_env DB_HOST 127.0.0.1
    set_env DB_PORT 3306
    DBNAME="$(ask 'Andmebaasi nimi (Elkdata paneelis sama mis kasutaja)' 'vhost140541s1')"
    set_env DB_DATABASE "$DBNAME"
    set_env DB_USERNAME "$(ask 'Andmebaasi kasutaja' "$DBNAME")"
    read -r -s -p "Andmebaasi parool (ei paista ekraanil): " DBPASS; echo
    set_env DB_PASSWORD "$DBPASS" quote
    unset DBPASS
    set_env QUEUE_CONNECTION sync
    set_env MAIL_MAILER log
    # Elkdatas ei tohi slicer'eid käivitada: hind arvutatakse arvutis viilutatud 3MF-failist
    set_env SLICER_ENABLED false
    chmod 600 .env
else
    echo ".env on juba olemas, jätan alles."
fi

say "5/8 PHP paketid"
composer install --no-dev --optimize-autoloader --no-interaction
grep -q '^APP_KEY=base64' .env || "$PHP_BIN" artisan key:generate --force

say "6/8 Kujundus (CSS ja JavaScript)"
# Server on FreeBSD, kus ehitustööriist (vite-plus) ei tööta. Kujunduse ehitab uuenda.bat sinu arvutis
# ja kaust public/build tuleb GitHubist koos koodiga.
rm -rf node_modules
[ -f public/build/manifest.json ] || { echo "public/build puudub. Käivita oma arvutis uuenda.bat ja proovi uuesti."; exit 1; }
echo "Kujundus on olemas (public/build)."


say "7/8 Andmebaas"
"$PHP_BIN" artisan migrate --force
if [ -f "$HOME/siire.json" ]; then
    # Printerid ja hinnaparameetrid sinu arvutist (filamendid lisatakse serveris skaneerides)
    "$PHP_BIN" artisan printcraft:siire import "$HOME/siire.json"
elif [ "$(ask 'Siirdefaili ~/siire.json pole. Kas lisada algandmed (printerid, materjalid)?' 'ei')" = "jah" ]; then
    "$PHP_BIN" artisan db:seed --class=PrintcraftSeeder --force
fi
mkdir -p storage/fonts storage/app/private/models storage/app/private/quotes
# artisan optimize jätab Elkdatas lehe tühjaks (viga 500), seepärast vahemälu ei tehta
"$PHP_BIN" artisan optimize:clear

say "8/8 Suunan app.printcraft.ee rakendusele"
if [ -L "$DOCROOT" ]; then
    :
elif [ -d "$DOCROOT" ]; then
    # Paneel lõi tühja kausta; tõstan selle välja veebikaustast
    mv "$DOCROOT" "$HOME/printcraft-app.vana-$(date +%Y%m%d%H%M%S)"
fi
ln -sfn "$APP_DIR/public" "$DOCROOT"
echo "$DOCROOT -> $APP_DIR/public"

say "Valmis."
echo "Kasutajad:   cd $APP_DIR && $PHP_BIN artisan printcraft:kasutaja"
echo "Kontroll:    curl -sI https://app.printcraft.ee/up | head -1"
