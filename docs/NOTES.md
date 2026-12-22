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

## Deploy a provoz

## Zálohy a obnova
