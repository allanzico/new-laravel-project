#!/bin/sh
set -eu
unset COMPOSE_PROJECT_NAME COMPOSE_FILE COMPOSE_ENV_FILES COMPOSE_PROFILES
# Exercise the distributed package away from its source checkout.
repo=$(CDPATH='' cd -P "$(dirname "$0")/../.." && pwd)
temp=$(mktemp -d "${TMPDIR:-/tmp}/starter-test.XXXXXXXX")
temp=$(cd "$temp" && pwd -P)
first="inventory-$$"
second="shop-$$"
ca="$HOME/.local/share/laravel-starter/local-ca.crt"
fail() { echo "FAIL $*" >&2; exit 1; }
cleanup() {
    for name in "$first" "$second"; do
        dir="$temp/$name"
        if [ -f "$dir/boilerplate.json" ]; then
            host=$name
            if [ "$name" = "$second" ]; then host="custom-$second"; fi
            (cd "$dir" && grep -Fxq "STARTER_HOST=$host.localhost" .env &&
                project=$(sed -n 's/^COMPOSE_PROJECT_NAME=//p' .env) &&
                printf '%s\n' "$project" | grep -Eq '^ls[a-f0-9]{12}$' &&
                make down &&
                docker compose --env-file .env -p "$project" -f compose.yaml down --volumes &&
                docker image rm "$project-app") || {
                echo "Cleanup required in $dir" >&2
                return 1
            }
        fi
    done
    rm -rf "$temp"
}
trap cleanup EXIT
trap 'exit 1' INT TERM HUP
mkdir -p "$temp/.agents/skills"
cp -R "$repo/skills/laravel-starter" "$temp/.agents/skills/"
launch="$temp/.agents/skills/laravel-starter/scripts/launch"
cd "$temp"
"$launch" doctor
create_sample() {
    dir=$temp/$1
    mkdir "$dir"
    request=$(printf '{"name":"%s","host":"%s.localhost"}' "$1" "$2")
    plan=$("$launch" review "$dir" "$request")
    [ -z "$(ls -A "$dir")" ] || fail 'review wrote to the target'
    approval=$(printf '%s' "$plan" | sed -n 's/.*"approval":"\([0-9a-f]*\)".*/\1/p')
    [ "${#approval}" -eq 64 ] || fail 'missing review'
    "$launch" create "$dir" "$request" "$approval"
    [ -s "$dir/boilerplate.json" ] && [ -s "$dir/.env" ] || fail 'missing project files'
    if (cd "$dir" && DOCKER_CONTEXT='' DOCKER_HOST=tcp://127.0.0.1:1 sh scripts/dev up) >"$temp/remote" 2>&1; then
        fail 'accepted a remote Docker context'
    fi
    grep -q 'Select a local Docker context' "$temp/remote" || fail 'unrecognized Docker context diagnosis'
    before=$(cksum "$dir/.env")
    if "$launch" create "$dir" "$request" "$approval" 2>/dev/null; then fail 'overwrote app'; fi
    [ "$before" = "$(cksum "$dir/.env")" ] || fail 'second attempt changed local secrets'
    # Test-only endpoints in the temporary application. Never ship these routes.
    cat >>"$dir/routes/web.php" <<'PHP'

Route::get('/starter-test/{user?}', function (?string $user = null) {
    $previous = session('user', 'guest');
    if ($user) session(['user'=>$user]);
    return implode('|', [getmypid(), $previous, DB::selectOne('SELECT current_database() AS name')->name]);
});
PHP
    (cd "$dir" && make reload)
}
get() {
    curl -fsS --noproxy '*' --cacert "$ca" --resolve "$1.localhost:443:127.0.0.1" \
        -c "$temp/$2.jar" -b "$temp/$2.jar" "https://$1.localhost/starter-test$3"
}
read_env() { sed -n "s/^$2=//p" "$temp/$1/.env"; }
create_sample "$first" "$first"
create_sample "$second" "custom-$second"
for key in APP_KEY SESSION_COOKIE DB_PASSWORD COMPOSE_PROJECT_NAME DB_DATABASE AWS_SECRET_ACCESS_KEY; do
    a=$(read_env "$first" "$key")
    b=$(read_env "$second" "$key")
    [ -n "$a" ] && [ -n "$b" ] && [ "$a" != "$b" ] || fail "shared $key"
done
for name in "$first" "$second"; do
    id=$(read_env "$name" COMPOSE_PROJECT_NAME)
    docker network inspect "${id}_private" --format '{{.Internal}}' | grep -q '^true$' || fail 'missing internal network'
    docker network inspect "$id-edge" --format '{{range .Containers}}{{println .Name}}{{end}}' |
        grep -Fxq laravel-starter-caddy || fail 'proxy missing from edge network'
done
db=$(read_env "$first" DB_DATABASE)
db2=$(read_env "$second" DB_DATABASE)
a=$(get "$first" alice /alice)
pid=${a%%|*}
[ "$a" = "$pid|guest|$db" ] || fail 'first session'
[ "$(get "$first" bob /bob)" = "$pid|guest|$db" ] || fail 'worker leaked first session'
[ "$(get "$first" alice '')" = "$pid|alice|$db" ] || fail 'lost first session'
[ "$(get "$first" bob '')" = "$pid|bob|$db" ] || fail 'lost second session'
b=$(get "custom-$second" carol /carol)
[ "$b" = "${b%%|*}|guest|$db2" ] || fail 'wrong database'
(cd "$temp/$first" && make reload)
sleep 1
[ "$(get "custom-$second" carol '')" = "${b%%|*}|carol|$db2" ] || fail 'reloaded unrelated project'
after=$(get "$first" alice '')
[ "$after" != "$pid|alice|$db" ] && [ "$after" = "${after%%|*}|alice|$db" ] || fail 'reload failed or lost session'
mkdir "$temp/conflict"
request=$(printf '{"name":"duplicate","host":"%s.localhost"}' "$first")
approval=$("$launch" review "$temp/conflict" "$request" | sed -n 's/.*"approval":"\([0-9a-f]*\)".*/\1/p')
volumes=$(docker volume ls -q | sort)
if "$launch" create "$temp/conflict" "$request" "$approval" >"$temp/error" 2>&1; then fail 'accepted collision'; fi
grep -q 'Hostname .* in use' "$temp/error" || fail 'unexpected collision error'
[ -z "$(ls -A "$temp/conflict")" ] && [ "$volumes" = "$(docker volume ls -q | sort)" ] || fail 'collision changed resources'
get "$first" alice '' | grep -Fq "|alice|$db" || fail 'route replaced'
echo 'PASS two projects, HTTPS, Mailpit, S3, Postgres, isolated workers, sessions and collision handling'
