# Knihobox

Osobní PWA pro dva profily (Anton, Anna): přečtené knihy na časové ose po letech, přidání fotkou obálky nebo ručně,
doplnění na pozadí (Claude + Google Books), statistiky, seznam přání sdílený odkazem.

> Návrh: `docs/superpowers/specs/2026-12-22-knihobox-design.md`. Plán: `docs/superpowers/plans/2026-12-22-knihobox.md`.
> Technické invarianty a pasti: `docs/NOTES.md`. Vzhled: Figma `3fDXVhzVuCylOujKcsvLZ8`, stránka „Všechny obrazovky“.

## Stack
- PHP 8.6, Nette (application, di, http, security, forms, robot-loader, utils), Latte 3.1, Tracy.
- SQLite přes tenkou bránu `App\Database\Db` (`PdoSqliteDb`, `var/knihobox.db`), raw SQL v repozitářích, migrace
  `migrations/NNN_*.sql` přes `bin/migrate.php`.
- Tailwind v4 (`src/css/app.css` → `www/css/app.css`), vanilla JS, PWA.
- Doplňování: fronta v SQLite + `bin/worker.php` pod supervisord. Claude `claude-opus-5-6` přes `anthropic-ai/sdk`.
- Hosting: Bunny Magic Containers + volume na `var/`, image na GHCR, deploy GitHub Actions. Kostra převzatá z Kamta.

## Konvence
- `declare(strict_types=1);`, odsazení tabulátory, PSR-4 `App\` → `app/`, identifikátory anglicky, UI a dokumentace česky.
- **Žádné komentáře v kódu** (PHP, Latte, CSS, JS, SQL, configy, CI). Jen PHPDoc typové anotace. Invarianty do `docs/NOTES.md`.
- Čas `Europe/Prague`, data v DB ISO 8601, „dnes“ vždy z `App\Support\Clock`.
- Texty v UI doslova podle Figmy. Zakázané: „ · “, pomlčky „—“ a „–“, „→“, „To není X, ale Y“, první osoba množného čísla,
  ikona jiskřičky, vysvětlující věty.
- Tajemství jen v env (`.env` lokálně), nikdy v repu, logu ani Tracy. Repo je veřejné.
- Seznamy přečtených knih uživatelů nikdy do repa, testovací data jsou vymyšlená.
- Vždy nejnovější stabilní verze balíčků, `composer audit` a `npm audit` v CI.
- PHPStan level 9 + Nette Tester (`composer test`), e2e Playwright (Chromium + WebKit).
