#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
sh scripts/doctor engine
fail() { echo "$*" >&2; exit 1; }
[ -f .env ] || fail 'Missing .env.'
[ -f boilerplate.json ] || fail 'Missing boilerplate.json.'

id=$(sed -n 's/^COMPOSE_PROJECT_NAME=//p' .env)
base_host=$(sed -n 's/^STARTER_HOST=//p' .env)
app_name=$(sed -n 's/^APP_NAME=//p' .env)
name=${base_host%.localhost}
preview_id="${id}p"
preview_host="${name}-preview.localhost"
proxy=laravel-starter-caddy
state="$HOME/.local/share/laravel-starter"
site="$state/sites/$preview_host.caddy"
ca="$state/local-ca.crt"
edge="${preview_id}-edge"
compose_file=".starter/compose.preview.yaml"
env_file=".starter/.env.preview"

run_php() {
    if command -v php >/dev/null && php -r 'exit(PHP_VERSION_ID < 80100 ? 1 : 0);'; then
        php "$@"
    else
        docker run --rm -v "$PWD:/app" -w /app php:8.4-cli-bookworm php "$@"
    fi
}

if [ "${1-}" = "down" ]; then
    if [ -f "$site" ]; then
        rm "$site"
        if [ "$(docker inspect -f '{{.State.Running}}' "$proxy" 2>/dev/null || true)" = true ]; then
            docker exec "$proxy" caddy reload --config /etc/caddy/Caddyfile >/dev/null || true
        fi
    fi
    docker network disconnect "$edge" "$proxy" 2>/dev/null || true
    if [ -f "$compose_file" ] && [ -f "$env_file" ]; then
        docker compose --env-file "$env_file" -f "$compose_file" -p "$preview_id" down --volumes >/dev/null 2>&1 || true
    fi
    rm -f "$compose_file" "$env_file"
    echo "Stopped preview $preview_host"
    exit 0
fi

release_commit=${RELEASE-}
host_arch=$(docker version --format '{{.Server.Arch}}' 2>/dev/null || uname -m)
case "$host_arch" in
    aarch64|arm64) host_platform="linux/arm64" ;;
    x86_64|amd64) host_platform="linux/amd64" ;;
    *) host_platform="linux/$host_arch" ;;
esac

plan_json=$(run_php scripts/release/bind.php preview-plan "$PWD" "$release_commit" "$host_platform")
mode=$(printf '%s' "$plan_json" | run_php -r 'echo json_decode(stream_get_contents(STDIN), true)["mode"];')
storage_notice=$(printf '%s' "$plan_json" | run_php -r 'echo json_decode(stream_get_contents(STDIN), true)["isolated"]["storage_notice"];')
image=$(printf '%s' "$plan_json" | run_php -r 'echo json_decode(stream_get_contents(STDIN), true)["image"];')
digest=$(printf '%s' "$plan_json" | run_php -r 'echo json_decode(stream_get_contents(STDIN), true)["digest"] ?? "";')

if [ "$mode" = "local" ]; then
    docker build -f docker/release.Dockerfile --build-arg "VITE_APP_NAME=${app_name:-Laravel}" -t "$image" .
else
    if ! docker image inspect "$image" >/dev/null 2>&1; then
        docker pull "${image%@*}@${digest}" || docker pull "$image" || fail "Cannot pull recorded image $image ($digest)."
    fi
    actual_digest=$(docker inspect --format='{{.Id}}' "$image" 2>/dev/null || true)
    if [ "$actual_digest" != "$digest" ]; then
        # Check RepoDigests as well for registry pulls.
        if ! docker inspect --format='{{join .RepoDigests "\n"}}' "$image" 2>/dev/null | grep -qF "$digest"; then
            fail "Image digest mismatch for $image (expected $digest, got $actual_digest)."
        fi
    fi
fi

mkdir -p .starter "$state/sites"
app_key=$(run_php -r 'echo "base64:".base64_encode(random_bytes(32));')
db_pass=$(run_php -r 'echo bin2hex(random_bytes(24));')
s3_key=$(run_php -r 'echo bin2hex(random_bytes(10));')
s3_secret=$(run_php -r 'echo bin2hex(random_bytes(24));')
session_driver=$(sed -n 's/^SESSION_DRIVER=//p' .env)

cat >"$env_file" <<EOF
APP_NAME=${app_name:-Laravel}
APP_ENV=production
APP_KEY=$app_key
APP_DEBUG=false
APP_URL=https://$preview_host
STARTER_HOST=$preview_host
STARTER_RELEASE_ID=${release_commit:-local}
OCTANE_SERVER=swoole
OCTANE_HTTPS=true
LOG_CHANNEL=stderr
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=$preview_id
DB_USERNAME=$preview_id
DB_PASSWORD=$db_pass
SESSION_DRIVER=${session_driver:-database}
SESSION_COOKIE=${preview_id}_session
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
MAIL_FROM_ADDRESS=preview@example.test
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=$s3_key
AWS_SECRET_ACCESS_KEY=$s3_secret
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=$preview_id
AWS_ENDPOINT=http://s3:9000
AWS_USE_PATH_STYLE_ENDPOINT=true
EOF
chmod 600 "$env_file"

cat >"$compose_file" <<EOF
services:
  app:
    image: "$image"
    env_file: ["$PWD/$env_file"]
    healthcheck:
      test: ["CMD", "curl", "-fsS", "http://127.0.0.1:8000/up"]
      interval: 2s
      timeout: 3s
      retries: 30
    depends_on:
      postgres:
        condition: service_healthy
      mailpit:
        condition: service_started
      s3:
        condition: service_started
    networks:
      private: {}
      edge:
        aliases: ["${preview_id}-web"]
  worker:
    image: "$image"
    env_file: ["$PWD/$env_file"]
    depends_on:
      app:
        condition: service_healthy
    networks: [private]
    command: ["php", "artisan", "queue:work", "database", "--tries=3", "--timeout=60", "--sleep=1"]
  scheduler:
    image: "$image"
    env_file: ["$PWD/$env_file"]
    depends_on:
      app:
        condition: service_healthy
    networks: [private]
    command: ["php", "artisan", "schedule:work"]
  postgres:
    image: postgres:17-alpine
    environment:
      POSTGRES_DB: "$preview_id"
      POSTGRES_USER: "$preview_id"
      POSTGRES_PASSWORD: "$db_pass"
    networks: [private]
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -h 127.0.0.1 -U \$\$POSTGRES_USER -d \$\$POSTGRES_DB"]
      interval: 2s
      timeout: 3s
      start_period: 60s
      retries: 60
  mailpit:
    image: axllent/mailpit:v1.27
    ports: ["127.0.0.1::8025"]
    networks: [private]
  s3:
    image: chrislusf/seaweedfs:4.09
    command: ["mini", "-dir=/data", "-s3.port=9000", "-ip.bind=0.0.0.0", "-admin.ui=false"]
    environment:
      AWS_ACCESS_KEY_ID: "$s3_key"
      AWS_SECRET_ACCESS_KEY: "$s3_secret"
    networks: [private]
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

compose() { docker compose --env-file "$env_file" -f "$compose_file" -p "$preview_id" "$@"; }
compose up -d
compose exec -T app php artisan migrate --force --no-interaction >/dev/null

if ! docker network inspect "$edge" -f '{{range .Containers}}{{println .Name}}{{end}}' | grep -Fxq "$proxy"; then
    docker network connect "$edge" "$proxy"
fi
printf '# %s\n%s {\n    tls internal\n    reverse_proxy %s-web:8000\n}\n' "$preview_id" "$preview_host" "$preview_id" >"$site.tmp"
mv "$site.tmp" "$site"
docker exec "$proxy" caddy reload --config /etc/caddy/Caddyfile >/dev/null

tries=0
while :; do
    if docker exec "$proxy" cat /data/caddy/pki/authorities/local/root.crt >"$ca.tmp" 2>/dev/null &&
        mv "$ca.tmp" "$ca" &&
        curl --noproxy '*' --max-time 4 --resolve "$preview_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$preview_host/_release" >/dev/null 2>&1; then
        break
    fi
    tries=$((tries + 1))
    [ "$tries" -lt 45 ] || fail "Preview HTTPS readiness failed for $preview_host."
    sleep 1
done

release_resp=$(curl --noproxy '*' --max-time 4 --resolve "$preview_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$preview_host/_release")
if [ -f package.json ]; then
    curl --noproxy '*' --max-time 4 --resolve "$preview_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$preview_host/login" >/dev/null
    compose exec -T app test -f public/build/manifest.json
fi
if [ -f routes/api.php ]; then
    curl --noproxy '*' --max-time 4 --resolve "$preview_host:443:127.0.0.1" --cacert "$ca" -fsS "https://$preview_host/docs/api.json" >/dev/null
fi
mail="http://$(compose port mailpit 8025)"
printf 'Preview Ready https://%s\nMailpit %s\nRelease %s\nMode %s (%s)\nStorage %s\n' \
    "$preview_host" "$mail" "$release_resp" "$mode" "${digest:-local}" "$storage_notice"
