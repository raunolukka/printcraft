#!/usr/bin/env bash
# Paigaldab serverisse Bambu Studio ja OrcaSlicer'i (Linuxi AppImage, lahti pakitud, root-õigusi pole vaja)
# ja kontrollib, kas slice'imine töötab.  bash ~/printcraft/deploy/zone/slicers.sh
set -euo pipefail

APP_DIR="${APP_DIR:-$HOME/printcraft}"
PHP_BIN="${PHP_BIN:-php}"
DEST="${DEST:-$HOME/slicers}"
mkdir -p "$DEST"
ENV_FILE="$APP_DIR/.env"

say() { printf '\n\033[1m%s\033[0m\n' "$*"; }

say "Server"
uname -a
ldd --version 2>&1 | head -1
cat /etc/os-release 2>/dev/null | grep -E '^(PRETTY_NAME)=' || true

# Leiab GitHubi viimasest väljalaskest sobiva AppImage faili
asset_url() { # repo eelistatud-mustrid...
    local repo="$1"; shift
    local json
    json="$(curl -fsSL "https://api.github.com/repos/$repo/releases/latest")"
    for pattern in "$@"; do
        local url
        url="$(printf '%s' "$json" | grep -o '"browser_download_url": *"[^"]*"' | sed 's/.*"\(https[^"]*\)"/\1/' | grep -iE "$pattern" | head -1 || true)"
        if [ -n "$url" ]; then echo "$url"; return 0; fi
    done
    return 1
}

install_appimage() { # nimi url
    local name="$1" url="$2"
    say "Laen alla $name: $(basename "$url")"
    rm -rf "$DEST/$name" && mkdir -p "$DEST/$name"
    curl -fL --progress-bar -o "$DEST/$name/app.AppImage" "$url"
    chmod +x "$DEST/$name/app.AppImage"
    (cd "$DEST/$name" && ./app.AppImage --appimage-extract >/dev/null)
    rm -f "$DEST/$name/app.AppImage"
    echo "Lahti pakitud: $DEST/$name/squashfs-root"
}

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

BAMBU_URL="$(asset_url bambulab/BambuStudio 'ubuntu.*24\.04.*\.AppImage$' 'ubuntu.*\.AppImage$' 'linux.*\.AppImage$' '\.AppImage$')"
ORCA_URL="$(asset_url SoftFever/OrcaSlicer 'Ubuntu2404.*\.AppImage$' 'Linux.*\.AppImage$' '\.AppImage$')"

install_appimage bambu "$BAMBU_URL"
install_appimage orca "$ORCA_URL"

set_env BAMBU_STUDIO_PATH "$DEST/bambu/squashfs-root/AppRun"
set_env ORCA_SLICER_PATH "$DEST/orca/squashfs-root/AppRun"

cd "$APP_DIR"
"$PHP_BIN" artisan config:clear >/dev/null

say "OrcaSlicer'i profiilid (JSON)"
"$PHP_BIN" artisan printcraft:orca-profiles

say "Kontroll"
"$PHP_BIN" artisan printcraft:slicer || true

say "Proovi-slice: Bambu P2S, 20 mm kuubik"
"$PHP_BIN" artisan printcraft:slicer tests/Fixtures/slicer/cube.stl --printer="Bambu Lab P2S 0.4 nozzle" --filament="Bambu PETG Basic" || true

say "Proovi-slice: Creality K2 Plus, 20 mm kuubik"
"$PHP_BIN" artisan printcraft:slicer tests/Fixtures/slicer/cube.stl --engine=orca --printer="Creality K2 Plus 0.4 nozzle" --filament="Generic PETG" || true

"$PHP_BIN" artisan config:cache >/dev/null
say "Kopeeri ülaltoodud väljund Claude'ile."
