# AWOS lietotāja pamācība

## Pieteikšanās un mērījumu skatīšana

1. Atveriet `https://awos.duckdns.org/`.
2. Ievadiet AWOS lietotājvārdu un paroli, ko jums izsniedzis lietotnes administrators.
3. Skatā **Mērījumi** redzami jūsu UPS ieraksti. Grafiki rāda skaitliskās vērtības pēdējās 24 stundās; laiki ir Latvijas (`Europe/Riga`) laikā.
4. Meklēšanas laukā ievadiet ierīces nosaukumu, APC lauka nosaukumu vai vērtību un nospiediet **Meklēt**.
5. Nospiediet **Detaļas**, lai atvērtu visu konkrētā mērījuma lauku sarakstu.
6. Nospiediet **Pievienot**, lai manuāli ievadītu ierīci un vienu skaitlisku rādījumu. Ierīces nosaukums ir obligāts, metrika jāizvēlas sarakstā, vērtībai jābūt skaitlim robežās no -1 000 000 līdz 1 000 000.
7. Nospiediet **Izrakstīties**, kad darbs pabeigts.

## Automātiska rādījumu nosūtīšana no UPS klienta

1. Klienta Linux ierīcē pārliecinieties, ka ir instalēti `apcaccess`, `jq` un `curl`.
2. Izveidojiet atsevišķu tokenu komandā `php cli/create_token.php` uz servera un nokopējiet to tikai vienu reizi. Ja tokens ir atklāts, atsauciet to un izveidojiet citu.
3. Klienta `client_demo` mapē saglabājiet tokenu failā `.access_token` ar īpašnieka-only atļaujām:

   ```bash
   printf '%s' 'JAUNAIS_TOKEN' > .access_token
   chmod 600 .access_token
   ```

   Neievietojiet īsto tokenu Git repozitorijā, uzvedņu žurnālā vai publiskā failā.
4. Palaidiet `chmod +x client.sh` un `./client.sh`. Veiksmīga atbilde ir `status: stored` ar `reading_id` un `fields_stored`.
5. Cron piemērs ik minūti:

   ```cron
   * * * * * /pilns/cels/uz/client.sh >> /pilns/cels/uz/client.log 2>&1
   ```

## Claude MCP savienotājs

MCP endpointa adrese: `https://awos.duckdns.org/mcp.php`. Savienotājam jāatbalsta MCP Streamable HTTP un Bearer autentifikācija ar AWOS piekļuves tokenu. Ievadiet tokenu savienotāja privātajā autentifikācijas iestatījumā kā `Authorization: Bearer <token>`; tokena vērtību nelieciet sarunā ar Claude.

Pieejamie tikai-lasāmie rīki:

- `list_readings` — sarakstam un meklēšanai. Piemēram: “Parādi pēdējos 10 UPS mērījumus” vai “Atrodi mērījumus, kuros redzams STATUS”.
- `get_reading` — viena ieraksta visu APC lauku apskatei. Jānorāda `reading_id` no saraksta.
- `get_metric_history` — skaitliskas metrikas vēsturei; piemēram, `field_name=BATTV`, `hours=24`.

Rīki atgriež tikai tokenam piesaistītā lietotāja datus. Ja dati nav atrasti, rīks to pasaka. MCP nevar pievienot vai mainīt datus.

## Kļūdu novēršana

- **Pieteikšanās neizdodas:** pārbaudiet lietotājvārdu/paroli; administrators var izveidot kontu ar `php cli/create_user.php`.
- **Lapa ziņo, ka nav pieejama:** serverī pārbaudiet Apache, PHP-FPM un MySQL žurnālus; publiski neizvadiet DB konfigurāciju.
- **`client.sh` saka, ka tokena fails nav lasāms:** pārbaudiet faila ceļu un `chmod 600 .access_token`.
- **HTTP 401:** tokens neder vai ir atsaukts. Izveidojiet jaunu tokenu un nomainiet to klienta privātajā failā.
- **HTTP 400:** pieprasījuma JSON nav objekts, ir tukšs/pārāk liels, ir ligzdota vērtība vai nederīgs lauka nosaukums/vērtība.
- **MCP neatbild:** pārbaudiet MCP URL, Bearer tokenu, HTTPS savienojumu un servera PHP kļūdu žurnālu. Tokenu nesūtiet diagnostikas ziņojumā.
- **Grafiki tukši:** pārbaudiet, vai pēdējās 24 stundās ir ieraksti ar skaitlisku `numeric_value`; tekstuālie lauki grafikos netiek rādīti.
