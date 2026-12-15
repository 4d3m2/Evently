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

if [ "$failures" -gt 0 ]; then
    echo "$failures check(s) failed."
    exit 1
fi
echo "All checks passed."
