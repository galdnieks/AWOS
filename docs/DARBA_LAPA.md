# Noslēguma darba lapa — AWOS

> Aizpildi savus personas datus un pārbaudes rezultātus. Neieraksti šeit paroli vai tokenu.

## T1. Pieteikums

| Jautājums | Atbilde |
|---|---|
| Vārds, uzvārds | TODO: aizpilda students |
| Tēma un kam lietotne palīdzēs | AWOS UPS/akumulatoru rādījumu uzraudzība; palīdz UPS īpašniekam pārskatīt spriegumu, slodzi, uzlādi un citus APC mērījumus. |
| Divas tabulas un saite | `apc_readings` → `apc_reading_fields` ar `reading_id`; papildus īpašnieks `users` un tokeni `access_tokens`. |
| Trīs jautājumi Claude | Kādi ir pēdējie mērījumi? Kāds bija BATTV/BCHARGE pēdējās 24 stundās? Kādi lauki un vērtības ir konkrētam reading_id? |
| MCP rīki | `list_readings`, `get_reading`, `get_metric_history`; visi ir tikai-lasāmi. |
| Publicēšana | Lapa: `https://awos.duckdns.org/`; MCP: `https://awos.duckdns.org/mcp.php`; GitHub: TODO: pievieno repozitorija saiti. |

## T2. MCP pārbaude

| Nr. | Jautājums Claude | Gaidāmā atbilde no lapas | Izsauktais rīks | Sakrīt | Ekrānuzņēmums |
|---|---|---|---|---|---|
| 1 | Parādi pēdējos UPS mērījumus. | Sakrīt ar saraksta skatu un datubāzi. | `list_readings` | TODO | `docs/ekranuznemumi/1.png` |
| 2 | Kāds bija pēdējais BATTV un BCHARGE? | Skaitliskās vērtības un laiki no pēdējā ieraksta. | `get_metric_history` | TODO | `docs/ekranuznemumi/2.png` |
| 3 | Parādi mērījuma ID [ID] visus laukus. | Sakrīt ar detaļu skatu. | `get_reading` | TODO | `docs/ekranuznemumi/3.png` |
| 4 | Kādi bija LINEV rādījumi pēdējās 24 stundās? | Sakrīt ar LINEV grafiku/tabulas punktiem. | `get_metric_history` | TODO | `docs/ekranuznemumi/4.png` |
| 5 | Atrodi lauku `NOT_A_REAL_FIELD`. | Rīks skaidri pasaka, ka skaitliskas vērtības nav atrastas. | `get_metric_history` | TODO | `docs/ekranuznemumi/5.png` |

Pirms 4. rindas uzņemšanas pievieno jaunu ierakstu lapā vai ar klientu un uzdod jautājumu vēlreiz, lai redzama datu izmaiņa.

## T3. Iesniegšanas lapa

| Nr. | Vienums | Saite vai faila nosaukums | Pārbaudīju |
|---|---|---|---|
| V1 | Publicētās lapas adrese | `https://awos.duckdns.org/` | TODO |
| V2 | GitHub repozitorija saite | TODO | TODO; nepieciešami vismaz 8 saprotami commit |
| V3 | MCP servera adrese | `https://awos.duckdns.org/mcp.php` | TODO: pārbaudi Claude connector |
| V4 | MCP pārbaudes ekrānuzņēmumi | `docs/ekranuznemumi/1.png` līdz `5.png` | TODO |
| V5 | Tehniskais apraksts | `docs/TEHNISKAIS_APRAKSTS.md` | TODO |
| V6 | Lietotāja pamācība | `docs/LIETOTAJA_PAMACIBA.md` | TODO |
| V7 | Uzvedņu žurnāls | `uzvednes.md` | TODO: papildini ar saviem faktiskajiem ierakstiem |
| V8 | Prezentācija | `docs/prezentacija.html` | TODO: pārbaudi un prezentē |
| V9 | Projekta arhīvs | `Uzvards_Vards_noslegums.zip` | TODO: izveido no tās pašas versijas, kas GitHub |
| V10 | Šī darba lapa | `docs/DARBA_LAPA.md` | TODO: aizpildi, paraksti |

## Pašpārbaude O1–O7

| Prasība | Pašpārbaudes statuss |
|---|---|
| O1 — 3 skati, meklēšana, detaļas, ievade | Kods sagatavots; TODO: pārbaudi pārlūkā telefonā un datorā |
| O2 — vismaz 2 saistītas tabulas, 15+ ieraksti, noturība | Tabulas ir; iepriekšējā DB pārbaudē bija 4 snapshoti. TODO: pārbaudi, ka ir vismaz 15 un dati saglabājas pēc restartēšanas |
| O3 — 2 nederīgas ievades ar saprotamu paziņojumu | Servera validācija sagatavota; TODO: izmēģini tukšu ierīces nosaukumu un tekstu skaitļa vietā |
| O4 — vismaz 3 tikai-lasāmi MCP rīki | Kods sagatavots; TODO: publicē un pārbaudi Claude savienotājā |
| O5 — lapa un MCP internetā | URL ir; TODO: pārbaudi pēc augšupielādes |
| O6 — 8+ saprotami commit | TODO: veido commit pa posmiem un pārbaudi GitHub vēsturi |
| O7 — noslēpumi ārpus koda/Git | `.gitignore` ir; TODO: pārbaudi arī Git vēsturi, atsauc nopludinātus tokenus |

## Apliecinājums

Datums un paraksts: ____________________________________
