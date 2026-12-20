# AWOS — UPS rādījumu uzraudzība

AWOS saņem `apcaccess` UPS rādījumus pa HTTPS, pārbauda piekļuves tokenu, saglabā mērījumu un tā laukus MySQL datubāzē, un nodrošina cilvēkam paredzētu paneli un tikai-lasāmu MCP savienotāju.

## Tehnoloģijas

- PHP 8.3 ar PDO MySQL, Apache un PHP-FPM
- MySQL 8
- Bash klienta ierīcē ar `apcaccess`, `jq` un `curl`
- MCP Streamable HTTP endpoint PHP failā `public_html/mcp.php`

## Uzstādīšana

1. Izveido MySQL datubāzi un `awos_app` lietotāju. Detalizētas komandas ir [`DATABASE_SETUP.md`](DATABASE_SETUP.md).
2. Kopē `awos.duckdns.org/config/database.example.php` uz `database.php`, aizpildi DB savienojumu un turi reālo failu ārpus Git.
3. Kā MySQL administrators uz laiku piešķir `CREATE` un vajadzīgās `REFERENCES` atļaujas, tad no lietotnes saknes palaiž:

   ```bash
   php cli/create_schema.php
   ```

4. Pēc shēmas izveides noņem pagaidu DDL privilēģijas, kā norādīts datubāzes instrukcijā.
5. Izveido lietotāja kontu un API tokenu:

   ```bash
   php cli/create_user.php
   php cli/create_token.php
   ```

   Tokenu parāda tikai vienu reizi. Saglabā to droši; neliec tokenu repozitorijā.
6. Klienta Linux ierīcē uzstādi `apcaccess`, `jq`, `curl`, saglabā tokenu privātā `client_demo/.access_token` failā, iestati `chmod 600` un palaid `client_demo/client.sh`. Cron piemērs ir [`docs/LIETOTAJA_PAMACIBA.md`](docs/LIETOTAJA_PAMACIBA.md).

## Cilvēka lapa

Atver vietnes HTTPS adresi, piesakies ar kontu, kas izveidots ar `cli/create_user.php`, un izmanto:

- **Mērījumi** — meklēšana, pēdējo 24 h skaitlisko lauku grafiki un mērījumu saraksts;
- **Detaļas** — viena lietotāja mērījuma visi APC lauki;
- **Pievienot** — manuāla skaitliska mērījuma forma ar servera pārbaudēm.

## MCP savienotājs

MCP endpointa adrese ir `https://awos.duckdns.org/mcp.php`. Tas lieto `Authorization: Bearer <access_token>` un piedāvā tikai-lasāmus rīkus `list_readings`, `get_reading` un `get_metric_history`. Katrs rīks vaicā tikai tokena īpašnieka datus. Claude savienotāja konfigurācijas apraksts ir [`docs/LIETOTAJA_PAMACIBA.md`](docs/LIETOTAJA_PAMACIBA.md).

## Datu drošība

- `config/database.php` un klientu `.access_token` faili ir izslēgti no Git.
- DB glabā API tokena SHA-256 jaucējvērtību, nevis pašu tokenu.
- Paroles glabā `password_hash()` formātā.
- Cilvēka lapa izmanto PHP sesiju, CSRF tokenu un lietotājam piesaistītus vaicājumus.
- MCP rīki nemaina datus.
- Nelieto publiskā demonstrācijā reālu sensitīvu UPS informāciju. Nomaini atklātu tokenu.

## Pārbaudes un iesniegšana

Pirms iesniegšanas pārbaudi vismaz 15 datubāzē saglabātus ierakstus, 3 tīmekļa skatus, divas nederīgas formas ievades, visus trīs MCP rīkus un to pašu jautājumu pirms/pēc datu izmaiņas. Aizpildi [`docs/DARBA_LAPA.md`](docs/DARBA_LAPA.md), uzņem piecus MCP ekrānuzņēmumus mapē `docs/ekranuznemumi/`, sagatavo prezentāciju [`docs/prezentacija.html`](docs/prezentacija.html) un papildini [`uzvednes.md`](uzvednes.md) ar savu faktisko darba gaitu.

GitHub repozitorijs, 8 saprotami commit, publiskais MCP savienotājs, ekrānuzņēmumi un parakstītā darba lapa ir jāapstiprina un jāiesniedz autoram. Tie netiek radīti automātiski.
