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
- Strukturovaný výstup: `outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => [...]]]`.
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

## Zálohy a obnova
