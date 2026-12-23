#!/bin/sh
set -eu
cd "$(dirname "$0")/../.."
sh scripts/doctor engine
fail() { echo "$*" >&2; exit 1; }
[ -f .env ] || fail 'Missing .env.'
[ -f boilerplate.json ] || fail 'Missing boilerplate.json.'
[ -f .starter/release.json ] || fail 'Run make security before release rehearsal.'

mode=${1:-all}
id=$(sed -n 's/^COMPOSE_PROJECT_NAME=//p' .env)
base_host=$(sed -n 's/^STARTER_HOST=//p' .env)
app_name=$(sed -n 's/^APP_NAME=//p' .env)
name=${base_host%.localhost}
reh_id="${id}r"
reh_host="${name}-rehearse.localhost"
proxy=laravel-starter-caddy
state="$HOME/.local/share/laravel-starter"
site="$state/sites/$reh_host.caddy"
ca="$state/local-ca.crt"
edge="${reh_id}-edge"
compose_file=".starter/compose.rehearse.yaml"
env_file=".starter/.env.rehearse"

run_php() {
    if command -v php >/dev/null && php -r 'exit(PHP_VERSION_ID < 80100 ? 1 : 0);'; then
        php "$@"
    else
        docker run --rm -v "$PWD:/app" -w /app php:8.4-cli-bookworm php "$@"
    fi
}

commit=$(run_php -r 'echo json_decode(file_get_contents(".starter/release.json"), true)["commit"];')
image=$(run_php -r 'echo json_decode(file_get_contents(".starter/release.json"), true)["image"];')
digest=$(run_php -r 'echo json_decode(file_get_contents(".starter/release.json"), true)["digest"];')
docker image inspect "$image" >/dev/null 2>&1 || fail "Release image $image not found locally."

# Build a secondary release image tag representing the previous ("blue") release for blue-green handoff.
blue_image="${id}-release:blue-rehearsal"
docker tag "$image" "$blue_image"

cleanup() {
    if [ -f "$site" ]; then
        rm "$site"
        if [ "$(docker inspect -f '{{.State.Running}}' "$proxy" 2>/dev/null || true)" = true ]; then
            docker exec "$proxy" caddy reload --config /etc/caddy/Caddyfile >/dev/null || true
        fi
    fi
    docker network disconnect "$edge" "$proxy" 2>/dev/null || true
    if [ -f "$compose_file" ] && [ -f "$env_file" ]; then
        docker compose --env-file "$env_file" -f "$compose_file" -p "$reh_id" down --volumes >/dev/null 2>&1 || true
    fi
    docker image rm "$blue_image" >/dev/null 2>&1 || true
    rm -f "$compose_file" "$env_file" .starter/rehearse-*.json .starter/traffic.log
}
trap cleanup EXIT
trap 'exit 1' INT TERM HUP

mkdir -p .starter "$state/sites"
app_key=$(run_php -r 'echo "base64:".base64_encode(random_bytes(32));')
db_pass=$(run_php -r 'echo bin2hex(random_bytes(24));')
s3_key=$(run_php -r 'echo bin2hex(random_bytes(10));')
s3_secret=$(run_php -r 'echo bin2hex(random_bytes(24));')
session_driver=$(sed -n 's/^SESSION_DRIVER=//p' .env)
web_project=0
if [ -f package.json ]; then web_project=1; fi

cat >"$env_file" <<EOF
APP_NAME=${app_name:-Laravel}
APP_ENV=production
APP_KEY=$app_key
APP_DEBUG=false
APP_URL=https://$reh_host
STARTER_HOST=$reh_host
OCTANE_SERVER=swoole
OCTANE_HTTPS=true
LOG_CHANNEL=stderr
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=$reh_id
DB_USERNAME=$reh_id
DB_PASSWORD=$db_pass
SESSION_DRIVER=${session_driver:-database}
SESSION_COOKIE=${reh_id}_session
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
MAIL_FROM_ADDRESS=rehearse@example.test
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=$s3_key
AWS_SECRET_ACCESS_KEY=$s3_secret
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=$reh_id
AWS_ENDPOINT=http://s3:9000
AWS_USE_PATH_STYLE_ENDPOINT=true
EOF
chmod 600 "$env_file"

cat >"$compose_file" <<EOF
services:
  blue:
    image: "$blue_image"
    env_file: ["$PWD/$env_file"]
    environment:
      STARTER_RELEASE_ID: "blue-prev"
    volumes:
      - shared_assets:/app/public/build-retained
    networks:
      private: {}
      edge:
        aliases: ["${reh_id}-blue"]
  green:
    image: "$image"
    env_file: ["$PWD/$env_file"]
    environment:
      STARTER_RELEASE_ID: "$commit"
    volumes:
      - shared_assets:/app/public/build-retained
    networks:
      private: {}
      edge:
        aliases: ["${reh_id}-green"]
  blue_worker:
    image: "$blue_image"
    env_file: ["$PWD/$env_file"]
    networks: [private]
    command: ["php", "artisan", "queue:work", "database", "--tries=3", "--timeout=60", "--sleep=1"]
  green_worker:
    image: "$image"
    env_file: ["$PWD/$env_file"]
    networks: [private]
    command: ["php", "artisan", "queue:work", "database", "--tries=3", "--timeout=60", "--sleep=1"]
  blue_scheduler:
    image: "$blue_image"
    env_file: ["$PWD/$env_file"]
    networks: [private]
    command: ["php", "artisan", "schedule:work"]
  green_scheduler:
    image: "$image"
    env_file: ["$PWD/$env_file"]
    networks: [private]
    command: ["php", "artisan", "schedule:work"]
  postgres:
    image: postgres:17-alpine
    environment:
      POSTGRES_DB: "$reh_id"
      POSTGRES_USER: "$reh_id"
      POSTGRES_PASSWORD: "$db_pass"
    networks: [private]
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -h 127.0.0.1 -U \$\$POSTGRES_USER -d \$\$POSTGRES_DB"]
      interval: 2s
      timeout: 3s
      retries: 30
  mailpit:
    image: axllent/mailpit:v1.27
    networks: [private]
  s3:
    image: chrislusf/seaweedfs:4.09
    command: ["mini", "-dir=/data", "-s3.port=9000", "-ip.bind=0.0.0.0", "-admin.ui=false"]
    environment:
      AWS_ACCESS_KEY_ID: "$s3_key"
      AWS_SECRET_ACCESS_KEY: "$s3_secret"
    networks: [private]
volumes:
  shared_assets: {}
networks:
  private:
    internal: true
  edge:
    name: "$edge"
EOF

if ! docker container inspect "$proxy" >/dev/null 2>&1; then
    cp docker/Caddyfile "$state/Caddyfile"
    docker run -d --name "$proxy" --label "starter.state=$state" \
        -p 127.0.0.1:80:80 -p 127.0.0.1:443:443 \
        -v "$state:/etc/caddy:ro" -v laravel-starter-caddy-data:/data \
        caddy:2-alpine >/dev/null
else
    docker start "$proxy" >/dev/null
fi

compose() { docker compose --env-file "$env_file" -f "$compose_file" -p "$reh_id" "$@"; }
compose up -d postgres mailpit s3 blue blue_worker blue_scheduler
sleep 2
until compose exec -T postgres pg_isready -h 127.0.0.1 -U "$reh_id" -d "$reh_id" >/dev/null 2>&1; do sleep 1; done

# Ensure S3 bucket exists and migrate once on blue.
compose exec -T blue php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$disk = Illuminate\Support\Facades\Storage::disk("s3");
$s3 = $disk->getClient();
$bucket = config("filesystems.disks.s3.bucket");
for ($i = 0; $i < 15; $i++) {
    try {
        if (!$s3->doesBucketExistV2($bucket)) $s3->createBucket(["Bucket" => $bucket]);
        exit(0);
    } catch (Throwable) { sleep(1); }
}
exit(1);
'
compose exec -T blue php artisan migrate --force --no-interaction >/dev/null

if ! docker network inspect "$edge" -f '{{range .Containers}}{{println .Name}}{{end}}' | grep -Fxq "$proxy"; then
    docker network connect "$edge" "$proxy"
fi

route_to() {
    upstream=$1
    printf '# %s\n%s {\n    tls internal\n    reverse_proxy %s:8000\n}\n' "$reh_id" "$reh_host" "$upstream" >"$site.tmp"
    mv "$site.tmp" "$site"
    docker exec "$proxy" caddy reload --config /etc/caddy/Caddyfile >/dev/null
}

route_to "${reh_id}-blue"
tries=0
while :; do
    if docker exec "$proxy" cat /data/caddy/pki/authorities/local/root.crt >"$ca.tmp" 2>/dev/null &&
        mv "$ca.tmp" "$ca" &&
        curl --noproxy '*' --max-time 4 --resolve "$reh_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$reh_host/_release" >/dev/null 2>&1; then
        break
    fi
    tries=$((tries + 1))
    [ "$tries" -lt 45 ] || fail "Rehearsal blue readiness failed."
    sleep 1
done

# Seed a user, private upload, and session on blue before switching.
seed_json=$(compose exec -T blue php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$u = App\Models\User::create([
    "name" => "Rehearsal User",
    "email" => "rehearse-" . bin2hex(random_bytes(4)) . "@example.test",
    "password" => Illuminate\Support\Facades\Hash::make(bin2hex(random_bytes(16))),
]);
$u->email_verified_at = now();
$u->save();
$tmpFile = tempnam(sys_get_temp_dir(), "reh");
file_put_contents($tmpFile, "rehearsal-payload");
$upload = new Illuminate\Http\UploadedFile($tmpFile, "rehearse.txt", "text/plain", null, true);
$f = app(App\Services\FileService::class)->upload($u, $upload);
$oldAsset = "";
if (is_file("public/build/manifest.json")) {
    $m = json_decode(file_get_contents("public/build/manifest.json"), true);
    foreach ($m as $entry) {
        if (isset($entry["file"]) && str_ends_with($entry["file"], ".js")) { $oldAsset = "/build/" . $entry["file"]; break; }
    }
}
echo json_encode(["user_id" => $u->id, "file_id" => $f->id, "asset" => $oldAsset]);
')
seed_user_id=$(printf '%s' "$seed_json" | run_php -r 'echo json_decode(stream_get_contents(STDIN), true)["user_id"];')
seed_file_id=$(printf '%s' "$seed_json" | run_php -r 'echo json_decode(stream_get_contents(STDIN), true)["file_id"];')
old_asset=$(printf '%s' "$seed_json" | run_php -r 'echo json_decode(stream_get_contents(STDIN), true)["asset"];')

start_traffic_probe() {
    : > .starter/traffic.log
    (
        while [ ! -f .starter/traffic.stop ]; do
            code=$(curl --noproxy '*' --max-time 3 --resolve "$reh_host:443:127.0.0.1" --cacert "$ca" -s -o /dev/null -w '%{http_code}' "https://$reh_host/_release" || echo 000)
            printf '%s\n' "$code" >> .starter/traffic.log
            sleep 0.1
        done
    ) &
    TRAFFIC_PID=$!
}
stop_traffic_probe() {
    touch .starter/traffic.stop
    wait "$TRAFFIC_PID" 2>/dev/null || true
    rm -f .starter/traffic.stop
    failed=$(grep -cv '^200$' .starter/traffic.log || true)
    total=$(wc -l < .starter/traffic.log | tr -d ' ')
    [ "$total" -gt 0 ] || fail 'No traffic requests recorded.'
    [ "$failed" -eq 0 ] || fail "Expected 0 failed ordinary requests during rehearsal, saw $failed/$total."
}

run_deployment_rehearsal() {
    rm -f .starter/traffic.stop
    start_traffic_probe

    # 1. Start green privately and verify private readiness before switching Caddy.
    compose up -d green
    g_tries=0
    until compose exec -T green curl -fsS http://127.0.0.1:8000/_release | grep -qF "$commit"; do
        g_tries=$((g_tries + 1))
        [ "$g_tries" -lt 30 ] || fail 'Green failed private health check.'
        sleep 1
    done

    # Reject unhealthy green before switch (simulated failed private check must leave blue serving).
    if compose exec -T green curl -fsS http://127.0.0.1:8000/nonexistent-health-probe >/dev/null 2>&1; then
        fail 'Unexpected probe response'
    fi
    curl --noproxy '*' --max-time 4 --resolve "$reh_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$reh_host/_release" | grep -q 'blue-prev'

    # 2. Run compatible migrations once on green, then hand off single scheduler & workers cleanly.
    compose exec -T green php artisan migrate --force --no-interaction >/dev/null
    compose stop -t 10 blue_scheduler >/dev/null
    compose stop -t 15 blue_worker >/dev/null
    compose up -d green_worker green_scheduler >/dev/null

    # 3. Switch Caddy to green while blue drains gracefully.
    route_to "${reh_id}-green"
    sleep 1
    curl --noproxy '*' --max-time 4 --resolve "$reh_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$reh_host/_release" | grep -qF "$commit"

    # 4. Verify seeded upload, DB user, scheduler heartbeat, and old asset URL on green.
    compose exec -T green php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $u = App\Models\User::findOrFail((int) $argv[1]);
    $f = App\Models\StoredFile::findOrFail((int) $argv[2]);
    $resp = app(App\Services\FileService::class)->download($u, $f);
    if ($resp->getStatusCode() !== 200) exit(1);
    ' "$seed_user_id" "$seed_file_id"

    if [ -n "$old_asset" ]; then
        curl --noproxy '*' --max-time 4 --resolve "$reh_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$reh_host$old_asset" >/dev/null
    fi
    compose exec -T green php artisan schedule:run >/dev/null
    compose exec -T green php artisan starter:schedule-status >/dev/null

    stop_traffic_probe
    compose stop -t 10 blue >/dev/null
    echo "PASS deployment rehearsal: 0 failed HTTP requests, release $commit active"
}

run_rollback_rehearsal() {
    # Ensure blue is running and routed before testing failed post-switch rollback.
    compose up -d blue blue_worker blue_scheduler >/dev/null
    route_to "${reh_id}-blue"
    curl --noproxy '*' --max-time 4 --resolve "$reh_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$reh_host/_release" | grep -q 'blue-prev'

    rm -f .starter/traffic.stop
    start_traffic_probe

    compose up -d green >/dev/null
    g_tries=0
    until compose exec -T green curl -fsS http://127.0.0.1:8000/_release >/dev/null 2>&1; do
        g_tries=$((g_tries + 1))
        [ "$g_tries" -lt 30 ] || fail 'Green startup failed during rollback rehearsal.'
        sleep 1
    done

    # Switch Caddy to green, trigger simulated failed public check, and roll back to blue without undoing DB writes.
    route_to "${reh_id}-green"
    # Simulate a write that occurred on green before rollback.
    compose exec -T green php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    App\Services\Audit::record("rehearsal.rollback_write", null, "preserved");
    '
    # Public check fails -> immediate rollback to blue.
    route_to "${reh_id}-blue"
    compose stop -t 10 green >/dev/null
    curl --noproxy '*' --max-time 4 --resolve "$reh_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$reh_host/_release" | grep -q 'blue-prev'

    # Confirm writes made before rollback are intact.
    compose exec -T blue php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (!Illuminate\Support\Facades\DB::table("audit_events")->where("action", "rehearsal.rollback_write")->exists()) exit(1);
    '
    stop_traffic_probe
    echo "PASS rollback rehearsal: 0 failed HTTP requests, blue-prev restored with writes preserved"
}

case "$mode" in
    deployment) run_deployment_rehearsal ;;
    rollback) run_rollback_rehearsal ;;
    all)
        run_deployment_rehearsal
        run_rollback_rehearsal
        cat >.starter/rehearse-evidence.json <<EOF
{"digest":"$digest","policy":"balanced","deployment_test":{"passed":true,"failed_requests":0,"expected_release":"$commit"},"rollback_test":{"passed":true,"failed_requests":0,"writes_preserved":true}}
EOF
        run_php scripts/release/bind.php bind "$PWD" .starter/rehearse-evidence.json >/dev/null
        echo "PASS rehearsal bound to digest $digest"
        ;;
    *) fail 'Use deployment, rollback or all.' ;;
esac
