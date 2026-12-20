# Printcraft: kohalik uuendus ja kontroll ühe käsuga.
# Käivita topeltklõpsuga failil uuenda.bat (projekti kaustas) või:
#   powershell -ExecutionPolicy Bypass -File deploy\local\uuenda.ps1
# Kogu väljund läheb ka faili storage\logs\uuendus.log, Claude loeb selle sealt.

$ErrorActionPreference = 'Continue'
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
Set-Location $root
$log = Join-Path $root 'storage\logs\uuendus.log'
Set-Content -Path $log -Value "Printcraft uuendus $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')" -Encoding UTF8

function Run([string]$title, [scriptblock]$command) {
    $header = "`n===== $title ====="
    Write-Host $header -ForegroundColor Cyan
    Add-Content -Path $log -Value $header -Encoding UTF8
    & $command 2>&1 | ForEach-Object {
        $line = "$_"
        Write-Host $line
        Add-Content -Path $log -Value $line -Encoding UTF8
    }
    $code = $LASTEXITCODE
    Add-Content -Path $log -Value "[väljumiskood $code]" -Encoding UTF8
    return $code
}

# Vanad failid, mille asemel on uued (Claude ei saa sinu arvutis faile kustutada)
foreach ($old in 'app\Support\Slicer\BambuProfiles.php', 'app\Support\Slicer\BambuSlicer.php', 'deploy\zone') {
    if (Test-Path $old) { Run "Eemaldan $old" { git rm -r -q $old } | Out-Null }
}

Run 'Andmebaas (migrate)' { php artisan migrate --force } | Out-Null
Run 'Vaated' { php artisan view:clear } | Out-Null
if (-not (Test-Path 'storage\app\slicer-profiles\orca\Creality.json')) {
    Run 'OrcaSlicer profiilid' { php artisan printcraft:orca-profiles } | Out-Null
}
Run 'Paketid (npm install)' { npm install --no-audit --no-fund } | Out-Null
Run 'Kujundus (npm run build)' { npm run build } | Out-Null
$tests = Run 'Testid' { php artisan test }
Run 'Printerid ja hinnaparameetrid serveri jaoks (siire.json)' { php artisan printcraft:siire eksport } | Out-Null
Run 'Slicerid' { php artisan printcraft:slicer } | Out-Null
Run 'Bambu proov: 01_base, P2S' { php artisan printcraft:slicer storage\app\private\slice-test\01_base.stl --printer="Bambu Lab P2S 0.4 nozzle" --process="0.16mm High Quality @BBL P2S" --filament="Bambu PETG Matte" --walls=4 --infill=12 --supports } | Out-Null
Run 'Orca proov: 01_base, K2 Plus' { php artisan printcraft:slicer storage\app\private\slice-test\01_base.stl --engine=orca --printer="Creality K2 Plus 0.4 nozzle" --filament="Generic PETG" } | Out-Null

if ($tests -eq 0) {
    $pushed = Run 'Salvestan GitHubi' {
        git add -A
        git commit -m "Printcrafti uuendus"
        git push
    }
    if ($pushed -eq 0) {
        # Server (Elkdata) uuendab end GitHubist. BatchMode: ilma SSH-võtmeta ei jää parooli ootama.
        Run 'Server: update.sh' {
            ssh -p 1022 -o BatchMode=yes -o ConnectTimeout=20 vhost140541ssh@printcraft.ee 'bash ~/printcraft/deploy/elkdata/update.sh'
        } | Out-Null
    }
} else {
    $msg = "`nTestid ei läinud läbi, GitHubi ei salvestatud."
    Write-Host $msg -ForegroundColor Red
    Add-Content -Path $log -Value $msg -Encoding UTF8
}

Write-Host "`nValmis. Kirjuta Claude'ile ""valmis"", ta loeb tulemuse failist storage\logs\uuendus.log." -ForegroundColor Green
Read-Host 'Vajuta Enter, et aken sulgeda'
