# Technické poznámky a pasti

Invarianty a pasti, které nejsou vidět z kódu (kód je bez komentářů).

## Vývoj
- Vše běží v Dockeru: `docker compose run --rm php composer test`, `docker compose run --rm composer …`,
  `docker compose run --rm node npm …`. Na hostitele se nic neinstaluje.
- Appka lokálně: `docker compose up -d nginx` → http://localhost:8085, heslo `knihobox`.
- Tajemství pro lokální běh jsou v gitignorovaném `.env` (vzor `.env.example`). `.dockerignore` vylučuje `.env`,
  protože produkční image je veřejný na GHCR.
- `DATABASE_PATH` je jen pro testy, na Bunny se nenastavuje (stejná past jako v Kamtu).
- Oficiální `php:8.6-fpm` nemá `mbstring`. Appka ho nepotřebuje; kdyby ho chtěla závislost, doplnit do Dockerfile.

## Migrace

## DB a repozitáře

## Doplňování na pozadí

## Claude API

Ověřeno v `vendor/anthropic-ai/sdk` 1.24.0:

- `new Anthropic\Client(apiKey: ..., requestOptions: ['transporter' => PSR-18 klient, 'maxRetries' => N])`. Prázdný
  `apiKey` neznamená chybu: klient pak hledá `ANTHROPIC_API_KEY` a přihlášení `ant auth login`. Proto továrna bez klíče
  vyhodí výjimku sama a testy předávají vymyšlený klíč.
- Volání jde přes `$client->beta->messages->create(...)`, protože jen beta služba má `fallbacks` a `betas`
  (`betas` se posílá jako hlavička `anthropic-beta`). Pojmenované parametry jsou camelCase: `maxTokens`, `outputConfig`.
- Obrázek: `['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => ...]]`.
  SDK klíč `mediaType` serializuje na `media_type`.
- Strukturovaný výstup: `outputConfig: ['effort' => Effort::HIGH, 'format' => ['type' => 'json_schema', 'schema' => [...]]]`.
  Úsilí je u všech dotazů stejné (fotka, doplnění podle názvu, import), aby výsledky byly srovnatelné. Kvůli
  přemýšlení je `maxTokens` 16000 a timeout klienta 120 s.
  Schéma nesmí mít `nullable`, nulovatelný typ je `["string", "null"]`.
- `stopReason` je řetězec. `schema_enforcement_failed` a `max_tokens` se opakují, `refusal` je trvalé selhání.
  Před `json_decode` se vždy kontroluje `stopReason`.
- S `fallbacks: 'default'` může odpověď obsahovat blok typu `fallback`, text se proto bere z prvního bloku typu `text`.
- Výjimky: `Core\Exceptions\APIConnectionException` (síť, timeout), `APIStatusException` s `$status`.
  429 je `RateLimitException`, 5xx `InternalServerException`, 529 `OverloadedException`. Tyto jsou dočasné, ostatní 4xx
  trvalé.
- Výjimky z Claude a Google Books se převádějí na `RetryableEnrichmentException` / `PermanentEnrichmentException` bez
  `previous`. Původní výjimka nese URL s `key=` (Google) nebo request s hlavičkou `x-api-key`, a ta se nesmí dostat
  do logu ani do Tracy.
- Model `claude-opus-5-6` nejde spustit bez přemýšlení. Parametr `thinking` se neposílá, hloubku řídí `effort`.
- Doplnění podle názvu (`describe`): název se nepřekládá, autor se doplní jen u bezpečně poznané knihy, jinak
  prázdný seznam, neznámá kniha zůstane, jak je zadaná. Ověřeno na vzorku 17 knih ze seznamů (2026-12-22):
  všichni doplnění autoři odpovídali Google Books. České tituly v Google Books často nemají obrázek obálky.

## Import přečtených knih

- Seznamy jsou osobní data a leží mimo repo. Příprava běží lokálně:
  `docker compose run --rm --no-deps -e DATABASE_PATH=/tmp/import.db -v "<složka se seznamy>:/seznamy" php sh -c 'php bin/migrate.php > /dev/null && php bin/import-prepare.php <anton|anna> /seznamy/<profil>.md /seznamy/import'`.
  Čistá databáze jen se základními kategoriemi zabrání tomu, aby do promptu prosákly kategorie z e2e testů.
  `--dry-run` jen spočítá knihy po letech a nic nevolá. Výstup uvnitř repozitáře skript odmítne.
- Parser: rok je řádek `2025` nebo `### 2025`, položka volitelně začíná `1.`, `-` nebo `*`, autoři jsou tučně
  za ` - ` (více autorů spojí čárkou), `(nedočteno celé)` kdekoliv na řádku označí nedočtenou knihu. Řádky před
  prvním rokem a nadpisy `#` se ignorují. `position` je pořadí v roce od 1.
- `ImportPreparer` volá `describe` a Google Books stejně jako worker (`CatalogResolution`), JSON se zapisuje
  po každé knize a opakované spuštění přeskočí hotové řádky bez chyby. Kontrolní tabulka `{profil}.md` ukazuje
  i původní zápis ze seznamu a chybu. Opravy se dělají přímo v JSON.
- JSON má tvar `{"profile": "anton", "books": [...]}`. Soubor jiného profilu `Importer` odmítne
  („Soubor patří jinému profilu.“), protože import jde udělat jen jednou.
- Nahrání: skrytá stránka `/import` (jen přihlášený profil, v menu není). `Importer` vše vloží v jedné
  transakci: rok s přesností na rok, `source=import`, `status=done`, první kandidát obálky, zámky Title, Author a
  Category (obálku ne, kandidáti z přípravy importu nejsou volba uživatele) a pro každou knihu úloha
  `find_covers`. Pořadí vkládání `year ASC, position ASC`, osa řadí podle `id DESC`, takže poslední kniha roku
  je nahoře. Druhý import téhož profilu skončí „Import už proběhl.“ (`import_run`).
- `Db::transaction` je vnořitelná: uvnitř běžící transakce jen zavolá callback a chyba shodí celou vnější.

## Obálky

- Úloha `find_covers` (`CoverRefresher`) běží po každém doplnění (enricher nechá stav `pending` a úlohu přepíše na
  `find_covers`) a po importu. Kniha je „Doplňuje se“, dokud nedoběhne. Selhání hledání obálek knihu dokončí
  (`done`), nikdy `failed`.
- `CoverFinder`: svazky Google (současní kandidáti s `volume_id`, pak hledání; nejvýš 4, napřed detail svazku kvůli
  větší obálce), pak ISBN z knihovny.cz (ČNB a novější vydání dřív) a z Google (nejvýš 3) a pro každé ISBN Knihy
  Dobrovský, Martinus a Open Library. Nejvýš 8 uložených kandidátů. Selhání zdroje se zaloguje a pokračuje se.
- Shoda názvů (`Titles::rank`) porovnává hlavní část názvu (před `:` a před koncem věty, pokud před ním jsou
  aspoň dvě slova) a má pořadí: stejný název, kratší začátek našeho názvu o aspoň dvou slovech („Odse*te se“
  k „Odse*te se, vypadněte…“), delší pokračování našeho („Placebo jsi ty“ k „Placebo“), jiný. Bere se vždy jen
  nejlepší dostupná úroveň (`Titles::best`), takže „Mít vše hotovo v praxi“ nevyhraje nad „Mít vše hotovo“.
- Google s autorem: obrázky z nejlepší úrovně (i „jiný“, Google sám filtruje `intitle` a `inauthor`), ISBN jen od
  úrovně „delší“ výš. Bez autora jen stejný nebo kratší název a aspoň dvě slova, jednoslovný název bez autora se
  nehádá ani přes knihovny.cz (obálka jiné knihy je horší než žádná). knihovny.cz s autorem berou i „delší“.
- Když hledání s autorem nic nenajde, zkusí se hlavní část názvu bez autora a autor se porovná tolerantně
  (`Authors::resemble`: příjmení bez „-ová“, překlep o jedno písmeno, např. Cainová a Cain, Fialová a Fílová).
  knihovny.cz při prázdném výsledku zkusí příjmení bez „-ová“, protože zahraniční autory katalogizují v původním
  tvaru.
- Dobrovský: obálka jen když stránka produktu obsahuje `"gtin13":"<isbn>"`. Martinus ukazuje podobné tituly i bez
  shody, proto se otevře stránka první položky a obálka se bere jen při `"isbn":"<isbn>"`. Open Library s
  `?default=false`, takže chybějící obálka je 404.
- Guzzle `sendRequest` nesleduje přesměrování; `CoverFiles` a `DobrovskyLookup` je sledují ručně, jen `https://`.
- `CoverFiles` ukládá do `var/covers/<sha256 32 znaků>.<jpg|png|webp>` (stejný obrázek jednou): JPEG, PNG nebo WebP,
  nejvýš 5 MB (hlídá už klient při přenosu), šířka aspoň 100 px, výška/šířka 0,9 až 2,0 (některé knihy jsou
  čtvercové, třeba řada vydání Jan Melvil), bez známých zástupných obrázků v `CoverFiles::Placeholders` (dva od
  Google podle Calibre, „Omlouváme se, obálka zatím není dostupná“ od Knih Dobrovský).
- `CoverRefresher`: uložený zástupný obrázek smaže i bez náhrady. Když některý zdroj selže (třeba kvóta Google),
  uložené obálky, které se znovu nenašly, zůstanou a vybraná obálka se nemění. Když všechny zdroje odpověděly a nic
  nenašly, nezamčené uložené obálky zmizí (pocházely ze starší, volnější shody). Zamčená volba zůstává vždy.
- Zobrazují se jen kandidáti s `file_path` (`/cover/show/<id>`, na veřejné stránce `/prani/<token>/obalka/<id>`
  jen pro přání majitele odkazu). CSP `img-src 'self' data: blob:`. Výběr v úpravě ukazuje jen uložené kandidáty,
  položky formuláře ale obsahují všechny, aby vzdálený kandidát z dřívějška nerozbil výchozí hodnotu.
- `var/covers/` se nezálohuje. Po obnově ze zálohy:
  `docker exec -u www-data <kontejner> php bin/covers.php --all`.
- Ruční dohledání knih bez uložené obálky: `php bin/covers.php [--all] [--limit=N]`, vypíše jen id knihy a zdroj
  a na konci souhrn podle zdroje. Mezi knihami pauza 1 s.
- Měření nad importem lokálně (bez Clauda, data mimo repo): dočasná databáze `-e DATABASE_PATH=/tmp/measure.db`,
  `php bin/migrate.php`, oba JSONy přes `Importer`, pak `php bin/covers.php`. Obálky přitom padají do `var/covers/`
  vývojového stromu, po měření je smazat.
- Měření počítá nalezené obálky, ne správné. Zástupné obrázky a obálky jiných knih odhalí jen pohled na osu.
- Log (úroveň info, `log/info.log`, v kontejneru na výstup, tedy v logu Bunny): „Worker spuštěn.“ (každý start,
  supervisord ho restartuje po 15 minutách), „Úloha <druh> pro knihu N, pokus K.“, „Doplnění knihy N hotovo.“,
  souhrn hledání „Obálky pro knihu N: výsledky Google X [bez autora], ISBN …, nalezeno google 1, dobrovsky 1.“
  a výsledek „Obálky pro knihu N: vybraná obálka <zdroj>.“ nebo „bez obálky.“ Varování a chyby zůstávají jako dřív.
- Migrace `004_requeue_covers.sql` po nasazení jednou odemkne obálku u importovaných knih a zařadí `find_covers`
  pro všechny knihy s názvem (rozběhnutou úlohu nepřepíše). Ručně vybraná obálka u ostatních knih zůstane.
- Všechny odchozí požadavky nesou `User-Agent: Knihobox/1.0` a nic o uživatelích.

## Poznámky

- `book.note` je jen u knih na ose, i nedočtených. Mění ji pouze `Book:note`, bez zámků a bez fronty. Na osu nesmí,
  protože tu service worker ukládá offline.
- Pole má výšku 45dvh a posouvá se uvnitř, aby Uložit zůstalo nad klávesnicí i u dlouhého textu. Bez sítě je Uložit
  vypnuté (`data-online-only`), jinak by se odesláním ztratil rozepsaný text.

## Obrázky a vzhled

- Fotky a obálky posílá `BasePresenter::sendImage`: odebere `Pragma` a `Expires`, které pošle start session, nastaví
  `Cache-Control`, ETag a Last-Modified, a na `If-None-Match` vrátí 304. Prohlížeč, který při obnovení stránky
  obrázky ověřuje, je tak nestahuje znovu celé. Service worker adresy s `?` neobsluhuje, cache je čistě HTTP.
- Hlavní obrazovky (osa, statistiky, přání, import) mají stejnou hlavičku `.page-header` s nadpisem `.page-title`
  (h1), aby nadpis při přepínání neposkakoval. Hlídá to e2e `22-page-titles`.
- Rámeček fokusu (`:focus-visible`) jen při ovládání klávesnicí. Prohlížeče ho po kliknutí myší kreslí třeba
  u `<select>`, proto `app.js` nastaví `data-input="pointer"` na `pointerdown` a `"keyboard"` na Tab a CSS ho
  v režimu myši skryje. Samotný `<dialog>` rámeček nemá nikdy. Hlídá to e2e `99-focus-ring`.

## PWA a iOS

- Ikony vznikly z `www/icons/icon.svg` (export znaku K z Figmy, komponenta `Ikona/08`) a
  `www/icons/icon-maskable.svg` (stejný znak zmenšený na 84 %, celý leží v bezpečné zóně 80 %).
  PNG 192, 512, maskable 192 a 512 a `apple-touch-icon.png` 180 se renderují v Chromiu přesně
  v cílové velikosti (`deviceScaleFactor: 1`, bílé neprůhledné pozadí). Při změně znaku upravit
  obě SVG a PNG vyrenderovat znovu.
- Service worker (`www/sw.js`) nikdy nesahá na ne-GET požadavky, cizí origin ani URL s query
  stringem. Navigace na `/` jde nejdřív na síť a úspěšnou odpověď bez přesměrování uloží do cache
  `knihobox-timeline`; bez sítě vrátí uloženou osu, jinak `/offline.html`. Ostatní navigace bez sítě
  končí na `/offline.html`. CSS, JS a manifest jdou nejdřív na síť (cache je jen záloha pro offline),
  takže po nasazení nehrozí zastaralé styly a `knihobox-static-v1` stačí zvednout jen při změně
  seznamu předem ukládaných souborů. Ikony a fonty se berou z cache.
- Uložená osa obsahuje seznam knih profilu. Před odesláním „Odhlásit se“ a přepnutím profilu
  `app.js` smaže `knihobox-timeline` (formuláře s `data-clear-offline`) a formulář odešle znovu
  přes `requestSubmit(submitter)`, aby se neztratila hodnota tlačítka profilu.
- Bez sítě ukazuje layout pilulku „Bez připojení k internetu“ a tlačítka `[data-add-open]` jsou
  `disabled`; řídí to `navigator.onLine` a události `online` a `offline`.
- iOS řešení je převzaté z Kamta. V nainstalované appce iOS 26 kreslí přes horní okraj rozmazaný
  pruh a pod stavovým řádkem ukazuje obsah, který odjel nad stránku. Proto pod `sm` nescrolluje
  dokument, ale jen `.app-scroll`: přihlášený `<body>` má `.app-shell` (horní odsazení
  `max(var(--top-inset), env(safe-area-inset-top))`, pod `sm` sloupcový flex, `height: 100dvh`,
  `overflow: hidden`) a `html` má pod `sm` `overscroll-behavior-y: none`. `--top-inset` je 3rem jen
  v `display-mode: standalone` na mobilní šířce, `--page-top` tam klesne na 0.25rem. Kód, který
  scrolluje obsah, musí pod `sm` scrollovat `.app-scroll`, ne `window`. Chromium `display-mode`
  emulovat neumí; e2e hlídá jen to, že na mobilu dokument nescrolluje.
- Plovoucí menu sedí `env(safe-area-inset-bottom) + 1rem` nad spodní hranou (`viewport-fit=cover`).
  Focus kroužky jsou jen `:focus-visible`, Safari by jinak kroužek ukázal i po ťuknutí.

## Deploy a provoz

- Image `ghcr.io/antonhatala/knihobox:{sha}` a `:latest` staví job `deploy` jen po pushi do `main` a jen
  když prošel job `test` (PHPStan, Tester, `composer audit`, `npm audit`, shellcheck). Pak akce Bunny
  (pinnutá na stejný SHA jako v Kamtu) přepne kontejner `knihobox` na nový tag.
- Bunny tahá image bez přihlášení, balíček na GHCR proto musí být veřejný (nastavení balíčku na GitHubu,
  po prvním pushi je soukromý). `.dockerignore` vynechává `.env`, `.superpowers/`, `tests/`, `docs/`,
  `seznamy/`, `import/` a `var/`, do veřejného image se nic z toho nedostane.
- Kontejner poslouchá na 8080. `supervisord` drží `php-fpm`, `nginx`, `app-log` (tail logů Tracy na stdout)
  a `worker` (`php bin/worker.php` pod `www-data`, po 15 minutách skončí a `autorestart` ho pustí znovu).
  `entrypoint.prod.sh` vytvoří `var/sessions`, `var/photos`, `temp` a `log`, předá je `www-data` a pod ním
  spustí migrace. Volume patří na `/var/www/html/var` (databáze, fotky, sessions).
- Env proměnné kontejneru: `APP_PASSWORD_HASH`, `ANTHROPIC_API_KEY`, `GOOGLE_BOOKS_API_KEY`, později
  `BACKUP_STORAGE_*`. PHP-FPM z oficiálního image má `clear_env = no`, takže je vidí i webové požadavky.
  Bez `ANTHROPIC_API_KEY` worker hned spadne a `supervisord` ho po několika pokusech nechá ve stavu `FATAL`.
- nginx posílá do PHP `HTTPS on`: Nette pak dělá absolutní odkazy (sdílený odkaz na přání) přes https
  a cookies mají `Secure`. Hostitel bere z hlavičky `Host`, kterou Bunny předává. IP pro limit rezervací
  je první položka `X-Forwarded-For`.
- CSS a JS posílá nginx s `Cache-Control: no-cache`: prohlížeč je při každém načtení ověří přes ETag (304). S `max-age`
  by po nasazení ukazoval novou stránku se starými styly, ani service worker by to nezachránil, protože `fetch` bere
  z HTTP cache. Hlídá to smoke test.
- Healthcheck volá `/sign/in`. Lokální smoke test: `docker build --target production -t knihobox:local .`,
  `docker run --rm -p 8090:8080 --env-file <soubor> -v "$PWD/var-smoke:/var/www/html/var" knihobox:local`
  a `curl -fsS http://localhost:8090/sign/in`. Do souboru s env stačí hash testovacího hesla a zástupný
  `ANTHROPIC_API_KEY`, `var-smoke` pak smazat.
- Vendor stage běží na vlastním PHP 8.6 základu, protože image `composer:2` má starší PHP.

## Zálohy a obnova

- Každou noc v 03:30 (Europe/Prague) spustí `backup-scheduler` (supervisord, pod `www-data`) `php bin/backup.php`
  s limitem 30 minut. Při chybě se zapíše do logu `Záloha selhala: …`, skript skončí s kódem 1 a appka běží dál.
- `BackupRunner`: `VACUUM INTO` do `temp/knihobox-{YYYY-MM-DD}.db`, nahrání do `db/` a smazání lokální kopie;
  v `db/` se mažou kopie starší 30 dní; z `var/photos/{profil}/` se nahrají fotky, které v `photos/{profil}/`
  ještě nejsou; fotky smazané v appce (`photo_deleted`) zmizí ze zálohy po 30 dnech.
- Bunny Storage API (ověřeno v dokumentaci bunny.net/docs/reference/storage-api, 2026-12-22): hostitel podle
  primárního regionu zóny (`storage.bunnycdn.com` pro Falkenstein, jinak např. `sg.storage.bunnycdn.com`),
  hlavička `AccessKey` s heslem zóny (záložka FTP & API Access, ne API klíč účtu). `PUT /{zona}/{cesta}` se
  surovým obsahem vrací 201 a sám založí složky, hlavička `Checksum` nese SHA256 obsahu velkými písmeny hex.
  `GET /{zona}/{slozka}/` vrací pole objektů s `ObjectName`, `IsDirectory`, `Length`, `DateCreated`
  (např. `2017-03-10T03:06:48.203`, bez časové zóny, bere se jako UTC). `DELETE /{zona}/{cesta}` vrací 200
  a složku maže rekurzivně, proto `BunnyBackupStorage` přijímá jen cesty k souborům bez `..`.
- Env: `BACKUP_STORAGE_ENDPOINT` (jen hostitel, např. `storage.bunnycdn.com`), `BACKUP_STORAGE_ZONE`,
  `BACKUP_STORAGE_PASSWORD`. Bez nich `bin/backup.php` skončí hláškou „Zálohy nejsou nastavené“. Vývojové
  kontejnery je záměrně nedostanou, aby místní `bin/backup.php` nepřepsal produkční zálohu vývojovou databází.
  Na obnovu stačí heslo zóny jen pro čtení (Read-only password).
- Ruční záloha: v konzoli kontejneru na Bunny `su -s /bin/sh www-data -c "php /var/www/html/bin/backup.php"`.
- Obnova lokálně (heslo zóny se načte z `.env`, nikam se nevypisuje):

  ```sh
  set -a; . ./.env; set +a
  Z="https://$BACKUP_STORAGE_ENDPOINT/$BACKUP_STORAGE_ZONE"
  mkdir -p var-restore/photos/anton var-restore/photos/anna
  curl -fsS -H "AccessKey: $BACKUP_STORAGE_PASSWORD" "$Z/db/knihobox-2026-12-22.db" -o var-restore/knihobox.db
  for p in anton anna; do
    curl -fsS -H "AccessKey: $BACKUP_STORAGE_PASSWORD" "$Z/photos/$p/" \
      | python3 -c 'import json,sys; [print(o["ObjectName"]) for o in json.load(sys.stdin) if not o["IsDirectory"]]' \
      | while read -r f; do curl -fsS -H "AccessKey: $BACKUP_STORAGE_PASSWORD" "$Z/photos/$p/$f" -o "var-restore/photos/$p/$f"; done
  done
  ```

  Pak `var-restore` přejmenovat na `var` (původní `var` odložit) a spustit dev appku. Obsah `var-restore`
  jsou osobní data, do repa ani do image nepatří.
