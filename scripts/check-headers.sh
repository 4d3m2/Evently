#!/usr/bin/env bash
# Checks the REAL HTTP stack (Nginx and PHP-FPM). PHPUnit cannot see Nginx, so this is a separate check.
# Usage: scripts/check-headers.sh [base-url]   (the containers must be running)
set -u

base="${1:-http://127.0.0.1:8080}"
failures=0

pass() { echo "ok:   $1"; }
fail() { echo "FAIL: $1"; failures=$((failures + 1)); }

# Symfony pages and Nginx-generated errors alike.
for path in / /login /this-does-not-exist /uploads/nope /nope.php; do
    if ! headers="$(curl -sI "$base$path")"; then
        fail "$path is unreachable"
        continue
    fi

    if grep -qi '^x-powered-by:' <<<"$headers"; then fail "$path exposes X-Powered-By"; else pass "$path has no X-Powered-By"; fi
    if grep -qiE '^server:.*[0-9]' <<<"$headers"; then fail "$path exposes a server version"; else pass "$path shows no server version"; fi
done

# Responses produced by Symfony must carry the application security headers.
for path in / /login /this-does-not-exist; do
    headers="$(curl -sI "$base$path")"
    if grep -qi '^x-debug-exception:' <<<"$headers"; then
        echo "skip: $path CSP (debug mode: Symfony drops the CSP on error pages)"
    elif grep -qi '^content-security-policy:' <<<"$headers"; then
        pass "$path has a CSP"
    else
        fail "$path has no CSP"
    fi
    if grep -qi '^x-content-type-options: nosniff' <<<"$headers"; then pass "$path has nosniff"; else fail "$path has no nosniff"; fi
done

# The body of an Nginx error page prints the version when server_tokens is on.
if curl -s "$base/uploads/nope" | grep -qi 'nginx/'; then fail "the Nginx error page shows the version"; else pass "the Nginx error page shows no version"; fi

# Static assets are served by Nginx itself, so Symfony never adds its headers to them.
asset="$(curl -s "$base/" | grep -oE '/assets/[^"]+\.(css|js)' | head -1)"
if [ -z "$asset" ]; then
    fail "no asset link found on the home page: the asset check would test nothing"
else
    asset_headers="$(curl -sI "$base$asset")"
    if grep -qi '^x-assets-dev:' <<<"$asset_headers"; then
        echo "skip: $asset nosniff (dev: the AssetMapper dev server bypasses every response listener)"
    elif grep -qi '^x-content-type-options: nosniff' <<<"$asset_headers"; then
        pass "$asset has nosniff"
    else
        fail "$asset has no nosniff"
    fi
fi

# Plain files from public/ are served by Nginx itself: right status, right type, nosniff.
check_static() {
    local path="$1" type="$2" h
    if ! h="$(curl -sI "$base$path")"; then
        fail "$path is unreachable"
        return
    fi
    if head -1 <<<"$h" | grep -q ' 200 '; then pass "$path answers 200"; else fail "$path does not answer 200"; fi
    if grep -qi "^content-type: $type" <<<"$h"; then pass "$path is served as $type"; else fail "$path has the wrong content type"; fi
    if grep -qi '^x-content-type-options: nosniff' <<<"$h"; then pass "$path has nosniff"; else fail "$path has no nosniff"; fi
}
check_static /robots.txt 'text/plain'
check_static /favicon.svg 'image/svg+xml'

# Sent twice (Symfony and Nginx both adding it) is noise.
count="$(curl -sI "$base/" | grep -ci '^x-content-type-options:')"
if [ "$count" -eq 1 ]; then pass "/ sends nosniff exactly once"; else fail "/ sends nosniff $count times"; fi

# Strict-Transport-Security belongs on HTTPS responses only, and only once (Render's edge adds none).
hsts_count="$(curl -sI "$base/" | grep -ci '^strict-transport-security:')"
case "$base" in
    https://*)
        if [ "$hsts_count" -eq 1 ]; then pass "/ sends HSTS exactly once"; else fail "/ sends HSTS $hsts_count times (expected 1)"; fi
        ;;
    *)
        if [ "$hsts_count" -eq 0 ]; then pass "/ sends no HSTS over plain HTTP"; else fail "/ sends HSTS over plain HTTP"; fi
        ;;
esac

if [ "$failures" -gt 0 ]; then
    echo "$failures check(s) failed."
    exit 1
fi
echo "All checks passed."
