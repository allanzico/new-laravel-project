#!/bin/sh
set -eu
unset COMPOSE_FILE COMPOSE_ENV_FILES COMPOSE_PROJECT_NAME COMPOSE_PROFILES
repo=$(CDPATH='' cd -P "$(dirname "$0")/../.." && pwd)
tmp=$(mktemp -d "${TMPDIR:-/tmp}/starter-m3.XXXXXXXX")
tmp=$(cd "$tmp" && pwd -P)
cp -R "$repo/skills/laravel-starter" "$tmp/skill"
launch=$tmp/skill/scripts/launch
export STARTER_STATE_DIR="$tmp/state"
mkdir -p "$STARTER_STATE_DIR"

cleanup() {
    for name in api-from-preset web-to-combined; do
        dir="$tmp/$name"
        if [ -f "$dir/boilerplate.json" ]; then
            (cd "$dir" &&
              id=$(sed -n 's/^COMPOSE_PROJECT_NAME=//p' .env) &&
              printf '%s\n' "$id" | grep -Eq '^ls[a-f0-9]{12}$' &&
              make down && docker compose --env-file .env -f compose.yaml -p "$id" down --volumes &&
              docker image rm "$id-app") || { echo "Check test cleanup at $dir" >&2; return 1; }
        fi
    done
    rm -rf "$tmp"
}
trap cleanup EXIT
trap 'exit 1' INT TERM HUP

"$launch" doctor

# 1. Preset workflow: "Use my usual stack, but make this API only"
"$launch" preset save usual '{"language":"php","type":"web","server":"swoole","database":"pgsql"}' >/dev/null
api_dir="$tmp/api-from-preset"
mkdir "$api_dir"
api_req=$(printf '{"name":"starter-%s-preset-api","preset":"usual","type":"api"}' "$$")
api_review=$("$launch" review "$api_dir" "$api_req")
api_approval=$(printf '%s' "$api_review" | sed -n 's/.*"approval":"\([0-9a-f]*\)".*/\1/p')
[ "${#api_approval}" = 64 ]
"$launch" create "$api_dir" "$api_req" "$api_approval"
(
    cd "$api_dir"
    test ! -e package.json && test ! -d resources/js
    make quality
    make test
    make test-api
    echo "PASS M3 preset API-only live project"
)

# 2. Edited web project -> "Show my setup" -> "Add an API" on review branch -> verify both interfaces -> repeat empty preview
web_dir="$tmp/web-to-combined"
mkdir "$web_dir"
web_req=$(printf '{"name":"starter-%s-evolve","type":"web"}' "$$")
web_review=$("$launch" review "$web_dir" "$web_req")
web_approval=$(printf '%s' "$web_review" | sed -n 's/.*"approval":"\([0-9a-f]*\)".*/\1/p')
[ "${#web_approval}" = 64 ]
"$launch" create "$web_dir" "$web_req" "$web_approval"
(
    cd "$web_dir"
    git init -b main
    git config user.email "m3@example.test"
    git config user.name "M3 Live"
    git add -A
    git commit -m "initial web starter" >/dev/null

    # Developer edits web routes and User model before adding API.
    printf '\nRoute::get("/health-note", fn () => "kept");\n' >> routes/web.php
    php -r '
        $u = file_get_contents("app/Models/User.php");
        $u = str_replace("    /** @return", "    public function note(): string { return \"kept\"; }\n\n    /** @return", $u);
        file_put_contents("app/Models/User.php", $u);
    '
    git add -A
    git commit -m "developer edits" >/dev/null
)

# Switch to a clean isolated assistant state (no presets, no drafts) to inspect and add API.
clean_state="$tmp/clean-assistant-state"
mkdir -p "$clean_state"
inspect_json=$(STARTER_STATE_DIR="$clean_state" "$launch" inspect "$web_dir")
printf '%s' "$inspect_json" | grep -q '"type":"web"'

preview_json=$(STARTER_STATE_DIR="$clean_state" "$launch" change-preview "$web_dir" '{"feature":"api"}')
change_approval=$(printf '%s' "$preview_json" | sed -n 's/.*"approval":"\([0-9a-f]*\)".*/\1/p')
[ "${#change_approval}" = 64 ]
# Preview must leave git status completely clean (cancel simulation).
test -z "$(git -C "$web_dir" status --porcelain)"

STARTER_STATE_DIR="$clean_state" "$launch" change-apply "$web_dir" '{"feature":"api"}' "$change_approval"
(
    cd "$web_dir"
    test "$(git symbolic-ref --short HEAD)" = "starter/add-api"
    grep -q 'health-note' routes/web.php
    grep -q 'HasApiTokens' app/Models/User.php
    grep -q 'public function note' app/Models/User.php
    grep -Eq '"type":[[:space:]]*"combined"' boilerplate.json
    echo "PASS M3 Add an API applied and verified on review branch"
)

repeat_json=$(STARTER_STATE_DIR="$clean_state" "$launch" change-preview "$web_dir" '{"feature":"api"}')
printf '%s' "$repeat_json" | grep -q '"has_changes":false'
what_changed=$(STARTER_STATE_DIR="$clean_state" "$launch" what-changed "$web_dir")
printf '%s' "$what_changed" | grep -q '"action":"add-api"'
echo "PASS M3 repeated preview empty and What changed recorded"
