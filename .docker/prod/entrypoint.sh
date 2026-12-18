#!/bin/sh
# Refuses to start with unsafe settings, renders the Nginx config, then starts the supervisor.
set -eu

fail() {
    echo "evently: $1" >&2
    exit 1
}

[ "${APP_ENV:-}" = "prod" ] || fail "APP_ENV must be prod"
[ "${APP_DEBUG:-}" = "0" ] || fail "APP_DEBUG must be 0"

secret="${APP_SECRET:-}"
[ "${#secret}" -ge 32 ] || fail "APP_SECRET must be set to at least 32 characters"

[ -n "${DATABASE_URL:-}" ] || fail "DATABASE_URL must be set (the committed .env value is for development only)"

port="${PORT:-10000}"
case "$port" in
    '' | *[!0-9]*) fail "PORT must be a number" ;;
esac

sed "s/__PORT__/${port}/g" /etc/evently/nginx.conf.template > /etc/nginx/nginx.conf
nginx -t

exec "$@"
