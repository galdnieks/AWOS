# Uzvedņu un MI darba žurnāls

> Žurnālā saglabā tikai to, kas tiešām notika. Pirms iesniegšanas papildini ar savām uzvednēm, datumiem, pārbaudēm un ekrānuzņēmumiem. Nekad neiekļauj paroles, API tokenus, privātus atslēgu failus vai pilnu datubāzes dumpu.

## Posms 1 — datu pieņemšanas API un datubāze

- **Mērķis:** izveidot PHP endpointu, kas saņem UPS JSON, pārbauda Bearer tokenu un saglabā mērījumus MySQL.
- **MI palīdzība:** palīdzēja izveidot shēmu ar `users`, `access_tokens`, `apc_readings`, `apc_reading_fields`, kā arī endpointa autentifikāciju, validāciju un transakciju.
- **Pārbaude:** testa klients saņēma `status: stored`; `mysqldump`/SQL vaicājums parādīja snapshotus un laukus ar skaitliskām vērtībām un mērvienībām.

## Posms 2 — izvietošana un privilēģijas

- **Problēma:** shēmas palaišana sākumā neizdevās, jo `awos_app` trūka `CREATE` un `REFERENCES` privilēģiju.
- **Kā kļūdu pamanīju:** PHP/MySQL kļūdas kods 1142 norādīja tieši uz aizliegto darbību.
- **Kā izlaboju:** kā administrators piešķīru tikai nepieciešamās pagaidu privilēģijas, atkārtoti palaidu shēmu un pēc tam tās atsaucu. `SHOW GRANTS` pārbaudīja faktisko stāvokli.

## Posms 3 — datu interpretācija

- **Problēma:** APC lauki ietver gan skaitļus ar mērvienībām, gan tekstu (`STATUS`, `MODEL`, `N/A`).
- **Kā kļūdu pamanīju:** pārskatīju SQL rezultātus un pamanīju, ka skaitļus vajag analizēt atsevišķi no teksta, saglabājot sākotnējo vērtību.
- **Kā izlaboju:** saglabāju `raw_value`, `numeric_value`, `text_value` un `unit`; testā `LINEV`, `LOADPCT`, `BATTV` u.c. kļuva skaitliski vaicājami.

## Posms 4 — piekļuves tokena drošība

- **Problēma:** testa tokens tika ievietots sarunas tekstā un tādējādi atklāts.
- **Kā kļūdu pamanīju:** pārskatīju testa gaitu un pamanīju tokena vērtību izvadē.
- **Kā izlaboju:** tokenus glabāju lokālā ignorētā `.access_token` failā ar ierobežotām atļaujām; atklāts tokens ir jāatsauc un jāaizstāj. Šajā žurnālā tokena vērtības nav.

## Posms 5 — vēl jāpapildina

- Ieraksti faktisko uzvedni un MI atbildi, ko izmantoji login/skatu, MCP un dokumentācijas pārbaudei.
- Pievieno vismaz vienu konkrētu kļūdu, kuru pats pamanīji, tās pierādījumu, labojumu un atkārtotās pārbaudes rezultātu.
- Pievieno datumus un saites uz attiecīgajiem commit, kad tie būs izveidoti.
