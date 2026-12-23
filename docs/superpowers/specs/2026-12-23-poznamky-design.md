# Poznámka ke knize: návrh

Datum: 2026-12-23. Stav: schváleno.
Vzhled: Figma `3fDXVhzVuCylOujKcsvLZ8`, stránka „Všechny obrazovky“, řádek „Kniha“: „Detail, bez poznámky“ (39:204),
„Napsat poznámku“ (39:247), „Detail s poznámkou“ (39:365).

## Záměr

Anna si chce ke knize zapsat, co se jí líbilo a které kapitoly ji zaujaly, aby se k tomu mohla později vrátit.
Mění to původní návrh, který poznámky vylučoval.

## Chování

- Jedna nepovinná poznámka ke každé knize na ose, **i ke knize se štítkem Nedočteno** (rozhodnutí uživatele:
  Nedočteno znamená, že se kniha četla a nedočetla). U přání poznámka není.
- Volný text, odstavce a řádky zůstanou zachované. Bez formátování a bez polí pro kapitoly.
- Detail bez poznámky má pod údaji tlačítko „Přidat poznámku“. Detail s poznámkou ukazuje nadpis „Poznámka“,
  vedle něj „Upravit“ a pod ním celý text.
- Psaní je na vlastní obrazovce: Zrušit, nadpis „Poznámka“, Uložit a velké textové pole. Uložit i Zrušit vedou na detail.
- Uložení prázdného textu poznámku smaže.
- Uložení mění jen poznámku: nezamyká pole, nespouští doplňování a funguje i u knihy, která se doplňuje
  nebo se ji nepodařilo doplnit.
- Doplňování na pozadí ani úprava knihy poznámku nemění. Smazání knihy smaže i poznámku.

## Soukromí

- Poznámku ukazuje jen detail knihy vybraného profilu. Není na ose (ani v její offline kopii), ve statistikách ani na
  sdílené stránce přání a neposílá se do Clauda ani do katalogů knih. Do logu se nepíše.
- Heslo je společné, po přepnutí profilu jde poznámku přečíst.
- Poznámka je součástí databáze, tedy i noční zálohy na Bunny.

## Mimo rozsah

Hodnocení, víc poznámek k jedné knize, hledání v poznámkách, poznámka při přidávání knihy, psaní offline.

## Zvažované přístupy

- **A. Vlastní obrazovka poznámky.** Dost místa na delší text, jedno klepnutí z detailu, uložení nezávislé na ostatních
  údajích. Přibude jedna obrazovka. **Zvoleno uživatelem.**
- B. Pole v Upravit knihu. Nejmenší zásah, ale pole je až pod kategoriemi a bez názvu knihy nejde uložit.
- C. Psaní přímo v detailu. Nejvíc JavaScriptu, klávesnice na iPhonu může pole překrýt.

## Na builderovi

Název sloupce a trasy, nejvyšší délka textu, styl textového pole. README a původní návrh je potřeba uvést do souladu.
