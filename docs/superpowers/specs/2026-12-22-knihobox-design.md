# Knihobox: návrh aplikace

Datum: 2026-12-22. Stav: ke schválení.
Vzhled a všechny obrazovky: Figma „Knihobox – vizuální směry“, stránka **Všechny obrazovky**
(https://www.figma.com/design/3fDXVhzVuCylOujKcsvLZ8). Figma je závazná pro vzhled, tento dokument pro chování.

## 1. Záměr

Osobní PWA pro dva lidi (Anton a Anna), kde si každý vede, co přečetl, a vidí to na časové ose po letech.
Přidání knihy má být rychlé: vyfotit obálku a dál nic neřešit. Název, autora, kategorii a čistou obálku
doplní appka sama na pozadí. K tomu statistiky (co čtu nejradši, kolik čtu po letech) a seznam přání,
který jde poslat rodině odkazem, třeba před narozeninami.

Sourozenec projektu Kamto (`../kamto`): stejný stack, stejný způsob nasazení, stejné konvence.

### Cíle
- Přidat knihu do 10 sekund: foto, nebo název a autor. Žádný potvrzovací krok.
- Hezká, čitelná časová osa po letech.
- Dvě oddělené knihovny, jedno společné přihlášení.
- Seznam přání sdílitelný odkazem, s rezervací „Koupím“ pro rodinu.
- Funguje jako appka na ploše iPhonu (PWA).

### Ne-cíle
- Hodnocení a recenze. Ukládá se jen název, autor, kategorie, obálka, datum přečtení, štítek Nedočteno
  a nepovinná poznámka (doplněno 2026-12-23, `2026-12-23-poznamky-design.md`).
- Sociální funkce, sdílení knihovny, společné knihy dvou profilů. Když stejnou knihu přečtou oba, má ji každý zvlášť.
- Rozečtené knihy, čtecí výzvy, cíle, připomínky.
- Vlastní doména, registrace dalších uživatelů, nativní appka.

### Anti-cíle (i kdyby to technicky fungovalo, je to selhání)
- Přidání knihy, které vyžaduje vyplňovat formulář nebo potvrzovat, co AI přečetla.
- Kniha, která navždy visí ve stavu „Doplňuje se…“.
- Texty v appce, které znějí jako psané AI (pravidla v kapitole 12).
- Osobní data nebo klíče ve veřejném repozitáři.

## 2. Uživatelé a přihlášení

- Dva pevné profily: **Anton** (barva petrolejová `#2F6F8F`) a **Anna** (švestková `#8E4A6B`). Nové profily se nepřidávají.
- Jedno společné heslo pro oba (`APP_PASSWORD_HASH` v prostředí, jako Kamto). Heslo může být jednoduché.
- Po hesle obrazovka „Kdo čte?“ s výběrem profilu. Telefon si přihlášení i vybraný profil pamatuje dlouhodobě
  (sliding session, stejně jako Kamto; dokud se uživatel neodhlásí, znovu se nepřihlašuje).
- Ochrana přihlášení proti zkoušení hesel převzatá z Kamta (throttle).
- Přepnutí profilu a odhlášení: klepnutí na ikonu profilu v menu otevře nabídku Anton, Anna, Odhlásit se.
- Každý profil vidí jen svoje knihy a svoje přání.

## 3. Navigace

Plovoucí pilulka dole, jen ikony: **Osa, Statistiky, +, Přání, Profil**. „+“ je uprostřed.
Aktivní položka má tónované pozadí. Ikona profilu je v barvě přihlášeného profilu.
Hlavička obrazovek nese jen název (Knihobox, Statistiky, Přání), jméno profilu v ní není.
Detail, Upravit a formuláře menu nemají.

## 4. Osa

- Knihy profilu seskupené po letech, nejnovější nahoře. Velký letopočet a počet knih v roce.
- Každá kniha: datum vlevo (zkratka měsíce a den), bod na svislé ose v barvě kategorie, obálka, název, autor,
  kategorie s barevnou tečkou.
- **Přesnost data** má tři úrovně: přesně (den), jen měsíc, jen rok.
  - Jen měsíc: vlevo jen zkratka měsíce.
  - Jen rok: kniha je na konci svého roku a datum vlevo nemá.
  - Řazení v roce: sestupně podle data. Knihy jen s rokem až za všemi s datem, mezi sebou podle pořadí vložení
    (nejnověji vložená nahoře).
- **Nedočteno**: kniha má pod kategorií šedý štítek „Nedočteno“.
- Stav **Doplňuje se…**: kniha se ukáže hned po uložení se šedou obálkou a textem „Doplňuje se…“ /
  „AI čte obálku“ a po doplnění se sama překreslí (krátké dotazování serveru, nic složitého).
- Stav **nepodařilo se**: obálka zůstane vlastní fotka, název „Neznámá kniha“, text „Obálku se nepodařilo přečíst“
  a tlačítko **Doplnit**, které otevře Upravit. U ručně napsané knihy, kde doplnění selže, zůstane název a autor,
  obálka je náhradní (z názvu), kategorie chybí (šedá tečka, „Bez kategorie“) a je tam stejné tlačítko Doplnit.
  Kniha bez kategorie se počítá do celkového počtu, v grafu kategorií není. *(Rozhodnutí Clauda.)*
- Prázdná osa: „Zatím žádná kniha“ a tlačítko Přidat knihu (otevře nabídku „+“).

## 5. Přidání knihy

Nabídka po „+“ (spodní panel) má nahoře přepínač **Přečtená / Přání** (na stránce Přání je předvybrané Přání,
jinde Přečtená) a tři volby:

1. **Vyfotit obálku**: `<input type="file" accept="image/*" capture="environment">`, otevře systémový foťák.
2. **Vybrat z galerie**: stejný input bez `capture`.
3. **Napsat ručně**: formulář Název, Autor, Dočteno (přesnost + datum, předvyplněno dnes), přepínač Nedočteno.
   Poznámka „Kategorie a obálka se doplní samy.“ U přání formulář nemá datum ani Nedočteno.

Fotka se před odesláním zmenší v prohlížeči (`createImageBitmap`, delší strana cca 1600 px, JPEG kvalita cca 0,82),
iOS fotky z HEIC se tím převedou na JPEG. Po odeslání se kniha **uloží hned** (bez náhledu a potvrzení),
appka se vrátí na osu (nebo na Přání) a kniha je ve stavu Doplňuje se. Kniha z fotky dostane datum dnes, přesně.

## 6. Doplňování na pozadí

### Fronta
- Tabulka úloh v SQLite. Samostatný proces v kontejneru (program v `supervisord`, jako `notify-scheduler` v Kamtu)
  ji v krátké smyčce zpracovává.
- Při chybě (Claude, Google, síť) se úloha zkusí znovu s rostoucím odstupem, přežije restart kontejneru.
  Po vyčerpání pokusů kniha přejde do stavu nepodařilo se (kapitola 4).
- Úloha musí být idempotentní: opakované zpracování nesmí přepsat ruční opravu uživatele. Pravidlo: co uživatel
  upravil v Upravit, už se automaticky nemění.

### Kniha z fotky
1. Claude přečte fotku obálky a vrátí strukturovaný výsledek: název, autor (nebo autoři), kategorie ze seznamu,
   případně návrh nové kategorie (pravidla v kapitole 7), a příznak, že obálku nejde přečíst.
2. Podle názvu a autora se dohledá kniha v **Google Books API** (`intitle:` + `inauthor:`, jazyk bez omezení).
   Z nejlepšího výsledku se vezme případně opravený zápis autora.
3. Obálky: z výsledků hledání (různá vydání téže knihy) se uloží **všechny nalezené obálky jako kandidáti**,
   klidně několik, a ta nejlepší se zvolí automaticky. Ostatní si uživatel může vybrat v Upravit (rozhodnutí uživatele).
   Ukládají se **jen odkazy** (podmínky Google nepovolují trvalé kopie). Vlastní fotka se ukládá vždy a slouží
   jako záloha, když odkaz chybí nebo přestane fungovat.

### Kniha napsaná ručně
Stejné jako výše bez kroku čtení fotky: Claude dostane název a autora, vybere kategorii a sjednotí zápis,
Google Books dodá obálku. Když obálka není, zobrazí se náhradní obálka z názvu a barvy kategorie
(vzhled jako obálky v makety, generovaná v prohlížeči, nic se nestahuje).

### Model
- **`claude-opus-5-6`** (Claude Opus 5.6, vydaný 21. 12. 2026, nejnovější Opus, stejná cena jako 5.5),
  nízké `effort`, structured outputs (`output_config.format`), oficiální PHP SDK `anthropic-ai/sdk`
  (nejnovější verze, která Opus 5.6 zná).
- Specifika Opus 5.6, se kterými musí kód počítat:
  - před čtením JSON zkontrolovat `stop_reason`: `schema_enforcement_failed` (výstup neodpovídá schématu)
    a `refusal` se berou jako chyba úlohy a jdou do opakování ve frontě,
  - ve schématu jen standardní JSON Schema (žádné `nullable`, místo něj `"type": ["string", "null"]`),
  - serverový fallback při odmítnutí (`fallbacks: "default"`, beta), ať se kniha doplní i tehdy,
  - API vyžaduje 30denní uchování dat na straně Anthropicu (u fotek obálek bez problému).
- Cena: odhadem pod 3 centy za knihu, i s importem stovek knih jednotky dolarů. Platí se z API kreditů
  Console organizace, které uživatel má zařízené přes předplatné.
- Klíč `ANTHROPIC_API_KEY` jen v proměnných prostředí kontejneru na Bunny, nikdy v repu ani v prohlížeči.

## 7. Kategorie

- Jeden společný seznam pro oba profily, každá kategorie má název, slug a barvu.
- Základní seznam (13): Osobní rozvoj, Byznys a vedení, Produktivita, Komunikace, Psychologie a vztahy,
  Zdraví, Spiritualita, Životopisy, Společnost, Román, Detektivka a thriller, Fantasy, Romantika.
  Vznikl z knih, které uživatelé už přečetli. **Kategorie „Ostatní“ neexistuje.**
- Pravidlo pro AI: vždy vybrat ze stávajících. Novou kategorii navrhnout jen tehdy, když kniha do žádné
  opravdu nepatří (příklad: první kniha poezie). Nová kategorie se založí automaticky, dostane další barvu
  z rezervní palety a je hned dostupná v Upravit i pro další knihy.
- Barvy: každá kategorie vlastní, rozlišitelná, čitelná na bílém pozadí. Návrh palety je na builderovi,
  kategorie musí mít vedle tečky vždy i text, takže barva není jediný nositel informace.
- V Upravit se kategorie vybírá ze štítků (jako v maketě). Ruční zakládání kategorií uživatelem není potřeba.

## 8. Detail, úprava, smazání

- **Detail** (klepnutí na knihu): velká obálka, název, autor, štítek Nedočteno (je-li), karta Kategorie a Dočteno.
  Vpravo nahoře **Upravit**.
- **Upravit**: řada obálek na výběr, Název, Autor, Kategorie, Dočteno (přesnost + datum),
  přepínač Nedočteno, dole Smazat knihu. Uložit vpravo nahoře, Zrušit vlevo.
- **Řada obálek** se posouvá do strany: všechny nalezené obálky (klidně pět i víc), vlastní fotka a dlaždice
  **Vyfotit** (foťák nebo galerie). Zvolená obálka má zaškrtnutí. Novou fotku jde přidat i u ručně napsané
  knihy, tím se opraví špatně nalezená obálka. *(Víc obálek: rozhodnutí uživatele. Vyfotit: rozhodnutí Clauda.)*
- **Co se stane po uložení** *(rozhodnutí Clauda)*: pole, která uživatel změnil, se zamknou a doplňování je už nikdy
  nepřepíše. Když se změnil název nebo autor, kniha jde znovu do fronty a dohledá znovu obálku a kategorii,
  ale jen ty z nich, které uživatel sám nezvolil. Totéž platí pro Doplnit u knihy, která se nepodařila.
- **Smazat** se potvrzuje dialogem „Smazat knihu …?“ s tlačítky Smazat a Zrušit. Smazání je trvalé.

## 9. Statistiky

- Nahoře celkový počet knih („42 knih celkem“) a řádek „od roku 2022, průměrně 8 knih za rok“.
- **Co nejradši čtu**: vodorovné pruhy kategorií seřazené od nejčastější, nejčastější zvýrazněná,
  barevná tečka kategorie u názvu, pět nejčastějších a zbytek v jednom řádku „Další: …“.
  Přepínač **Celkem / jednotlivé roky**.
- **Kolik čtu po letech**: sloupec za každý rok, nejsilnější rok zvýrazněný, letošní čárkovaně s popiskem „zatím“.
  Nadpis „Nejvíc knih v roce …“.
- Nedočtené knihy se do statistik **nepočítají**. Přání také ne.
- Prázdný stav: „0 knih celkem“ a „Zatím žádná kniha“.

## 10. Přání

- Každý profil má vlastní seznam přání. Mřížka obálek po třech, nahoře počet a tlačítko **Sdílet**.
- Přidání stejnými třemi způsoby jako přečtená kniha (přepínač v nabídce „+“), stejné doplňování na pozadí.
- **Detail přání**: obálka, název, autor, kategorie, tlačítko **Přečteno** (přesune knihu na osu s dnešním datem,
  přesně; datum jde potom změnit v Upravit), dole „Smazat z přání“. Upravit jako u knihy, bez data a Nedočteno.
- **Sdílení**: spodní panel s odkazem, Kopírovat, Sdílet odkaz (systémové sdílení), Vytvořit nový odkaz.
  Nový odkaz okamžitě zneplatní starý. Odkaz obsahuje náhodný, neuhodnutelný token.
- **Sdílená stránka** (bez přihlášení, jen pro čtení, `noindex`): „Anton si přeje“, počet knih, seznam
  s obálkou, názvem, autorem a kategorií. Ikona K a „Knihobox“ nahoře.
- **Rezervace „Koupím“**: návštěvník u knihy klepne Koupím. Ostatní návštěvníci pak vidí „Už ji někdo kupuje“
  (kniha zešedne), ten, kdo rezervoval, vidí „Kupuješ ty“ a může Zrušit. Kdo rezervoval, se pozná podle
  náhodného tokenu uloženého v jeho prohlížeči (bez účtů). Majitel rezervace **nikde nevidí**.
  Když majitel knihu přesune na osu nebo smaže, rezervace zmizí s ní. Rezervace pod novým odkazem zůstávají.
  Rezervace sama vyprší po 30 dnech, aby zapomenutá rezervace neblokovala knihu navždy (rozhodnutí uživatele).
- Ochrana: CSRF a omezení počtu rezervačních požadavků z jedné adresy.

## 11. PWA, offline, ikona

- Manifest, ikona **geometrické „K“** (Figma, komponenta `Ikona/08`, černá na bílé s červeným čtvercem):
  `apple-touch-icon` 180, 192 a 512, zvlášť maskable.
- Service worker zachytává jen GET bez query stringu (zkušenosti a WebKit chyby z Kamta, `docs/NOTES.md` v Kamtu).
  Shell a poslední stav osy jdou zobrazit offline.
- Bez připojení: nahoře pilulka „Bez připojení k internetu“, „+“ je zašedlé (přidávat jde jen online).
- iOS specifika (stavový řádek, plovoucí menu, scroll kontejner, focus kroužky) převzít z řešení v Kamtu.

## 12. Texty v appce

Neosobní a věcné, co nejkratší. Nepoužívat: oddělovač „ · “, dlouhé pomlčky, šipky, obrat „To není X, ale Y“,
první osobu množného čísla („doplníme“), ikonu jiskřičky u AI, vysvětlující věty, které nic nepřidávají.
Výčty čárkou. Přesná znění tlačítek a stavů jsou ve Figmě.

## 13. Import už přečtených knih

- Uživatelé dodali seznamy přečtených knih po letech (Anton s autory, Anna jen s názvy, tři knihy „nedočteno celé“).
  Seznamy jsou **jen lokálně, mimo repozitář** (veřejné repo). Nikdy je necommitovat.
- **Příprava lokálně** *(rozhodnutí Clauda)*: CLI příkaz v lokálním Dockeru přečte seznamy, nechá každou knihu
  doplnit (Claude + Google Books: autor, kategorie, odkaz na obálku) a vytvoří kontrolní tabulku
  (název, autor, kategorie, obálka, rok, Nedočteno). Překlepy v autorech opraví dohledání v Google Books.
  Uživatelé tabulku zkontrolují, nejasné tituly opraví.
- **Přenos do produkce** *(rozhodnutí Clauda)*: skrytá stránka Import za přihlášením, kam se nahraje schválená
  tabulka (JSON). Knihy se založí přesně podle ní, se zamčenými poli, bez další fronty. Stránka umí import jen
  jednou na profil (ochrana proti zdvojení). Import proběhne před ostrým používáním appky.
- Přesnost data „jen rok“, štítek Nedočteno u označených. Pořadí: číslo 1 v seznamu je první přečtená kniha roku,
  na ose je tedy v rámci roku nejníž. *(Rozhodnutí Clauda, předpoklad o pořadí v seznamech.)*

## 14. Data (SQLite)

Orientační model, přesné schéma je na builderovi:
- `profile`: 2 pevné řádky (Anton, Anna), barva.
- `category`: název, slug, barva, příznak „založila AI“.
- `book`: profil, seznam (`read` / `wish`), název, autor, kategorie, datum, přesnost data (`day` / `month` / `year`),
  nedočteno, stav doplnění (`pending` / `done` / `failed`), cesta k vlastní fotce, zvolená obálka
  (jeden z kandidátů, nebo vlastní fotka), příznaky ručně upravených polí, pořadí vložení, časy vytvoření a změny.
- `cover_candidate`: kniha, odkaz na obálku, zdroj (Google Books, ID vydání), pořadí.
- `job`: kniha, typ, počet pokusů, čas dalšího pokusu, poslední chyba, zámek.
- `wish_share`: profil, token, vytvořeno, zrušeno.
- `reservation`: kniha, hash tokenu návštěvníka, vytvořeno.
- Session a throttle soubory na volume jako v Kamtu.
- Fotky jako soubory na trvalém volume (`var/`), servírované appkou s cache hlavičkami, mimo docroot.

## 15. Stack a provoz

- **Kostra z Kamta**, na nejnovějších stabilních verzích (ověřeno 2026-12-22): PHP **8.6.1** (`php:8.6-fpm`),
  Nette 3.3 (podporuje 8.6), Latte 3.1, Tracy 2.12, Tailwind **4.3.5**, Node **26 LTS** pro build CSS,
  Symfony 8.2, Anthropic PHP SDK **1.24.0**, PHPStan 2.4, Nette Tester 2.7.
- Docker pro vývoj (nic se neinstaluje na hostitele), `supervisord` v kontejneru: php-fpm, nginx, logy, fronta.
- **Bunny Magic Containers** + trvalý volume pro `var/` (SQLite, fotky, session). URL od Bunny, bez vlastní domény.
- **GitHub** `antonhatala/knihobox` (veřejný, jako Kamto) → GitHub Actions: `composer audit --locked`, `npm audit`,
  PHPStan, testy → build image → GHCR (veřejný obraz) → redeploy na Bunny (`BUNNY_API_KEY`, `BUNNY_APP_ID`
  v GitHub secrets). Při nalezené zranitelnosti se nenasazuje.
- Runtime tajemství jen v prostředí kontejneru na Bunny: `APP_PASSWORD_HASH`, `ANTHROPIC_API_KEY`, `GOOGLE_BOOKS_API_KEY`.
- Testy jako v Kamtu: Nette Tester + PHPStan, Playwright e2e v Chromiu i WebKitu (mobilní viewport).

## 15a. Zálohy

Všechna data (SQLite a fotky) jsou na jednom volume na Bunny. Kamto zálohy nemá, Knihobox ano (rozhodnutí uživatele).

- **Kam:** samostatná storage zóna v **Bunny Storage**. Uživatel ji založí, údaje k ní jdou do prostředí kontejneru
  (`BACKUP_STORAGE_ZONE`, `BACKUP_STORAGE_PASSWORD`, `BACKUP_STORAGE_ENDPOINT`), nikdy do repa.
- **Kdy:** každou noc (Europe/Prague), plánovač v `supervisord` stejně jako `notify-scheduler` v Kamtu.
- **Co:** konzistentní kopie databáze (`VACUUM INTO` nebo SQLite backup API, ne prosté kopírování souboru)
  a nové fotky. Fotky se nemění, takže se nahrávají jen přibývající.
- **Jak dlouho:** kopie databáze 30 dní, starší se mažou. Fotka smazaná v appce zmizí ze zálohy po 30 dnech.
- **Chyba zálohy** se zapíše do logu (konzole Bunny), appka běží dál.
- **Obnova:** popsaný postup (stažení kopie databáze a fotek na volume) a jedna zkušební obnova před ostrým
  spuštěním.

## 16. Zvažované přístupy

**Doplňování na pozadí**
- A. Fronta v SQLite + samostatný proces v kontejneru. Opakuje při chybě, přežije restart. **Zvoleno.**
- B. Doplnit ve stejném požadavku po odeslání odpovědi. Jednodušší, ale při chybě kniha zůstane navždy v Doplňuje se.
- C. Doplňování řízené z prohlížeče. Funguje jen s otevřenou appkou. Vyřazeno.

**Obálky**
- Stahovat obálky z Google Books k sobě: rychlé a nezávislé, ale v rozporu s podmínkami Google. Vyřazeno.
- **Ukládat jen odkazy** na obálky z Google Books (víc kandidátů na výběr) a vlastní fotku vždy jako zálohu. **Zvoleno.**
- obalkyknih.cz: hledá jen podle ISBN, vyžaduje registraci a také zakazuje trvalé ukládání. Případné rozšíření později.

**Model AI**
- Haiku 5.5 je asi 40× levnější, Opus přesnější na české obálky. Při desítkách knih ročně je cena zanedbatelná,
  proto Opus, a to nejnovější **Opus 5.6** (stejná cena jako 5.5, rozhodnutí uživatele).

**Repozitář**
- Veřejný jako Kamto (Bunny stáhne veřejný obraz bez přihlášení), osobní data mimo repo. **Zvoleno.**
  Soukromý repozitář by vyžadoval přístupový klíč k registru v Bunny.

## 17. Na builderovi

- Přesné schéma databáze, názvy tras, struktura presenterů a komponent.
- Rozvrh opakování ve frontě a počet pokusů, interval dotazování osy na dokončení doplnění.
- Velikost a kvalita zmenšené fotky, limity uploadu.
- Paleta barev kategorií a rezervní barvy pro nové kategorie.
- Náhradní obálka generovaná z názvu a barvy kategorie.
- Prompt pro Claude a JSON schéma výstupu, výběr nejlepšího výsledku z Google Books.
- Délka session, parametry throttle, rate limit rezervací.
- Formát kontrolní tabulky pro import.
