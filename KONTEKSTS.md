# AWOS projekta konteksts

Šis ir projekta kanoniskais konteksta fails darbam ar kodu un MI aģentiem. Tajā apkopots projekta mērķis, prasības, arhitektūra, datubāze, izvietošanas vide, drošības noteikumi un pašreizējais stāvoklis. Lietotāja instrukcijas un iesniedzamie dokumenti atrodas atsevišķi (`README.md`, `DATABASE_SETUP.md` un `docs/`).

## Projekta mērķis

- **Nosaukums:** AWOS
- **Mērķis:** saņemt UPS rādījumus, saglabāt tos MySQL un nodrošināt vienu datu avotu cilvēka tīmekļa panelim un Claude caur MCP.
- **Datu avots:** UPS, ko klienta Linux ierīce nolasa ar `apcaccess`.
- **Lietotāji:** akumulatoru/UPS īpašnieki.

## Tehnoloģijas un izvietošana

- PHP 8.3, PDO MySQL, MySQL 8, Bash, Apache HTTP Server 2.4 un PHP-FPM.
- Serveris: Ubuntu 24.04 LTS; HTTPS sertifikātu pārvalda Let's Encrypt/Certbot; HTTP tiek novirzīts uz HTTPS.
- Apache izmanto `event` MPM un `proxy_fcgi`; PHP darbojas caur PHP-FPM, nevis `mod_php`.
- Apache dokumentu sakne ir vietnes `public_html/` mape. Tikai publiskos PHP endpointus un tīmekļa resursus glabā `public_html/`; `cli/`, konfigurācija un klienta tokena fails paliek ārpus tās.
- Vietne: `https://awos.duckdns.org/`.
- **Izvietošana:** failus augšupielādēt pa vienam esošajās servera mapēs. Neizmantot rekursīvu direktoriju kopēšanu, kas var mainīt atļaujas.
- Servera precīzs IP, firewall stāvoklis, rezerves kopiju stāvoklis un izolētu PHP-FPM pool esamība nav pārbaudīta.

## Sistēmas plūsma

```text
UPS/apcupsd
  -> client_demo/client.sh (apcaccess -> jq JSON -> HTTPS POST)
  -> public_html/submit_reading.php (Bearer tokena pārbaude, validācija, DB transakcija)
  -> MySQL (apc_readings + apc_reading_fields)
       -> public_html/index.php (sesiju aizsargāts cilvēka panelis)
       -> public_html/mcp.php (MCP Streamable HTTP, tikai lasāmi rīki)
```

### Rādījumu API

- Endpoint: `POST https://awos.duckdns.org/submit_reading.php`.
- Galvenes: `Authorization: Bearer <access_token>` un `Content-Type: application/json`.
- Klients pārveido katru `apcaccess` `NAME: VALUE` lauku par JSON objekta īpašību. Vērtības tiek sūtītas kā virknes, saglabājot mērvienības, piemēram, `"LINEV": "233.0 Volts"`, kā arī tekstu (`STATUS`, `MODEL`, `N/A`).
- Endpoint pārbauda tokena formātu un SHA-256 jaucējvērtību, pieņem tikai JSON objektu līdz 16 KiB ar 1–64 skalāriem laukiem, ierobežo lauku nosaukumu un vērtību garumu un noraida ligzdotus masīvus/objektus.
- Derīgs pieprasījums vienā DB transakcijā izveido `apc_readings` ierakstu un tā `apc_reading_fields` laukus. Kļūmes gadījumā transakcija tiek atcelta.
- Skaitliskām vērtībām tiek atdalīts skaitlis un izvēles mērvienība; vienmēr saglabā arī sākotnējo `raw_value`.
- Veiksmīga atbilde: HTTP `201`, `status: stored`, `reading_id` un `fields_stored`.

### Cilvēka panelis

- Sākumlapa ir `public_html/index.php`. Vecs `index.html` nedrīkst palikt `public_html/`, jo Apache var izvēlēties to PHP sākumlapas vietā.
- Pieteikšanās izmanto `users` kontu un `password_verify()`, PHP sesijas, `HttpOnly`, `Secure`, `SameSite=Lax` sīkdatni, sesijas ID maiņu pēc pieteikšanās un CSRF tokenus.
- Trīs skati: meklējams mērījumu saraksts, viena mērījuma detaļas un manuāla skaitliska mērījuma pievienošana.
- Vaicājumi tiek ierobežoti ar sesijas `user_id`. Grafikos attēlo tikai skaitliskos laukus pēdējās 24 stundās; katram laukam ir atsevišķa skala.
- DB laiki tiek glabāti/vaicāti UTC; lapā tie tiek attēloti `Europe/Riga` laika zonā.
- Forma pārbauda ierīces nosaukumu, atļauto metrikas nosaukumu un galīgu skaitli diapazonā no -1 000 000 līdz 1 000 000.

### MCP

- Endpoint: `https://awos.duckdns.org/mcp.php`.
- Transports: MCP Streamable HTTP, JSON-RPC, Bearer tokens.
- Trīs tikai-lasāmi rīki:
  - `list_readings` — meklē/uzskaita lietotāja mērījumus.
  - `get_reading` — atgriež visus laukus vienam lietotāja mērījumam.
  - `get_metric_history` — atgriež vienas skaitliskas APC metrikas vēsturi 1–168 stundu periodam.
- Rīku SQL vaicājumi ir piesaistīti tokena īpašniekam; neatrasta rezultāta gadījumā jāatgriež skaidrs paziņojums.
- MCP pieslēgšana Claude un pieci iesniedzamie ekrānuzņēmumi vēl jāapstiprina faktiski Claude klientā.

## Datubāzes modelis

- `users`: unikāls `username`, `password` hash un izveides laiks.
- `access_tokens`: tokena unikāls SHA-256 hash, `user_id` FK uz `users.id`, izveides laiks.
- `apc_readings`: viena UPS snapshot metadati (`user_id`, `device_name`, `source_timestamp`, servera saņemšanas laiks `received_at`).
- `apc_reading_fields`: viens APC lauks katrā rindā (`reading_id`, `field_name`, `raw_value`, nullable `numeric_value DECIMAL(14,4)`, nullable `text_value VARCHAR(255)`, nullable `unit VARCHAR(32)`). Unikāls pāris `(reading_id, field_name)`.
- Visas tabulas izmanto InnoDB. Ārējās atslēgas izmanto `ON DELETE CASCADE`.
- `cli/create_schema.php` izveido shēmu ar `CREATE TABLE IF NOT EXISTS`. Shēmas izveidei `awos_app` īslaicīgi vajadzīgas `CREATE` un attiecīgās `REFERENCES` atļaujas. Pēc shēmas palaišanas pagaidu DDL privilēģijas jāatsauc; `REFERENCES ON awos.users` jāsaglabā, kamēr ir FK saites uz `users`.
- Detalizētas MySQL komandas un konfigurācijas piemērs ir `DATABASE_SETUP.md`.

## Klienta ierīce

- `client_demo/client.sh` izmanto `apcaccess`, `jq` un `curl`; to var palaist cron.
- Tokens glabājas lokālā `client_demo/.access_token` failā ar `chmod 600`. Fails ir `.gitignore` un nekad nav jāaugšupielādē serverī vai repozitorijā.
- Uzstādīšana: `chmod +x client.sh`; palaišana no klienta mapes: `./client.sh`.
- Veiksmīgas nosūtīšanas piemērs: `status: stored` ar `reading_id` un saņemto lauku skaitu.

## Konfigurācija un drošība

- Reālā `awos.duckdns.org/config/database.php` ir privāta un izslēgta no Git; `database.example.php` ir tikai paraugs.
- Neiekļaut Git, publiskos failos vai uzvedņu žurnālos paroles, tokenus, privātās SSH atslēgas, DB konfigurāciju vai dumpus.
- Tokenu veidošanai lieto kriptogrāfiski drošu nejaušību; DB glabā tikai SHA-256 hash. Atklāts tokens jāatsauc un jāaizstāj.
- Paroles glabā `password_hash()` formā.
- Neizvadīt pilnu `$_SERVER`, jo tajā var būt autentifikācijas galvenes vai sīkdatnes.
- `awos_app` nedot `ALL PRIVILEGES`; piešķirt tikai lietotnei nepieciešamās CRUD un tokena pārbaudes atļaujas.
- `phpinfo_local_only.php` ir root īpašumā un ierobežots ar Apache `Require local`; to neaizvietot un nepadarīt publiski pieejamu.
- Pirms publiskas demonstrācijas izvērtēt UPS sērijas numura, resursdatora nosaukuma un citu identificējošu datu rādīšanu.

## Palaišana un pārbaudes

- Shēmas skripts no lietotnes saknes: `php cli/create_schema.php`.
- Lietotāja izveide: `php cli/create_user.php`.
- API tokena izveide: `php cli/create_token.php`.
- Klienta tests: uz APC klienta ierīces palaist `./client.sh`; gaidīt `status: stored`.
- PHP sintakse: `php -l public_html/index.php`, `php -l public_html/submit_reading.php`, `php -l public_html/mcp.php` un CLI skripti.
- Sākotnējā Apache konfigurācijā `AllowOverride None`; konfigurācijas izmaiņām nepaļauties uz `.htaccess`.
- Administratora darbības pārbaudes: `apache2ctl configtest`, `apache2ctl -M`, `systemctl is-active apache2 php8.3-fpm`, `certbot certificates` un `curl -I https://awos.duckdns.org/`.

## Pašreizējais stāvoklis un iesniegšanas darbi

- Rādījumu saņemšana un DB saglabāšana ir pārbaudīta: SQL izvadē bija 4 snapshoti ar 37 laukiem katrā, ieskaitot skaitliskas vērtības un atsevišķas mērvienības. Tas ir pēdējais zināmais testa rezultāts, nevis garantēts pašreizējais ierakstu skaits.
- Cilvēka panelis, pieteikšanās, trīs skati, ievades validācija, Latvijas laiks un MCP endpointa trīs rīki ir implementēti lokālajos failos. Pēc pēdējām izmaiņām jāpārbauda servera versijas un MCP darbība Claude.
- Kursa prasības, kas vēl faktiski jāapstiprina: vismaz 15 ieraksti; divas nederīgas ievades ar saprotamu kļūdu; 3 MCP rīki Claude; pieci V4 ekrānuzņēmumi; publiska MCP adrese; GitHub repozitorijs ar vismaz 8 saprotamiem commit; konta sensitīvo datu neesamība repozitorijā un tā vēsturē.
- Iesniedzamie dokumenti atrodas `docs/`: `TEHNISKAIS_APRAKSTS.md`, `LIETOTAJA_PAMACIBA.md`, `DARBA_LAPA.md`, `prezentacija.html` un `ekranuznemumi/`.
- `uzvednes.md` jāpapildina ar lietotāja faktisko darba gaitu, datumiem, commit saitēm un paša novērotām MI kļūdām. Neizdomāt pieredzi vai rezultātus.
- GitHub saite, vismaz 8 commit, Claude ekrānuzņēmumi, aizpildīta/parakstīta darba lapa un ZIP arhīvs vēl jāizveido vai jāpārbauda.

## Iepriekšējā servera konteksta fakti

- DB savienojumam iespējoti `mysqli` un `pdo_mysql`; PHP OPcache ir iespējots.
- PHP-FPM izmanto aktīvo FPM konfigurāciju, nevis PHP CLI konfigurāciju.
- Directory listing ir izslēgts. Vietnes sākotnējā konfigurācijā `.htaccess` override nebija atļauti.
- Nav pārbaudītas: precīzas Ubuntu pakotņu versijas un drošības ielāpi, Certbot atjaunošanas taimera stāvoklis, izolēts PHP-FPM pool, ugunsmūris, rezerves kopijas, monitorings un izvietošanas automatizācija.

Detalizētie lietotāja un iesniedzamie dokumenti (`README.md`, `DATABASE_SETUP.md` un `docs/TEHNISKAIS_APRAKSTS.md`) paliek attiecīgajam mērķim; šis fails ir vienīgais apvienotais konteksts MI darba turpināšanai.
