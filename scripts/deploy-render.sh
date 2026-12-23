#!/usr/bin/env bash
# Called only by the approved production job. Never trace or log the hook.
set +x
set -euo pipefail

fail() { echo "Deployment: $1" >&2; exit 1; }

hook=${RENDER_DEPLOY_HOOK:-}
unset RENDER_DEPLOY_HOOK
base=https://eventlyatsha256.onrender.com

[[ $GITHUB_SHA =~ ^[a-f0-9]{40}$ && $MAIN_SHA == "$GITHUB_SHA" ]] || fail "main has moved or could not be verified"
[[ $BUILD_ID =~ ^[a-f0-9]{40}-[0-9]+-[0-9]+$ && $BUILD_ID == "$GITHUB_SHA-$GITHUB_RUN_ID-"* ]] || fail "build does not match this run"
[[ $IMAGE_REF =~ ^ghcr\.io/4d3m2/evently@sha256:[a-f0-9]{64}$ ]] || fail "invalid Evently image digest"
[[ $hook =~ ^https://api\.render\.com/deploy/srv-[a-zA-Z0-9-]+\?key=[a-zA-Z0-9._~-]+$ ]] || fail "missing or invalid Render hook"

# Send the secret through stdin. Suppress the response body and curl diagnostics.
# A network timeout can occur AFTER Render accepted the request. Never retry the POST.
status=$(printf 'url = "%s"\n' "$hook" |
    curl -q -s --config - --max-time 30 --request POST --url-query "imgURL=$IMAGE_REF" \
        --output /dev/null --write-out '%{http_code}') || fail "hook outcome unknown, inspect Render before retrying"
unset hook
case "$status" in
    200) echo "Render started the deploy." ;;
    202) echo "Render queued the deploy." ;;
    *) fail "Render rejected the request (HTTP $status)" ;;
esac

# The previous release can keep answering 200 during a rollout.
deadline=$((SECONDS + 600))
for attempt in {1..60}; do
    if live=$(curl -fs --max-time 15 -H 'Cache-Control: no-cache' "$base/build.txt?check=$BUILD_ID-$attempt") &&
        [[ $live == "$BUILD_ID" ]]; then
        break
    fi
    (( SECONDS < deadline && attempt < 60 )) || fail "expected build never appeared, inspect Render"
    sleep 10
done

for route in / /login /events; do
    code=$(curl -sS --max-time 30 -o /dev/null -w '%{http_code}' "$base$route")
    [[ $code == 200 ]] || fail "$route answered $code"
done
timeout 120 bash scripts/check-headers.sh "$base"
echo "Verified live build $BUILD_ID"
