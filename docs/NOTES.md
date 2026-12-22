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

## Deploy a provoz

## Zálohy a obnova
