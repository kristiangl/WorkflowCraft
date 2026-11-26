#!/usr/bin/env bash
set -euo pipefail
umask 077

tag="${1:-}"
if [[ ! "$tag" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "Usage: bash deploy/update-zip.sh vMAJOR.MINOR.PATCH" >&2
    exit 2
fi

installation="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
download="$(mktemp -d)"
trap 'rm -rf -- "$download"' EXIT
if [[ ${WORKFLOWCRAFT_PRIVATE_RELEASES:-0} == 1 ]]; then
    gh release download "$tag" --repo kristiangl/WorkflowCraft --dir "$download" \
        --pattern workflowcraft-app.zip --pattern workflowcraft-app.zip.sha256
    gh release download "$tag" --repo kristiangl/WorkflowCraft --dir "$download" --pattern workflowcraft-app.zip.sig 2>/dev/null || true
else
    base="https://github.com/kristiangl/WorkflowCraft/releases/download/$tag"
    for asset in workflowcraft-app.zip workflowcraft-app.zip.sha256; do
        curl --fail --silent --show-error --location --proto '=https' --proto-redir '=https' "$base/$asset" -o "$download/$asset"
    done
    curl --fail --silent --location --proto '=https' --proto-redir '=https' "$base/workflowcraft-app.zip.sig" -o "$download/workflowcraft-app.zip.sig" 2>/dev/null \
        || rm -f "$download/workflowcraft-app.zip.sig"
fi

read -r expected _ < "$download/workflowcraft-app.zip.sha256"
actual="$(sha256sum "$download/workflowcraft-app.zip" | cut -d ' ' -f 1)"
if [[ ! "$expected" =~ ^[a-f0-9]{64}$ || "$actual" != "$expected" ]]; then
    echo "The GitHub release ZIP failed verification." >&2
    exit 1
fi
# Check the signature with the keys this installation already trusts, never with the download's own copy.
php_bin="${WORKFLOWCRAFT_PHP_BIN:-/usr/local/bin/php}"
command -v "$php_bin" > /dev/null || php_bin=php
if [[ -f "$installation/deploy/verify-release.php" ]]; then
    set +e
    "$php_bin" "$installation/deploy/verify-release.php" "$tag" "$download/workflowcraft-app.zip" "$download/workflowcraft-app.zip.sig"
    verified=$?
    set -e
    if (( verified != 0 && verified != 3 )); then
        echo "The release signature check failed. Nothing was changed." >&2
        exit 1
    fi
fi
umask 022
unzip -q "$download/workflowcraft-app.zip" -d "$download/source"
if [[ "$(cat "$download/source/.workflowcraft-version")" != "$tag" ]]; then
    echo "The release bundle version does not match the requested tag." >&2
    exit 1
fi

WORKFLOWCRAFT_DEPLOY_PATH="${WORKFLOWCRAFT_DEPLOY_PATH:-$installation}" \
    WORKFLOWCRAFT_RELEASE_TAG="$tag" WORKFLOWCRAFT_PREBUILT=1 bash "$download/source/deploy/cpanel.sh"
