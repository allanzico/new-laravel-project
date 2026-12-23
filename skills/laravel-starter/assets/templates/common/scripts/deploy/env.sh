#!/bin/sh
set -eu
cd "$(dirname "$0")/../.."
cmd=${1-}
env_file=${STARTER_ENV_FILE:-.env}
example_file=.env.example

case "$cmd" in
    env-check)
        [ -f "$env_file" ] || { echo "Missing $env_file" >&2; exit 1; }
        missing=0
        while IFS='=' read -r key _; do
            [ -n "$key" ] || continue
            case "$key" in \#*) continue ;; esac
            if ! grep -q "^$key=" "$env_file"; then
                echo "Missing setting: $key" >&2
                missing=1
            fi
        done < "$example_file"
        [ "$missing" -eq 0 ] || exit 1
        echo "Environment keys verified ($env_file)"
        ;;
    env-diff)
        [ -f "$env_file" ] || { echo "Missing $env_file" >&2; exit 1; }
        awk -F= '/^[A-Za-z_][A-Za-z0-9_]*=/{print $1}' "$example_file" | sort -u > /tmp/starter-ex-keys.$$
        awk -F= '/^[A-Za-z_][A-Za-z0-9_]*=/{print $1}' "$env_file" | sort -u > /tmp/starter-ac-keys.$$
        diff -u /tmp/starter-ex-keys.$$ /tmp/starter-ac-keys.$$ || true
        rm -f /tmp/starter-ex-keys.$$ /tmp/starter-ac-keys.$$
        ;;
    env-backup)
        [ -f "$env_file" ] || { echo "Missing $env_file" >&2; exit 1; }
        [ -n "${STARTER_ENV_PASSPHRASE-}" ] || { echo 'Set STARTER_ENV_PASSPHRASE to encrypt recovery copy.' >&2; exit 1; }
        out=${2:-.starter/env.backup.enc}
        mkdir -p "$(dirname "$out")"
        openssl enc -aes-256-cbc -pbkdf2 -salt -in "$env_file" -out "$out" -pass env:STARTER_ENV_PASSPHRASE
        chmod 600 "$out"
        echo "Encrypted environment backup written to $out"
        ;;
    env-restore)
        in=${2:-.starter/env.backup.enc}
        [ -f "$in" ] || { echo "Missing encrypted backup $in" >&2; exit 1; }
        [ -n "${STARTER_ENV_PASSPHRASE-}" ] || { echo 'Set STARTER_ENV_PASSPHRASE to decrypt recovery copy.' >&2; exit 1; }
        staged="${env_file}.staged"
        openssl enc -d -aes-256-cbc -pbkdf2 -in "$in" -out "$staged" -pass env:STARTER_ENV_PASSPHRASE
        chmod 600 "$staged"
        echo "Staged decrypted environment at $staged for validation"
        ;;
    *)
        echo 'Use env-check, env-diff, env-backup or env-restore.' >&2
        exit 1
        ;;
esac
