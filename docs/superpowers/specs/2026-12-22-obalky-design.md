# Obálky skoro vždy: návrh

Navazuje na `docs/superpowers/specs/2026-12-22-knihobox-design.md` a na rešerši
`reports/Obálky českých knih skoro vždy.md` (lokálně, mimo repo).

## Proč

Na importu 115 knih obou uživatelů dostalo obálku z Google Books jen 63 knih (55 %). Google české knihy většinou zná,
jen bez obrázku, a dnešní kód takový záznam zahodí i s jeho ISBN. Cíl uživatele: kód doplní obálku skoro vždy.

## Cíle a hranice

- Cíl: automaticky najít obálku u co nejvíc knih, změřit procento na 115 knihách z importu a podle něj rozhodnout
  o dalším kroku.
- Cíl: obálky ukládat na vlastní volume, appka i veřejná stránka je čtou od sebe (rozhodnutí uživatele, vědomě
  i u Google, jehož podmínky trvalé kopie zakazují).
- Mimo rozsah teď: obalkyknih.cz (bez svolení provozovatelů nejde) a neoficiální adresy obalkyknih.cz
  a knihovny.cz. O nich se rozhodne po měření.
- Anticíl: vymyšlená obálka. Obrázek jiného vydání téže knihy je v pořádku, obrázek jiné knihy ne.

## Přístupy

- A. **Řetězec podle ISBN, obálky ukládat k sobě.** Zvoleno uživatelem.
- B. Počkat na svolení obalkyknih.cz a postavit vše najednou. Zamítnuto, do té doby by zůstalo 55 %.
- C. Použít i neoficiální adresy obalkyknih.cz a knihovny.cz. Odloženo na rozhodnutí po měření.

## Jak to bude fungovat

1. **Vydání a ISBN.** Pro knihu (název, první autor) se sesbírají ISBN:
   - Google Books: stávající hledání, nově se čtou `industryIdentifiers` u všech záznamů, i bez obrázku.
   - knihovny.cz API (`/api/v1/search`, filtr čeština a knihy): `isbns` a ČNB. Záznam se bere jen při shodě
     normalizovaného názvu (bez diakritiky, část před dvojtečkou) a příjmení autora. Záznamy s ČNB mají přednost.
   - ISBN se zbaví dovětků typu „(váz.)“, ověří kontrolní číslicí a převede na ISBN-13.
2. **Obrázky v tomto pořadí**, nejvýš 8 kandidátů na knihu:
   - Google: detail svazku `/volumes/{id}` u nejlepších shod kvůli větší obálce, jinak dnešní náhled.
   - Knihy Dobrovský podle ISBN: `og:image` ze stránky produktu, `gtin13` v JSON-LD musí sedět s ISBN.
   - Martinus podle ISBN: obálka z výsledku hledání.
   - Open Library podle ISBN (`?default=false`).
3. **Kontrola a uložení.** Každý obrázek se stáhne s časovým limitem, ověří (JPEG, PNG nebo WebP, nejvýš 5 MB,
   šířka aspoň 100 px, poměr stran knihy, ne známý zástupný obrázek Google) a uloží do `var/covers/`. Kandidát si
   pamatuje zdroj, původní URL, ISBN a cestu k souboru. Kandidát, který nejde stáhnout, se zahodí.
4. **Zobrazení.** Obálka se servíruje z appky (`/cover/show/{id}` s kontrolou profilu, na veřejné stránce přes
   token). Pořadí zůstává: zvolený kandidát, vlastní fotka, generovaná obálka. CSP pak stačí `img-src 'self'`.
5. **Kdy se hledá.** Hledání obálek je samostatná úloha workeru (`FindCovers`):
   - po doplnění knihy Claudem (místo dnešního výběru z Google),
   - po importu pro každou importovanou knihu (import dnes obálku zamyká, úloha proto cílí na knihy bez obálky),
   - ručně příkazem `bin/covers.php` pro knihy bez obálky nebo se vzdálenou obálkou (přestěhuje dnešní odkazy
     z Google k sobě).
6. **Měření.** Příkaz vypíše, kolik knih má obálku a z jakého zdroje. Pustí se lokálně nad 115 knihami
   z importu na dočasné databázi, osobní data zůstanou mimo repo.
7. **Druhá fáze po měření (rozhodne uživatel):** Claude s `web_search` a `web_fetch` u knih, ke kterým se nenašlo
   ISBN, případně neoficiální adresy z přístupu C.

## Upřesnění z plánování

- Minimální šířka obrázku je 100 px místo 150 px: náhledy Google mají 128 px a tvoří dnes většinu obálek z importu.
- Kniha zůstane „Doplňuje se“, dokud nedoběhne i hledání obálek. Řádek na časové ose se tak obnoví až s hotovou obálkou.
  Když hledání obálek selže, kniha skončí jako doplněná, nikdy jako „Nepodařilo se“.
- Kandidát bez uloženého souboru se nezobrazuje. Místo něj je fotka nebo generovaná obálka, CSP proto zůstane jen `'self'`.
- `var/covers/` se nezálohuje. Po obnově ze zálohy obálky znovu dohledá `bin/covers.php --all`.

## Zbývá na stavitele

- Přesný tvar migrace (nové sloupce `cover_candidate`: `source`, `isbn`, `file_path`), časové limity a souběžnost
  stahování, pravidla řazení kandidátů.
- Podmínky knihovny.cz ani obchodů nejsou zveřejněné nebo prověřené. Dotazy proto budou jen jednotky za knihu,
  s identifikací appky v User-Agent bez osobních údajů.
