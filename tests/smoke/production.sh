#!/bin/bash
set -euo pipefail

IMAGE=${1:?Použití: tests/smoke/production.sh <image>}
NAME="knihobox-smoke-$$"
WORK=$(mktemp -d)
TOKEN=Smoke0Test0Tok3n
HASH="\$2y\$12\$lds3iDr/0epJzTLqsXaAwuv.VhdDv.dEz61TYXyDxAzu1fKZ4DBeq"

cleanup() {
	docker rm -f "$NAME" > /dev/null 2>&1 || true
	rm -rf "$WORK"
}
trap cleanup EXIT

fail() {
	printf 'SMOKE FAIL: %s\n' "$1" >&2
	docker logs "$NAME" 2>&1 | tail -20 >&2 || true
	exit 1
}

fetch() {
	curl -sS -o "$WORK/$2.html" -D "$WORK/$2.headers" -w '%{http_code}' "$BASE$1"
}

docker run -d --name "$NAME" -p 127.0.0.1::8080 -e APP_PASSWORD_HASH="$HASH" -e ANTHROPIC_API_KEY=smoke-placeholder "$IMAGE" > /dev/null
PORT=$(docker port "$NAME" 8080/tcp | head -1 | sed 's/.*://')
BASE="http://127.0.0.1:$PORT"

ready=no
for _ in $(seq 1 60); do
	if curl -fsS -o /dev/null "$BASE/sign/in" 2> /dev/null; then
		ready=yes
		break
	fi
	sleep 1
done
[ "$ready" = yes ] || fail "kontejner nenaběhl"

docker exec -u www-data "$NAME" php -r '
	$db = new PDO("sqlite:/var/www/html/var/knihobox.db");
	$db->exec("INSERT INTO wish_share (profile, token, created_at) VALUES (\x27anna\x27, \x27'"$TOKEN"'\x27, \x272026-12-22T12:00:00+01:00\x27)");
	$db->exec("INSERT INTO book (profile, list, title, author, status, source, cover_source, locked_fields, created_at, updated_at) VALUES (\x27anna\x27, \x27wish\x27, \x27Kouřová kniha\x27, \x27Autorka Zkoušková\x27, \x27done\x27, \x27manual\x27, \x27none\x27, \x27[]\x27, \x272026-12-22T12:00:00+01:00\x27, \x272026-12-22T12:00:00+01:00\x27)");
'

status=$(fetch /sign/in sign)
[ "$status" = 200 ] || fail "/sign/in vrátil $status"
grep -qi '^content-security-policy:' "$WORK/sign.headers" || fail "/sign/in nemá hlavičku CSP"
for asset in css/app.css js/app.js; do
	[ "$(fetch "/$asset" asset)" = 200 ] || fail "/$asset nevrací 200"
	grep -qi '^cache-control: no-cache' "$WORK/asset.headers" || fail "/$asset se po nasazení neověřuje na serveru"
	grep -qi '^etag:' "$WORK/asset.headers" || fail "/$asset nemá ETag"
done
if grep -qi '^set-cookie: PHPSESSID' "$WORK/sign.headers"; then
	fail "/sign/in zakládá session"
fi

status=$(fetch "/prani/$TOKEN" wish)
[ "$status" = 200 ] || fail "/prani/<token> vrátil $status"
grep -q 'Kouřová kniha' "$WORK/wish.html" || fail "/prani/<token> neukazuje přání"

status=$(fetch /prani/0000000000000000 missing)
[ "$status" = 404 ] || fail "neplatný odkaz vrátil $status"

sessions=$(docker exec "$NAME" sh -c 'ls -A /var/www/html/var/sessions | wc -l')
[ "$sessions" -eq 0 ] || fail "anonymní požadavky založily $sessions session"

printf 'SMOKE OK: %s\n' "$IMAGE"
