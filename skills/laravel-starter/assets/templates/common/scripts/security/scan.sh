#!/bin/sh
set -eu
cd "$(dirname "$0")/../.."

repo_only=0
if [ "${1-}" = "--repo-only" ]; then
    repo_only=1
fi

tmp=$(mktemp -d "${TMPDIR:-/tmp}/starter-security.XXXXXXXX")
trap 'rm -rf "$tmp"' EXIT

run_trivy() {
    if command -v trivy >/dev/null 2>&1; then
        trivy "$@"
    else
        docker run --rm -v /var/run/docker.sock:/var/run/docker.sock \
            -v "$PWD:/workspace:ro" -v "$tmp:/reports" \
            -v "${HOME:-/tmp}/.cache/trivy:/root/.cache" \
            aquasec/trivy:0.58.1 "$@"
    fi
}

run_php_eval() {
    if command -v php >/dev/null 2>&1 && php -r 'exit(PHP_VERSION_ID < 80100 ? 1 : 0);'; then
        php "$@"
    else
        docker run --rm -v "$PWD:/app" -v "$tmp:/reports" -w /app php:8.4-cli-bookworm php "$@"
    fi
}

mkdir -p .starter
if command -v trivy >/dev/null 2>&1; then
    trivy fs --scanners vuln,secret --skip-dirs vendor --skip-dirs node_modules --skip-dirs .git --quiet --format json --output "$tmp/repo.json" .
else
    run_trivy fs --scanners vuln,secret --skip-dirs /workspace/vendor --skip-dirs /workspace/node_modules --skip-dirs /workspace/.git --quiet --format json --output /reports/repo.json /workspace
fi

if [ "$repo_only" = 1 ]; then
    run_php_eval scripts/security/evaluate.php \
        --project="$PWD" \
        --repo-report="$tmp/repo.json" \
        --repo-only \
        --out-report="$PWD/.starter/security-report.json"
    exit $?
fi

commit=uncommitted
if command -v git >/dev/null 2>&1 && git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    commit=$(git rev-parse HEAD 2>/dev/null || echo uncommitted)
fi

app_name=$(sed -n 's/^VITE_APP_NAME=//p' .env.example 2>/dev/null | head -n 1 || echo Laravel)
id=$(sed -n 's/^COMPOSE_PROJECT_NAME=//p' .env 2>/dev/null | head -n 1 || echo starter)
image_tag=${STARTER_RELEASE_IMAGE:-"${id}-release:${commit}"}

docker build -f docker/release.Dockerfile --build-arg "VITE_APP_NAME=${app_name:-Laravel}" -t "$image_tag" .

# Boot smoke check without host secrets or .env file.
docker run --rm --entrypoint php "$image_tag" artisan --version >/dev/null

# Verify compiled frontend assets and image env contain no .env secrets.
docker inspect --format='{{range .Config.Env}}{{println .}}{{end}}' "$image_tag" >"$tmp/image-env.txt"
digest=$(docker inspect --format='{{.Id}}' "$image_tag")
platform=$(docker inspect --format='{{.Os}}/{{.Architecture}}' "$image_tag")

if command -v trivy >/dev/null 2>&1; then
    trivy image --scanners vuln,secret --quiet --format json --output "$tmp/image.json" "$image_tag"
else
    run_trivy image --scanners vuln,secret --quiet --format json --output /reports/image.json "$image_tag"
fi

run_php_eval scripts/security/evaluate.php \
    --project="$PWD" \
    --repo-report="$tmp/repo.json" \
    --image-report="$tmp/image.json" \
    --commit="$commit" \
    --image="$image_tag" \
    --digest="$digest" \
    --platform="$platform" \
    --image-env-file="$tmp/image-env.txt" \
    --out-report="$PWD/.starter/security-report.json" \
    --out-release="$PWD/.starter/release.json"
