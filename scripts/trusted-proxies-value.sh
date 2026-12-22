#!/usr/bin/env bash
# Prints the value for SYMFONY_TRUSTED_PROXIES when the site runs on Render behind Cloudflare: the
# private ranges plus Cloudflare's published ranges (https://www.cloudflare.com/ips/).
# Without the Cloudflare ranges Symfony takes a Cloudflare edge address for the visitor, so every visitor
# of one edge would share the same rate-limit bucket. Run it again when Cloudflare changes its list.
# Only the value goes to stdout. Usage: scripts/trusted-proxies-value.sh | wl-copy
set -euo pipefail

fail() {
    echo "trusted-proxies-value: $1" >&2
    exit 1
}

v4=$(curl -fsS --max-time 20 https://www.cloudflare.com/ips-v4) || fail "could not download the IPv4 list"
v6=$(curl -fsS --max-time 20 https://www.cloudflare.com/ips-v6) || fail "could not download the IPv6 list"
lists=$(printf '%s\n%s\n' "$v4" "$v6")

# Every non-empty line must be a range. An error page would otherwise be filtered down silently.
lines=$(grep -c . <<<"$lists" || true)
ranges=$(grep -E '^[0-9a-f:.]+/[0-9]+$' <<<"$lists" || true)
matched=$(grep -c . <<<"$ranges" || true)
[ "$lines" = "$matched" ] || fail "the download holds lines that are not address ranges"
[ "$matched" -ge 10 ] || fail "only $matched ranges downloaded, expected more"

echo "$matched Cloudflare ranges" >&2
echo "127.0.0.0/8,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16,$(paste -sd, - <<<"$ranges")"
