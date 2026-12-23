# Knihobox

Osobní webová aplikace pro evidenci přečtených knih s pěknou timeline napříč roky.
Sourozenec projektu [Kamto](../kamto) (evidence pravidelných plateb).

## Záměr (domluveno)
- Zaznamenávat přečtené knihy a zobrazit je na timeline po letech.
- Dvě osoby: po zadání jednoho společného (klidně triviálního) hesla se vybírá ze dvou předem daných
  profilů **Anton / Anna**; zařízení si přihlášení pamatuje.
- **Oddělené knihovny:** každý profil vidí jen svoje knihy. Když stejnou knihu přečtou oba, přidá si ji každý zvlášť.
- Přidání knihy fotkou: vyfotím přední obálku a AI (Claude) na pozadí doplní **název, autora a kategorii**.
  Čistá obálka se dohledá v databázi podle názvu a autora, když se nenajde, použije se pořízená fotka.
- Ruční přidání: zapíšu **název a autora**, zbytek (kategorie, obálka) se doplní sám.
- **Bez potvrzovacího náhledu:** kniha se uloží rovnou a doplní se na pozadí. Chybu AI jde opravit až potom
  v detailu knihy (tlačítko Upravit).
- Odkud se berou obálky, je technická volba (uživateli je jedno, hlavně aby byly).
- **Kategorie:** základní seznam vznikne z knih, které už máme přečtené (pošleme seznam). Žádná kategorie „Ostatní“.
  AI se drží základních kategorií a novou vytvoří jen tehdy, když kniha opravdu nikam nepatří
  (např. první detektivka, když detektivka v seznamu není), aby ji necpala do obecné kategorie.
- **Datum přečtení:** přesně, jen měsíc, nebo jen rok (u starších knih).
- **Texty v appce:** bez typických znaků AI psaní (žádné „ · “, pomlčky, „my“ forma, zbytečné vysvětlivky).
- Ke knize se ukládá **název, autor, kategorie, obálka, datum přečtení** a nepovinná **poznámka** (i u nedočtené knihy).
  Žádné hodnocení.
- Data v **SQLite souboru** na trvalém disku kontejneru (stejně jako Kamto).
- PWA, hosting na Bunny.net přes jejich URL, **bez vlastní domény**.
- Návrhy vzhledu ve Figmě (Apploud, Drafts): 10 vizuálních směrů, každý = hlavní obrazovka s timeline na mobilu
  + vlastní ikona PWA. Ve vybraném směru se pak dokreslí výběr profilu, přidání fotkou, ruční přidání a detail knihy.
- **Ikona PWA:** geometrické „K“ ze Švýcarského stylu (Figma, rám 08), černá na bílé s červeným čtvercem.
- **Vzhled:** Časová osa (Figma, rám 02): bílé pozadí, patkové písmo Literata, petrolejová modrá, svislá osa
  s kulatými body v barvě kategorie.
- **Dvě stránky:** Osa a Statistiky (graf kategorií „co nejradši čtu“ a graf po letech „kolik čtu“).
- **Menu:** plovoucí pilulka dole jen s ikonami: Osa, Statistiky, +, Přání, Profil („+“ uprostřed).
  „+“ otevře nabídku: Vyfotit obálku, Vybrat z galerie, Napsat ručně.
- **Nedočteno:** kniha může mít štítek „Nedočteno“ (přepínač v Napsat ručně a v Upravit, štítek na ose
  a v detailu).
- **Profil** je v menu dole, ne v hlavičce. Ikona má barvu přihlášeného uživatele (Anton petrolejová,
  Anna švestková). Klepnutím se přepne na druhý profil nebo odhlásí.
- Všechny obrazovky: Figma, stránka „Všechny obrazovky“.

## Technika (domluveno 2026-12-22)
- **Stack:** kostra z Kamta, ale na nejnovějších verzích: PHP 8.6 (8.6.1), Nette, Latte, Tailwind v4, PWA, Docker,
  deploy na Bunny Magic Containers přes GitHub Actions a GHCR. Vždy nejnovější stabilní verze balíčků,
  `composer audit` a `npm audit` v CI.
- **Doplňování na pozadí:** fronta v SQLite a samostatný proces v kontejneru (supervisord, jako plánovač
  notifikací v Kamtu). Při chybě Claude nebo Google to zkusí znovu, přežije restart.
- **Obálky (domluveno 2026-12-22):** hledají se podle ISBN z Google Books a knihovny.cz v Google Books, Knihách
  Dobrovský, Martinusu a Open Library, ukládají se na vlastní volume (i z Google, vědomé rozhodnutí) a v Upravit si
  jde vybrat z víc vydání. Bez nalezené obálky zůstane vlastní fotka nebo vygenerovaná obálka. Návrh
  `docs/superpowers/specs/2026-12-22-obalky-design.md`, plán `docs/superpowers/plans/2026-12-22-obalky.md`.
- **AI:** Claude Opus 5.6 (`claude-opus-5-6`), klíč jen v prostředí kontejneru.
- **Seznamy už přečtených knih** (Anton, Anna) jsou kvůli veřejnému repozitáři jen lokálně, mimo repo.
  Poslouží pro základní kategorie a pro jednorázový import.
- **Repozitář:** `github.com/antonhatala/knihobox`, veřejný jako Kamto. Žádná osobní data ani klíče v repu.
- **Zálohy:** každou noc kopie databáze a nové fotky do Bunny Storage, drží se 30 dní.
- **Návrh appky:** `docs/superpowers/specs/2026-12-22-knihobox-design.md` (schváleno 2026-12-22).
- **Plán stavby:** `docs/superpowers/plans/2026-12-22-knihobox.md`.

## Rozpracováno
- **Wish list (Přání):** seznam knih, které si chci přečíst, sdílený odkazem (rodina, narozeniny).
  Návrh ve Figmě (řádek Přání): každý profil má vlastní seznam a odkaz, přidává se stejně jako přečtená kniha
  (v nabídce „+“ přepínač Přečtená / Přání), „Přečteno“ přesune knihu na osu, odkaz funguje bez přihlášení
  jen pro čtení a jde vyměnit za nový. Rodina může u knihy dát „Koupím“ (rezervace), majitel rezervace nevidí.
- **Nedočtené knihy ve statistikách:** návrh je nepočítat je.
- **Foťák v PWA:** obyčejný `<input type="file" accept="image/*" capture="environment">`, nativní appka není potřeba.
