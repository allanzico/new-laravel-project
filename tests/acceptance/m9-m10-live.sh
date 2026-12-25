#!/bin/sh
set -eu
root=$(CDPATH='' cd -P "$(dirname "$0")/../.." && pwd)
skill=$root/skills/laravel-starter
launch=$skill/scripts/launch
variant=${1:-all}
work=$(mktemp -d "${TMPDIR:-/tmp}/starter-matrix.XXXXXXXX")
ca=${HOME:-/tmp}/.local/share/laravel-starter/local-ca.crt

cleanup() {
    for d in "$work"/*; do
        [ -d "$d" ] && [ -f "$d/Makefile" ] && (cd "$d" && make down >/dev/null 2>&1 || true)
    done
    rm -rf "$work"
}
trap cleanup EXIT
trap 'exit 1' INT TERM HUP

run_case() {
    name=$1
    req=$2
    target="$work/$name"
    echo "=== LIVE MATRIX CASE: $name ($req) ==="
    rev=$("$launch" review "$target" "$req")
    approval=$(printf '%s\n' "$rev" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["approval"];')
    "$launch" create "$target" "$req" "$approval"
    (
        cd "$target"
        make quality
        make test
        make test-integration
        if [ -f scripts/test-api.php ]; then make test-api; fi
        if [ -f scripts/test-reverb.php ]; then make test-reverb; fi
        make down
    )
    echo "PASS LIVE MATRIX: $name"
}

case "$variant" in
    reverb)
        run_case mx-reverb '{"name":"mx-reverb","type":"web","notifications":"live-inbox","draft_mode":"never"}'
        ;;
    add-reverb)
        target="$work/mx-addrev"
        req='{"name":"mx-addrev","type":"web","draft_mode":"never"}'
        rev=$("$launch" review "$target" "$req")
        approval=$(printf '%s\n' "$rev" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["approval"];')
        "$launch" create "$target" "$req" "$approval"
        prev=$("$launch" change-preview "$target" '{"feature":"reverb"}')
        capproval=$(printf '%s\n' "$prev" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["approval"];')
        "$launch" change-apply "$target" '{"feature":"reverb"}' "$capproval"
        (cd "$target" && make down)
        echo "PASS LIVE MATRIX: add-reverb"
        ;;
    frankenphp)
        run_case mx-frankenphp '{"name":"mx-frankenphp","type":"api","server":"frankenphp","database":"pgsql","draft_mode":"never"}'
        ;;
    mysql)
        run_case mx-mysql '{"name":"mx-mysql","type":"api","server":"swoole","database":"mysql","draft_mode":"never"}'
        ;;
    mongodb)
        run_case mx-mongodb '{"name":"mx-mongodb","type":"api","server":"swoole","database":"mongodb","draft_mode":"never"}'
        ;;
    go)
        run_case mx-go '{"name":"mx-go","language":"go","draft_mode":"never"}'
        ;;
    rust)
        run_case mx-rust '{"name":"mx-rust","language":"rust","draft_mode":"never"}'
        ;;
    all)
        for c in reverb add-reverb frankenphp mysql mongodb go rust; do
            sh "$0" "$c"
        done
        ;;
    *)
        echo "Unknown variant '$variant'" >&2
        exit 1
        ;;
esac
