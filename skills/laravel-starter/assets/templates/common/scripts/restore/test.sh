#!/bin/sh
set -eu
cd "$(dirname "$0")/../.."
archive=${1-}
[ -f "$archive" ] || { echo 'Provide path to encrypted .tar.enc backup.' >&2; exit 1; }
[ -n "${BACKUP_PASSPHRASE-}" ] || { echo 'Set BACKUP_PASSPHRASE to decrypt backup.' >&2; exit 1; }

work=$(mktemp -d "${TMPDIR:-/tmp}/starter-restore-test.XXXXXXXX")
trap 'rm -rf "$work"' EXIT

openssl enc -d -aes-256-cbc -pbkdf2 -in "$archive" -out "$work/backup.tar" -pass env:BACKUP_PASSPHRASE
tar -xf "$work/backup.tar" -C "$work"
test -s "$work/database.dump"
test -s "$work/manifest.json"
echo "Isolated restore archive decrypted and verified ($(basename "$archive"))"
