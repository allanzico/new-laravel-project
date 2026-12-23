#!/bin/sh
set -eu
unset COMPOSE_FILE COMPOSE_ENV_FILES COMPOSE_PROJECT_NAME COMPOSE_PROFILES
repo=$(CDPATH='' cd -P "$(dirname "$0")/../.." && pwd)
tmp=$(mktemp -d "${TMPDIR:-/tmp}/starter-m5.XXXXXXXX")
tmp=$(cd "$tmp" && pwd -P)
cp -R "$repo/skills/laravel-starter" "$tmp/skill"
launch=$tmp/skill/scripts/launch
export STARTER_STATE_DIR="$tmp/state"
mkdir -p "$STARTER_STATE_DIR"

cleanup() {
    dir="$tmp/web"
    if [ -f "$dir/boilerplate.json" ]; then
        (cd "$dir" &&
          id=$(sed -n 's/^COMPOSE_PROJECT_NAME=//p' .env) &&
          make preview-down >/dev/null 2>&1 || true
          make down >/dev/null 2>&1 || true
          docker compose --env-file .env -f compose.yaml -p "$id" down --volumes >/dev/null 2>&1 || true
          docker image rm "$id-app" "${id}-release:local" >/dev/null 2>&1 || true)
    fi
    for img in $(docker images --format '{{.Repository}}:{{.Tag}}' | grep -E '^ls[a-f0-9]{12}-release:' || true); do
        docker image rm "$img" >/dev/null 2>&1 || true
    done
    rm -rf "$tmp"
}
trap cleanup EXIT
trap 'exit 1' INT TERM HUP

"$launch" doctor
dir="$tmp/web"
mkdir "$dir"
req=$(printf '{"name":"starter-%s-m5","type":"web"}' "$$")
review=$("$launch" review "$dir" "$req")
approval=$(printf '%s' "$review" | sed -n 's/.*"approval":"\([0-9a-f]*\)".*/\1/p')
[ "${#approval}" = 64 ]
"$launch" create "$dir" "$req" "$approval"

(
    cd "$dir"
    git init -b main >/dev/null
    git config user.email "m5@example.test"
    git config user.name "M5 Live"
    git add -A
    git commit -m "m5 baseline" >/dev/null
    commit=$(git rev-parse HEAD)

    # 1. Build and scan release image (M4).
    make security

    # 2. Exact preview with RELEASE=<commit> alongside running dev stack.
    make preview RELEASE="$commit"
    dev_host=$(sed -n 's/^STARTER_HOST=//p' .env)
    ca="$HOME/.local/share/laravel-starter/local-ca.crt"
    curl --noproxy '*' --max-time 4 --resolve "$dev_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$dev_host/up" >/dev/null
    make preview-down
    # Local dev continues independently after preview stops.
    curl --noproxy '*' --max-time 4 --resolve "$dev_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$dev_host/up" >/dev/null

    # 3. Full blue-green deployment and rollback rehearsals (0 failed HTTP requests).
    sh scripts/release/rehearse.sh all
    php -r '
      $r = json_decode(file_get_contents(".starter/release.json"), true);
      if (($r["rehearsal"]["status"] ?? "") !== "passed") exit(1);
      if (($r["rehearsal"]["deployment_test"]["failed_requests"] ?? 1) !== 0) exit(1);
      if (($r["rehearsal"]["rollback_test"]["failed_requests"] ?? 1) !== 0) exit(1);
    '
    echo "PASS M5 live exact preview, deployment rehearsal, rollback rehearsal, and bound release record"
)
