#!/bin/sh
set -eu
unset COMPOSE_FILE COMPOSE_ENV_FILES COMPOSE_PROJECT_NAME COMPOSE_PROFILES
repo=$(CDPATH='' cd -P "$(dirname "$0")/../.." && pwd)
tmp=$(mktemp -d "${TMPDIR:-/tmp}/starter-m2.XXXXXXXX")
tmp=$(cd "$tmp" && pwd -P)
cp -R "$repo/skills/laravel-starter" "$tmp/skill"
launch=$tmp/skill/scripts/launch
cleanup() {
    for type in web api combined; do
        dir="$tmp/$type"
        if [ -f "$dir/boilerplate.json" ]; then
            (cd "$dir" && grep -Fxq "STARTER_HOST=starter-$$-$type.localhost" .env &&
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
case "${TYPE:-all}" in
    all) types='web api combined' ;;
    api|web|combined) types=$TYPE ;;
    *) echo 'Select web, api or combined.' >&2; exit 1 ;;
esac
"$launch" doctor
for type in $types; do
    echo "Generating $type"
    dir="$tmp/$type"
    mkdir "$dir"
    request=$(printf '{"name":"starter-%s-%s","type":"%s"}' "$$" "$type" "$type")
    review=$("$launch" review "$dir" "$request")
    approval=$(printf '%s' "$review" | sed -n 's/.*"approval":"\([0-9a-f]*\)".*/\1/p')
    [ "${#approval}" = 64 ]
    "$launch" create "$dir" "$request" "$approval"
    (
        cd "$dir"
        if [ "$type" = api ]; then
            test ! -e package.json && test ! -d resources/js && test ! -e node_modules || exit 1
        fi
        make quality
        make test
        make test-integration
        make schedule-run
        make schedule-status
        if [ "$type" != web ]; then make test-api; fi
        if [ "$type" != api ]; then make test-browser; fi
        echo "PASS untouched $type project"
    )
done
