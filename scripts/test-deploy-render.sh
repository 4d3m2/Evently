#!/usr/bin/env bash
# Offline contract tests. All service calls and sleeps are replaced in a temporary directory.
set -euo pipefail
script="$PWD/scripts/deploy-render.sh"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
cd "$tmp"
mkdir scripts
cat > scripts/check-headers.sh <<'EOF'
[[ $1 == https://eventlyatsha256.onrender.com ]] || exit 1
echo "header check"
[[ ${BAD_HEADERS:-} != yes ]]
EOF

export GITHUB_SHA=1111111111111111111111111111111111111111 GITHUB_RUN_ID=45
export MAIN_SHA=$GITHUB_SHA BUILD_ID=$GITHUB_SHA-45-1
digest=$(printf '%064d' 1)
export IMAGE_REF="ghcr.io/4d3m2/evently@sha256:$digest"
export RENDER_DEPLOY_HOOK='https://api.render.com/deploy/srv-fake?key=offline-test-only'
export EXPECTED_URL="$RENDER_DEPLOY_HOOK&imgURL=ghcr.io%2F4d3m2%2Fevently%40sha256%3A$digest"

sleep() { :; }
curl() {
    [[ -z ${RENDER_DEPLOY_HOOK:-} && $* != *offline-test-only* ]] || return 1
    case "$*" in
        *'--request POST'*)
            echo post >> calls
            # Let real curl encode the supplied URL while disabling all network protocols.
            local url
            url=$(command curl "$@" --proto '=file' --write-out '%{url_effective}' || true)
            # curl 8.18 emits lowercase hex escapes and 8.24 emits uppercase.
            # Normalize only the escapes so the key and parameter names stay case-sensitive.
            url=${url//%2f/%2F}
            url=${url//%3a/%3A}
            [[ $url == "$EXPECTED_URL" ]] || return 1
            [[ ${STATUS:-} != timeout ]] || return 28
            echo "${STATUS:-200}"
            ;;
        *'/build.txt?'*)
            echo poll >> calls
            if [[ $* == *-1 || ${OLD_BUILD:-} == yes ]]; then echo old; else echo "$BUILD_ID"; fi
            ;;
        *onrender.com/events) echo "${EVENTS:-200}" ;;
        *onrender.com/|*onrender.com/login) echo 200 ;;
        *) return 1 ;;
    esac
}
export -f sleep curl

fail() { echo "FAIL: $1" >&2; exit 1; }

check() {
    local label=$1 expected=$2 posts=$3 result=0
    shift 3
    : > calls
    env "$@" bash "$script" > output 2>&1 || result=$?
    if grep -q 'offline-test-only' output; then fail "$label leaked the hook"; fi
    [[ $(grep -c '^post$' calls) == "$posts" ]] || fail "$label POST count"
    grep -Fq "$expected" output || fail "$label missing expected message"
    if [[ $expected == 'Verified live build' ]]; then
        [[ $result == 0 ]] || fail "$label exit status"
        [[ $(grep -c '^poll$' calls) == 2 ]] || fail "$label did not wait for the correct build"
        grep -q 'header check' output || fail "$label skipped header check"
    else
        [[ $result != 0 ]] || fail "$label unexpectedly succeeded"
    fi
    echo "ok: $label"
}

check 'started, then old build replaced' 'Verified live build' 1
check 'queued, then old build replaced' 'Verified live build' 1 STATUS=202
check 'stale approval' 'main has moved' 0 MAIN_SHA=2222222222222222222222222222222222222222
check 'different run' 'build does not match' 0 BUILD_ID="$GITHUB_SHA-46-1"
check 'mutable tag' 'invalid Evently image' 0 IMAGE_REF=ghcr.io/4d3m2/evently:latest
check 'wrong repository' 'invalid Evently image' 0 IMAGE_REF="ghcr.io/other/evently@sha256:$digest"
check 'malformed digest' 'invalid Evently image' 0 IMAGE_REF="$IMAGE_REF-extra"
check 'missing hook' 'missing or invalid Render hook' 0 RENDER_DEPLOY_HOOK=
check 'wrong host' 'missing or invalid Render hook' 0 RENDER_DEPLOY_HOOK="${RENDER_DEPLOY_HOOK/render.com/example.invalid}"
check 'rejected' 'HTTP 400' 1 STATUS=400
check 'ambiguous timeout without retry' 'hook outcome unknown' 1 STATUS=timeout
check 'old build timeout' 'never appeared' 1 OLD_BUILD=yes
check 'unhealthy application' '/events answered 502' 1 EVENTS=502
check 'bad headers' 'header check' 1 BAD_HEADERS=yes
