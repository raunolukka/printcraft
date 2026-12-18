# Printcraft Elkdatas (app.printcraft.ee)

Rakendus töötab printcraft.ee veebimajutuses (Elkdata, server eridanus.elkdata.ee) aadressil **app.printcraft.ee**.
Kood asub SSH kasutaja kodukaustas `~/printcraft`, veebikaust `htdocs/printcraft-app` on link kausta `~/printcraft/public`.
Andmebaas on sama majutuse MariaDB (`vhost140541s1`, server 127.0.0.1).

Serveris slice'imist ei ole: Elkdata keelab jagatud serveris raskeid programme käivitada. Hind arvutatakse
3MF-failist, mille oled oma arvutis Bambu Studios või OrcaSlicer'is viilutanud ja salvestanud (`SLICER_ENABLED=false`).
Sinu arvutis (Herd) töötab slice'imine edasi nagu enne.

## 1. Elkdata paneelis (admin.veebimajutus.ee) — tehtud

- Alamdomeen `app.printcraft.ee`, kataloog `htdocs/printcraft-app`, PHP 8.4. SSL paigaldub automaatselt.
- MySQL kasutaja/andmebaas `vhost140541s1`. Parool on sinu käes.
- SSH kasutaja `vhost140541ssh`, port 1022. Parooli saab muuta paneelis „SSH kasutajad“.

## 2. Paigaldus (üks kord)

Oma arvutis PowerShellis, projekti kaustas:

```powershell
scp -P 1022 deploy\elkdata\install.sh storage\app\private\siire.json vhost140541ssh@printcraft.ee:
ssh -p 1022 vhost140541ssh@printcraft.ee
```

Serveris:

```bash
bash install.sh
```

Skript teeb GitHubi jaoks lugemisvõtme ja näitab seda. Lisa võti GitHubis:
**raunolukka/printcraft → Settings → Deploy keys → Add deploy key** (kirjutamisõigust ära anna) ja vajuta serveris Enter.
Edasi küsib skript andmebaasi parooli, paigaldab paketid, teeb tabelid ja suunab
app.printcraft.ee rakendusele. Lõpuks loo kasutajad:

```bash
cd ~/printcraft && /usr/local/php84/bin/php artisan printcraft:kasutaja
```

## 3. Uuendamine

Sinu arvutis topeltklõps `uuenda.bat` (testid + GitHubi). Siis serveris:

```bash
bash ~/printcraft/deploy/elkdata/update.sh
```

## Varukoopia (iga päev)

`deploy/elkdata/backup.sh` teeb kausta `~/varukoopiad` andmebaasi koopia (`printcraft-db-*.sql.gz`) ja failide
koopia (pakkumiste PDF-id, mudelid). Koopiad hoitakse 30 päeva. Elkdata paneelis **Veebiserver → Crontab**:

```
Programm: bash shell, skript: /www/apache/domains/www.printcraft.ee/printcraft/deploy/elkdata/backup.sh, aeg: iga päev 3.15
```

Taastamine: `gzip -dc ~/varukoopiad/printcraft-db-<kuupäev>.sql.gz | mysql -h 127.0.0.1 -u vhost140541s1 -p vhost140541s1`

## Kui midagi ei tööta

- Vead: `~/printcraft/storage/logs/laravel.log`
- app.printcraft.ee annab 403: server ei järgi linki. Saada väljund `ls -la /www/apache/domains/www.printcraft.ee/htdocs` Claude'ile.
- Server on FreeBSD: kujunduse ehitustööriist seal ei tööta. Seepärast ehitab `uuenda.bat` kujunduse sinu arvutis
  ja kaust `public/build` on GitHubis koos koodiga. Serveris npm-i ei kasutata.
