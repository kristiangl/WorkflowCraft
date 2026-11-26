#!/usr/bin/env bash
set -euo pipefail

deploy_path="${WORKFLOWCRAFT_DEPLOY_PATH:-$HOME/workflowcraft}"
php_bin="${WORKFLOWCRAFT_PHP_BIN:-/usr/local/bin/php}"
composer_bin="${WORKFLOWCRAFT_COMPOSER_BIN:-/usr/local/bin/composer}"
checkout_path="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [[ ! -f "$deploy_path/.env" ]]; then
    echo "Create and configure $deploy_path/.env before deployment." >&2
    exit 1
fi

rsync -a --exclude='.git/' --exclude='/.env*' --exclude='/vendor/' --exclude='/node_modules/' \
    --exclude='/storage/' --exclude='/bootstrap/cache/' --exclude='/database/*.sqlite*' \
    "$checkout_path/" "$deploy_path/"

cd "$deploy_path"
mkdir -p bootstrap/cache storage/app/private storage/app/public storage/framework/{cache/data,sessions,views} storage/logs

"$php_bin" "$composer_bin" install --no-dev --optimize-autoloader --no-interaction
"$php_bin" artisan config:clear
"$php_bin" artisan migrate --force
"$php_bin" artisan config:cache
"$php_bin" artisan route:cache
"$php_bin" artisan view:cache
