#!/bin/sh
set -eu
cd "$(dirname "$0")/../.."
[ -n "${BACKUP_PASSPHRASE-}" ] || { echo 'Set BACKUP_PASSPHRASE to encrypt backup archive.' >&2; exit 1; }
if [ "${STARTER_BACKUP_UPLOAD:-0}" = "1" ]; then
    [ -n "${BACKUP_ACCESS_KEY_ID-}" ] && [ -n "${BACKUP_SECRET_ACCESS_KEY-}" ] || {
        echo 'Provide dedicated BACKUP_ACCESS_KEY_ID and BACKUP_SECRET_ACCESS_KEY.' >&2
        exit 1
    }
fi

out_dir=${STARTER_BACKUP_DIR:-.starter/backups}
stamp=$(date -u +%Y%m%dT%H%M%SZ)
work=$(mktemp -d "${TMPDIR:-/tmp}/starter-backup.XXXXXXXX")
trap 'rm -rf "$work"' EXIT

id=$(sed -n 's/^COMPOSE_PROJECT_NAME=//p' .env)
export COMPOSE_PROJECT_NAME="$id"
docker compose --env-file .env -f compose.yaml -p "$id" exec -T postgres \
    sh -c 'pg_dump -U "$POSTGRES_USER" -Fc "$POSTGRES_DB"' > "$work/database.dump"

docker compose --env-file .env -f compose.yaml -p "$id" exec -T app php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$files = App\Models\StoredFile::all(["id", "user_id", "key", "name", "bytes"])->map(
    static fn ($f) => ["id" => $f->id, "user_id" => $f->user_id, "path" => $f->key, "key" => $f->key, "name" => $f->name, "bytes" => $f->bytes]
)->all();
echo json_encode(["files" => $files, "users" => App\Models\User::count()], JSON_PRETTY_PRINT) . "\n";
' > "$work/manifest.json"

tar -cf "$work/backup.tar" -C "$work" database.dump manifest.json
mkdir -p "$out_dir"
openssl enc -aes-256-cbc -pbkdf2 -salt -in "$work/backup.tar" -out "$out_dir/${stamp}.tar.enc" -pass env:BACKUP_PASSPHRASE
chmod 600 "$out_dir/${stamp}.tar.enc"
printf 'Encrypted backup created at %s/%s.tar.enc (independent of application scheduler)\n' "$out_dir" "$stamp"
