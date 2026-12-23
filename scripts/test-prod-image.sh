#!/usr/bin/env bash
# Smoke test of the production image. Usage: scripts/test-prod-image.sh [image] [expected-build-id]
# Needs Docker. Uses throwaway credentials and removes its own network and containers.
set -euo pipefail

image="${1:-evently:prod-test}"
suffix="$$"
network="evently-imgtest-$suffix"
db="evently-imgtest-db-$suffix"
app="evently-imgtest-app-$suffix"
port=18081
base="http://127.0.0.1:$port"
secret="$(openssl rand -hex 32)"

cleanup() {
    local status=$?
    if [ "$status" -ne 0 ]; then
        echo "--- last application log lines" >&2
        docker logs "$app" 2>&1 | tail -n 40 >&2 || true
    fi
    docker rm -f "$app" "$db" >/dev/null 2>&1 || true
    docker network rm "$network" >/dev/null 2>&1 || true
}
trap cleanup EXIT

ok() { echo "ok:   $1"; }
fail() {
    echo "FAIL: $1" >&2
    exit 1
}

expect_refusal() {
    local expected="$1"
    shift
    local output status=0
    output=$(timeout 60 docker run --name "evently-imgtest-refusal-$suffix" "$@" "$image" 2>&1) || status=$?
    docker rm -f "evently-imgtest-refusal-$suffix" >/dev/null 2>&1 || true
    [ "$status" -eq 1 ] || fail "'$expected': exit status was $status, expected 1"
    echo "$output" | grep -q "$expected" || fail "message '$expected' not found in: $output"
    ok "refuses to start: $expected"
}

# 1. The container must refuse unsafe settings
expect_refusal 'APP_ENV must be prod' -e APP_ENV=dev -e APP_SECRET="$secret" -e DATABASE_URL=x
expect_refusal 'APP_DEBUG must be 0' -e APP_DEBUG=1 -e APP_SECRET="$secret" -e DATABASE_URL=x
expect_refusal 'APP_SECRET must be set' -e DATABASE_URL=x
expect_refusal 'APP_SECRET must be set' -e APP_SECRET=short -e DATABASE_URL=x
expect_refusal 'APP_SECRET must be set' -e APP_SECRET=0123456789abcdef0123456789abcde -e DATABASE_URL=x
expect_refusal 'DATABASE_URL must be set' -e APP_SECRET="$secret"
expect_refusal 'PORT must be a number' -e PORT=abc -e APP_SECRET="$secret" -e DATABASE_URL=x

# 2. What is (and is not) inside the image
docker run --rm --entrypoint sh "$image" -c 'test ! -d /app/tests && test ! -e /app/vendor/bin/phpunit && test -f /app/public/assets/manifest.json' \
    || fail "the image contains tests or PHPUnit, or the compiled asset manifest is missing"
ok "no tests, no PHPUnit, asset manifest present"

ini=$(docker run --rm --entrypoint php "$image" -r 'echo ini_get("display_errors"), "|", ini_get("expose_php"), "|", ini_get("opcache.validate_timestamps");')
[ "$ini" = "|0|0" ] || fail "unexpected PHP settings (display_errors|expose_php|validate_timestamps): $ini"
ok "PHP settings: errors hidden, expose_php off, opcache timestamps off"

# 3. A real database and the migrations
docker network create "$network" >/dev/null
docker run -d --name "$db" --network "$network" \
    -e POSTGRES_DB=evently -e POSTGRES_USER=evently -e POSTGRES_PASSWORD=evently_ci \
    postgres:17-alpine >/dev/null
database_url="postgresql://evently:evently_ci@$db:5432/evently?serverVersion=17&charset=utf8"

# pg_isready can answer during the image's own init phase, so the migration itself is retried.
migrated=no
for _ in $(seq 1 15); do
    if docker run --rm --network "$network" -e APP_SECRET="$secret" -e DATABASE_URL="$database_url" \
        --entrypoint php "$image" bin/console doctrine:migrations:migrate --no-interaction >/dev/null 2>&1; then
        migrated=yes
        break
    fi
    sleep 2
done
[ "$migrated" = yes ] || fail "migrations did not run against PostgreSQL"
ok "migrations ran"

docker run --rm --network "$network" -e APP_SECRET="$secret" -e DATABASE_URL="$database_url" \
    --entrypoint php "$image" bin/console doctrine:schema:validate >/dev/null \
    || fail "doctrine:schema:validate failed"
ok "schema matches the mapping"

# 4. The running container
docker run -d --name "$app" --network "$network" -p "127.0.0.1:$port:10000" \
    -e APP_SECRET="$secret" -e DATABASE_URL="$database_url" -e SYMFONY_TRUSTED_PROXIES=none "$image" >/dev/null

up=no
for _ in $(seq 1 60); do
    if curl -sf --max-time 2 -o /dev/null "$base/"; then
        up=yes
        break
    fi
    sleep 0.5
done
[ "$up" = yes ] || fail "the container did not answer on / within 30 seconds"
ok "the container answers"

if [ -n "${2:-}" ]; then
    build=$(curl -fsS --max-time 10 "$base/build.txt")
    [ "$build" = "$2" ] || fail "unexpected build identifier"
    headers=$(curl -fsSI --max-time 10 "$base/build.txt")
    grep -qi '^cache-control: no-store' <<<"$headers" || fail "build identifier may be cached"
    ok "the expected build identifier is served with no-store"
fi

docker exec "$app" ps -o user,args | grep -q '^app .*php-fpm: pool www' || fail "PHP workers do not run as user app"
ok "PHP workers run as user app"

for path in / /login /events; do
    code=$(curl -s --max-time 10 -o /dev/null -w '%{http_code}' "$base$path")
    [ "$code" = 200 ] || fail "$path answered $code instead of 200"
    ok "$path answers 200"
done

if curl -sI --max-time 10 "$base/" | grep -qi '^x-robots-tag'; then
    fail "/ sends X-Robots-Tag (production must not block indexing)"
fi
ok "/ sends no X-Robots-Tag"

# 5b. Access log: the path only, no query string and no visitor address. A request that carries the
# header X-Evently-Probe also logs what the platform's proxy forwarded, so that can be checked on a real deployment.
marker="zz$(openssl rand -hex 6)"
curl -s -o /dev/null --max-time 10 -H "X-Forwarded-For: 203.0.113.77" "$base/login?probe=$marker-query"
curl -s -o /dev/null --max-time 10 -H "X-Evently-Probe: 1" -H "X-Forwarded-For: 203.0.113.88" "$base/login?probe=$marker-probe"
sleep 1
logs=$(docker logs "$app" 2>&1)
nginx_lines=$(grep -v '^{' <<<"$logs" | grep '"GET ' || true)

grep -q '/login' <<<"$nginx_lines" || fail "the access log has no line for /login, so this check could not run"
if grep -q "$marker" <<<"$nginx_lines"; then
    fail "a query string reached the Nginx access log"
fi
ok "the access log shows the path and never the query string"
if grep -q '203.0.113.77' <<<"$nginx_lines"; then
    fail "a forwarded visitor address reached the normal access log"
fi
ok "the normal access log holds no visitor address"
grep -q 'PROBE.*xff="203.0.113.88"' <<<"$nginx_lines" || fail "a probe request did not log the forwarded address"
ok "a probe request logs what the proxy forwarded"

# 5c. Application log: no query strings, no typed login names and no routine request lines, while the
# audit trail and uncaught exceptions stay. The presence checks come first, so an empty log cannot pass.
marker="zz$(openssl rand -hex 6)"
jar=$(mktemp)
token=$(curl -s --max-time 10 -c "$jar" "$base/login" | grep -oE '<input[^>]*name="_csrf_token"[^>]*>' | grep -oE 'value="[^"]+"' | head -n 1 | sed -E 's/value="(.*)"/\1/')
[ -n "$token" ] || fail "no CSRF token on the login form, so the login check could not run"
curl -s -o /dev/null --max-time 10 -b "$jar" -c "$jar" -X POST \
    --data-urlencode "_username=$marker-user@example.com" --data-urlencode "_password=wrong-$marker-pw" \
    --data-urlencode "_csrf_token=$token" "$base/login"
curl -s -o /dev/null --max-time 10 "$base/no-such-page?probe=$marker-404"
curl -s -o /dev/null --max-time 10 "$base/events?probe=$marker-events"
rm -f "$jar"
sleep 1
json_lines=$(docker logs "$app" 2>&1 | grep '^{' || true)

grep -q '"message":"Authenticator failed' <<<"$json_lines" || fail "the failed login was not logged (the audit trail is gone)"
ok "a failed login is still logged"
grep -q '"level_name":"ERROR","channel":"request"' <<<"$json_lines" || fail "an uncaught exception was not logged"
ok "an uncaught exception is still logged"
if grep -q "$marker" <<<"$json_lines"; then
    fail "a query string or a typed login name reached the application log"
fi
ok "the application log holds no query string and no typed login name"
if grep -q '"message":"Matched route' <<<"$json_lines"; then
    fail "routine request lines still reach the application log"
fi
ok "routine request lines are not logged"
if grep -q '"level_name":"INFO","channel":"php"' <<<"$json_lines"; then
    fail "PHP deprecation notices still reach the application log"
fi
ok "PHP deprecation notices are not logged"

# 5a. Demo posters. They exist only while the demo data is baked into the image.
poster=$(docker exec "$app" sh -c 'ls /app/public/uploads/posters 2>/dev/null | head -n 1')
if [ -z "$poster" ]; then
    echo "skip: no demo posters in this image"
else
    bad=$(docker exec "$app" sh -c 'ls /app/public/uploads/posters | grep -Evc "^[0-9a-f]{32}\.(jpg|png|webp)$"' || true)
    [ "$bad" = 0 ] || fail "$bad file(s) in the poster directory do not match the upload name rule"
    ok "every baked poster has a name Nginx will serve"

    headers=$(curl -sI --max-time 10 "$base/uploads/posters/$poster")
    echo "$headers" | head -n 1 | grep -q ' 200' || fail "/uploads/posters/$poster did not answer 200"
    echo "$headers" | grep -qi '^content-type: image/png' || fail "/uploads/posters/$poster is not served as image/png"
    echo "$headers" | grep -qi '^x-content-type-options: nosniff' || fail "/uploads/posters/$poster has no nosniff"
    ok "a baked poster is served as image/png with nosniff"
fi

# 5. The same header checks as the development stack, against the production image
bash scripts/check-headers.sh "$base"

echo "All image checks passed."
