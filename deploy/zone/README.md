# Printcraft Zone.ee serveris

Rakendus töötab Fastmilli Zone.ee virtuaalserveris (`virt112858`, IP 217.146.69.38) aadressil **app.printcraft.ee**.
Andmebaas on Zone MariaDB serveris, failid (mudelid, pakkumiste PDF-id) kaustas `storage/app/private`.

## 1. Zone halduspaneelis (my.zone.ee)

1. **Domeen.** Lisa Fastmilli virtuaalserverile domeen `app.printcraft.ee`. Kui printcraft.ee DNS on mujal kui Zone'is,
   lisa seal A-kirje: `app` → `217.146.69.38`.
2. **SSL.** Lülita uuel domeenil sisse Let's Encrypti sertifikaat (HTTPS). Passkey sisselogimine töötab ainult HTTPS-iga.
3. **PHP.** Vali domeenile ja SSH-le PHP 8.4 (vähemalt 8.3).
4. **Andmebaas.** Loo uus MariaDB andmebaas (näiteks `printcraft`) ja selle kasutaja. Pane nimi, kasutaja ja parool kirja.
5. **Veebikaust.** Kirjuta üles uue domeeni HTTPS kataloog, näiteks
   `/data05/virt112858/domeenid/www.app.printcraft.ee/htdocs`.

## 2. SSH ja GitHubi ligipääs

```bash
ssh virt112858@fastmill.ee          # Zone paneelis on täpne SSH aadress ja kasutaja
ssh-keygen -t ed25519 -C "printcraft-zone" -f ~/.ssh/id_ed25519 -N ""
cat ~/.ssh/id_ed25519.pub
```

Lisa näidatud võti GitHubis: **raunolukka/printcraft → Settings → Deploy keys → Add deploy key** (ainult lugemine).

## 3. Paigaldus

```bash
git clone git@github.com:raunolukka/printcraft.git ~/printcraft
bash ~/printcraft/deploy/zone/install.sh
```

Skript küsib aadressi, andmebaasi andmed ja veebikausta, paigaldab paketid, ehitab kujunduse, teeb andmebaasi
tabelid ja suunab veebikausta rakenduse `public` kausta. Lõpuks loo kasutajad:

```bash
cd ~/printcraft && php artisan printcraft:kasutaja
```

## 4. Slice'imine serveris (Bambu Studio ja OrcaSlicer)

```bash
bash ~/printcraft/deploy/zone/slicers.sh
```

Skript laeb alla mõlema programmi Linuxi versiooni, pakib need lahti kausta `~/slicers` (root-õigusi pole vaja),
kirjutab teed `.env` faili ja proovib 20 mm kuubiku slice'imist. Kopeeri väljund Claude'ile.

Kui jagatud serveris programmid ei käivitu (puuduvad süsteemiteegid või protsessi piirangud), jääb rakendus tööle
nagu enne: hinna saab arvutada viilutatud 3MF-failist. Slice'imise jaoks on siis kaks võimalust: eraldi väike
Linuxi server ainult slice'imiseks või slice'imine sinu arvutis, mis võtab tööd serverist.

## 5. Andmed oma arvutist (soovi korral)

Oma arvutis (MariaDB `bin` kaust peab olema PATH-is):

```powershell
mysqldump -u root printcraft > printcraft.sql
```

Impordi fail Zone phpMyAdminis (https://pma.tll01.zone.eu/fastmill.ee) uude andmebaasi. Siis ära lisa paigaldusel
algandmeid. Mudelid ja pakkumiste PDF-id:

```powershell
scp -r storage\app\private\models storage\app\private\quotes virt112858@fastmill.ee:printcraft/storage/app/private/
```

## 6. Uuendamine

Pärast `git push` oma arvutist:

```bash
bash ~/printcraft/deploy/zone/update.sh
```
