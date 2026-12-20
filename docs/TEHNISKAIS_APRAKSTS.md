# AWOS tehniskais apraksts

## Mērķis un tvērums

AWOS apkopo UPS rādījumus no `apcaccess`. Vieni un tie paši MySQL dati ir pieejami cilvēka panelī un Claude caur MCP. Klienta sūtītie APC lauki tiek saglabāti kā mainīgi lauki; skaitliskajiem laukiem vērtība un mērvienība tiek glabāta atsevišķi.

## Uzbūve

```text
UPS ar apcupsd
  -> client_demo/client.sh (apcaccess -> jq JSON -> HTTPS POST)
  -> public_html/submit_reading.php (Bearer SHA-256 pārbaude, validācija, transakcija)
  -> MySQL: apc_readings + apc_reading_fields
       -> public_html/index.php (PHP sesija, meklēšana, detaļas, manuāla ievade, grafiki)
       -> public_html/mcp.php (MCP Streamable HTTP, tikai-lasāmi rīki)
```

## Datubāzes tabulas

- `users`: lietotājvārds, `password_hash()` parole un ID.
- `access_tokens`: tokena unikālais SHA-256 hash un `user_id` ārējā atslēga uz `users.id`.
- `apc_readings`: viena UPS snapshot metadati, īpašnieks `user_id`, ierīces nosaukums, avota laiks un servera saņemšanas laiks.
- `apc_reading_fields`: snapshot ID, APC lauka nosaukums, `raw_value`, nullable `numeric_value DECIMAL(14,4)`, nullable `text_value VARCHAR(255)` un `unit VARCHAR(32)`. Unikāls ierobežojums novērš viena lauka dublikātu snapshotā.

Visas tabulas izmanto InnoDB. Dzēšot lietotāju, viņa tokeni un mērījumi tiek dzēsti ar `ON DELETE CASCADE`; dzēšot mērījumu, tiek dzēsti tā lauki.

## Datu plūsma un validācija

1. Klients lasa `apcaccess` izvadi. Katrs `NAME: VALUE` lauks tiek pārveidots JSON objektā; vērtības tiek sūtītas kā virknes, lai saglabātu mērvienības.
2. `submit_reading.php` pieņem tikai HTTPS vietnē konfigurēto POST galapunktu, `application/json`, derīgu Bearer tokenu un JSON objektu līdz 16 KiB ar 1–64 skalāriem laukiem.
3. Serveris aprēķina tokena SHA-256 hash un izgūst tam piesaistīto `user_id`.
4. Snapshot un visi lauki tiek ievietoti vienā DB transakcijā. Skaitlis ar izvēles mērvienību tiek sadalīts skaitliskajā vērtībā, mērvienībā un neapstrādātajā vērtībā. Kļūmes gadījumā transakcija tiek atcelta.
5. Cilvēka panelis filtrē visus vaicājumus pēc sesijas `user_id`. Grafiku periods ir pēdējās 24 stundas; laiki tiek attēloti `Europe/Riga`, bet DB sesija darbojas UTC.
6. MCP endpoint autentificē to pašu tokenu, piedāvā tikai `SELECT` operācijas un katrā vaicājumā ierobežo datus pēc tokena īpašnieka.

Tīmekļa forma pārbauda ierīces nosaukumu (1–255 rakstzīmes), atļauto metrikas nosaukumu un skaitlisku, galīgu vērtību diapazonā no -1 000 000 līdz 1 000 000. API pārbauda lauku nosaukumu un vērtību izmērus un atļauj tikai skalāras JSON vērtības.

## Skati

1. **Mērījumu saraksts:** lietotāja ieraksti, meklēšana pēc ierīces/APC lauka/vērtības, galveno stāvokļu kopsavilkums un pēdējo 24 h grafiki.
2. **Mērījuma detaļas:** viena lietotājam piederoša snapshot visi APC lauki.
3. **Pievienošana:** manuāls ierīces un skaitliskā APC lauka ieraksts. Serveris validē un saglabā to ar sesijas lietotāja ID.

## MCP rīki

- `list_readings`: meklē un uzskaita lietotāja ierakstus, ar izvēles filtru un rezultātu limitu.
- `get_reading`: atgriež visus laukus vienam lietotājam piederošam mērījumam.
- `get_metric_history`: atgriež izvēlēta skaitliska APC lauka vēsturi 1–168 stundu periodam.

Rīki tikai lasa. Ja ieraksta vai skaitlisku punktu nav, atbilde to pasaka tieši.

## Palaišana un izvietošana

Skatīt [`../README.md`](../README.md) un [`../DATABASE_SETUP.md`](../DATABASE_SETUP.md). PHP konfigurācija glabājas privātā `config/database.php`; to nedrīkst ievietot Git. Apache dokumentu sakne ir `public_html`; `cli/` un klienta tokena fails nav publiskā saknē. MCP URL: `https://awos.duckdns.org/mcp.php`.

## Ierobežojumi un nākamie darbi

- Uzticama datu pieejamība atkarīga no UPS klienta un cron darbības.
- Dati jāuzskata par demonstrācijas datiem; pirms publiskas demonstrācijas izvērtē UPS sērijas numura un ierīces nosaukuma slēpšanu.
- Pārbaudīt piekļuvi caur Claude savienotāju un pārliecināties, ka tokenu var droši konfigurēt kā Bearer galveni.
- Pārbaudīt vismaz 15 datubāzes ierakstus, abu nederīgo formu ievadi un MCP rīku rezultātus.
- Pievienot automatizētus integrācijas testus un DB migrāciju versēšanu.
