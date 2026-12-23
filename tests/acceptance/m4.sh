#!/bin/sh
set -eu
unset COMPOSE_FILE COMPOSE_ENV_FILES COMPOSE_PROJECT_NAME COMPOSE_PROFILES
repo=$(CDPATH='' cd -P "$(dirname "$0")/../.." && pwd)
tmp=$(mktemp -d "${TMPDIR:-/tmp}/starter-m4.XXXXXXXX")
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
          make down >/dev/null 2>&1 || true
          docker compose --env-file .env -f compose.yaml -p "$id" down --volumes >/dev/null 2>&1 || true
          docker image rm "$id-app" >/dev/null 2>&1 || true)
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
req=$(printf '{"name":"starter-%s-m4","type":"web"}' "$$")
review=$("$launch" review "$dir" "$req")
approval=$(printf '%s' "$review" | sed -n 's/.*"approval":"\([0-9a-f]*\)".*/\1/p')
[ "${#approval}" = 64 ]
"$launch" create "$dir" "$req" "$approval"

(
    cd "$dir"
    git init -b main >/dev/null
    git config user.email "m4@example.test"
    git config user.name "M4 Live"
    git add -A
    git commit -m "first commit" >/dev/null
    commit1=$(git rev-parse HEAD)

    # First commit security build & scan at default HIGH/CRITICAL threshold.
    make security
    digest1=$(php -r 'echo json_decode(file_get_contents(".starter/release.json"), true)["digest"];')
    printf '%s' "$digest1" | grep -Eq '^sha256:[a-f0-9]{64}$'
    php -r '
      $r = json_decode(file_get_contents(".starter/release.json"), true);
      if ($r["commit"] !== $argv[1]) exit(1);
      if ($r["rehearsal"]["status"] !== "pending") exit(1);
      if ($r["checks"]["secrets_clean"] !== true) exit(1);
    ' "$commit1"

    # Confirm no .env secrets exist inside the built release image or compiled assets.
    app_key=$(sed -n 's/^APP_KEY=//p' .env)
    id=$(sed -n 's/^COMPOSE_PROJECT_NAME=//p' .env)
    ! docker run --rm --entrypoint sh "${id}-release:${commit1}" -c 'test -f .env || grep -rqF "$1" public/build 2>/dev/null' sh "$app_key"

    # Build a second commit and confirm commit1 still resolves to digest1.
    printf '\n// commit 2\n' >> routes/web.php
    git add -A
    git commit -m "second commit" >/dev/null
    commit2=$(git rev-parse HEAD)
    make security
    digest2=$(php -r 'echo json_decode(file_get_contents(".starter/release.json"), true)["digest"];')
    [ "$(docker inspect --format='{{.Id}}' "${id}-release:${commit1}")" = "$digest1" ]
    [ "$commit1" != "$commit2" ]
    printf 'PASS M4 release image built, scanned, verified secret-free, and retained immutable digest for commit1 (%s) and commit2 (%s)\n' "$digest1" "$digest2"
)
