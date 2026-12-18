#!/usr/bin/env bash
# Printcrafti igapäevane varukoopia: andmebaas ja failid (pakkumiste PDF-id, mudelid).
# Elkdata Crontab: „Vali skripti käivitamise programm“ → bash shell, skript
#   /www/apache/domains/www.printcraft.ee/printcraft/deploy/elkdata/backup.sh, iga päev kell 3.15
# Käsitsi:  bash ~/printcraft/deploy/elkdata/backup.sh
#
# Koopiad jäävad rakenduse kõrvale kausta varukoopiad (väljaspool veebikausta) 30 päevaks.
# Elkdata enda varukoopiad hõlmavad ka seda kausta.
set -euo pipefail

# Teed skripti asukoha järgi: ajastatud töö kodukaust võib olla teine kui SSH-s
APP_DIR="${APP_DIR:-$(cd "$(dirname "$0")/../.." && pwd -P)}"
PHP_BIN="${PHP_BIN:-/usr/local/php84/bin/php}"
DEST="${DEST:-$(dirname "$APP_DIR")/varukoopiad}"
KEEP_DAYS="${KEEP_DAYS:-30}"
STAMP="$(date +%Y-%m-%d_%H%M)"
export PATH="/usr/local/bin:/usr/bin:/bin:$PATH"

mkdir -p "$DEST"
chmod 700 "$DEST"
umask 077

# Ajastatud töös (ilma terminalita) läheb väljund logifaili
if [ ! -t 1 ]; then
    exec >> "$DEST/varukoopia.log" 2>&1
fi
trap 'echo "$(date "+%Y-%m-%d %H:%M") VIGA: varukoopia ebaõnnestus (rida $LINENO)"' ERR

# Andmebaasi andmed .env failist (Laraveli enda lugemisega, et jutumärgid ja erimärgid oleksid õiged)
DB_VARS="$(cd "$APP_DIR" && "$PHP_BIN" -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $c = config("database.connections.".config("database.default"));
    echo json_encode(["host" => $c["host"], "port" => (string) $c["port"], "database" => $c["database"], "username" => $c["username"], "password" => $c["password"]]);
')"

# Parool ainult ajutisse faili (mitte käsureale, kus teised protsessid seda näeksid)
CNF="$(mktemp "$DEST/.my.XXXXXX")"
trap 'rm -f "$CNF"' EXIT
"$PHP_BIN" -r '
    $c = json_decode($argv[1], true);
    $q = fn ($v) => "\"".addcslashes((string) $v, "\"\\")."\"";
    file_put_contents($argv[2], "[client]\nhost=".$q($c["host"])."\nport=".$q($c["port"])."\nuser=".$q($c["username"])."\npassword=".$q($c["password"])."\n");
' "$DB_VARS" "$CNF"
DB_NAME="$("$PHP_BIN" -r 'echo json_decode($argv[1], true)["database"];' "$DB_VARS")"

DUMP=mysqldump
command -v mysqldump >/dev/null || DUMP=mariadb-dump

"$DUMP" --defaults-extra-file="$CNF" --single-transaction --quick --routines --no-tablespaces "$DB_NAME" \
    | gzip -9 > "$DEST/printcraft-db-$STAMP.sql.gz"

# Failid: pakkumiste PDF-id ja kliendi mudelid (ajutised slice'imise failid jäävad välja)
tar -czf "$DEST/printcraft-failid-$STAMP.tar.gz" -C "$APP_DIR/storage/app" \
    --exclude='private/_claude' --exclude='private/slice-test' --exclude='private/siire.json' private

# Kontroll: tühi või katkine koopia annab vea
gzip -t "$DEST/printcraft-db-$STAMP.sql.gz"
[ "$(gzip -dc "$DEST/printcraft-db-$STAMP.sql.gz" | head -c 2000 | grep -c 'MySQL dump\|MariaDB dump')" -ge 1 ]

find "$DEST" -name 'printcraft-*' -type f -mtime +"$KEEP_DAYS" -delete

# Tegelik suurus (du näitab ZFS-il värske faili puhul ainult ühte plokki)
kb() { echo "$(( ($(wc -c < "$1") + 1023) / 1024 )) kB"; }
echo "$(date '+%Y-%m-%d %H:%M') varukoopia valmis: andmebaas $(kb "$DEST/printcraft-db-$STAMP.sql.gz"), failid $(kb "$DEST/printcraft-failid-$STAMP.tar.gz")"
