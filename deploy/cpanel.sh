#!/usr/bin/env bash
set -euo pipefail
umask 077

deploy_path="${WORKFLOWCRAFT_DEPLOY_PATH:-$HOME/workflowcraft}"
php_bin="${WORKFLOWCRAFT_PHP_BIN:-/usr/local/bin/php}"
composer_bin="${WORKFLOWCRAFT_COMPOSER_BIN:-/usr/local/bin/composer}"
backup_root="${WORKFLOWCRAFT_BACKUP_PATH:-$HOME/workflowcraft-backups}"
source_path="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
deploy_path="$(cd "$deploy_path" && pwd -P)"
revision="${WORKFLOWCRAFT_RELEASE_TAG:-$(git -C "$source_path" rev-parse --short HEAD)}"

if [[ "$deploy_path" == / || "$deploy_path" == "$(cd "$HOME" && pwd -P)" || "$deploy_path" == "$source_path" || ! -f "$deploy_path/.env" ]]; then
    echo "Use a separate application directory containing .env." >&2
    exit 1
fi
case "$source_path/" in "$deploy_path/"*) echo "Keep the checkout outside the application directory." >&2; exit 1;; esac
case "$deploy_path/" in "$source_path/"*) echo "Keep the application outside the checkout." >&2; exit 1;; esac
case "$backup_root/" in "$deploy_path/"*) echo "Keep backups outside the application directory." >&2; exit 1;; esac
mkdir -p "$backup_root"
backup_root="$(cd "$backup_root" && pwd -P)"
case "$backup_root/" in "$deploy_path/"*) echo "Keep backups outside the application directory." >&2; exit 1;; esac

exec 9>"$deploy_path/.workflowcraft-update.lock"
flock -n 9 || { echo "Another WorkflowCraft update is running." >&2; exit 1; }

cd "$deploy_path"
backup=""
upgrading=false
mutation_started=false

handle_failure() {
    local status=$?
    if (( status != 0 )) && [[ "$upgrading" == true ]]; then
        if [[ "$mutation_started" == true ]]; then
            echo "Update failed. Maintenance mode is still on. Backup: $backup" >&2
        else
            "$php_bin" artisan up || true
            echo "Update stopped before changing the installation." >&2
        fi
    fi
}
trap handle_failure EXIT

if [[ -f artisan ]]; then
    if [[ ! -f vendor/autoload.php || -f storage/framework/down ]]; then
        echo "Resolve the incomplete or paused deployment before updating." >&2
        exit 1
    fi

    if [[ -n ${WORKFLOWCRAFT_RELEASE_TAG:-} && -f .workflowcraft-version ]]; then
        installed="$(cat .workflowcraft-version)"
        if [[ "$installed" == v* ]] && "$php_bin" -r 'exit(version_compare(ltrim($argv[1], "v"), ltrim($argv[2], "v"), ">=") ? 0 : 1);' -- "$installed" "$revision"; then
            echo "Release $installed is already installed or newer."
            exit 0
        fi
    fi

    "$php_bin" artisan down
    upgrading=true
    backup="$(mktemp -d "$backup_root/$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
    "$php_bin" "$source_path/deploy/snapshot.php" "$deploy_path" "$backup"
    tar -czf "$backup/installation.tar.gz" --exclude='./.workflowcraft-update.lock' -C "$deploy_path" .
    printf '%s\n' "$revision" > "$backup/target-version"
    touch "$backup/complete"
    echo "Pre-update backup saved in $backup"
fi

mutation_started=true
# Keep host configuration and run-time data in place. Release files replace managed source files.
umask 022
rsync -a --no-perms --delete --exclude='/.git/' --exclude='/.env*' --exclude='/vendor/' --exclude='/node_modules/' \
    --exclude='/storage/' --exclude='/bootstrap/cache/' --exclude='/database/*.sqlite*' \
    --exclude='/public/storage' --exclude='/.htaccess' --exclude='/.workflowcraft-*' \
    "$source_path/" "$deploy_path/"

mkdir -p bootstrap/cache storage/app/private storage/app/public storage/framework/{cache/data,sessions,views} storage/logs

if [[ ${WORKFLOWCRAFT_PREBUILT:-0} == 1 ]]; then
    test -f "$source_path/vendor/autoload.php"
    rsync -a --no-perms --delete "$source_path/vendor/" "$deploy_path/vendor/"
    "$php_bin" artisan clear-compiled
    "$php_bin" artisan package:discover
else
    "$php_bin" "$composer_bin" install --no-dev --optimize-autoloader --no-interaction
fi
"$php_bin" artisan config:clear
"$php_bin" artisan migrate --force
"$php_bin" artisan config:cache
"$php_bin" artisan route:cache
"$php_bin" artisan view:cache
printf '%s\n' "$revision" > .workflowcraft-version

if [[ "$upgrading" == true ]]; then
    "$php_bin" artisan up
fi
