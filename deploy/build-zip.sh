#!/usr/bin/env bash
set -euo pipefail

tag="${1:?Usage: bash deploy/build-zip.sh vMAJOR.MINOR.PATCH output-directory}"
output="${2:?Missing output directory}"
if [[ ! "$tag" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "Use a stable version tag such as v0.2.0." >&2
    exit 2
fi

source="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
mkdir -p "$output"
output="$(cd "$output" && pwd -P)"
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT
mkdir "$work/app" "$work/install"

git -C "$source" archive HEAD | tar -xf - -C "$work/app"
rm -rf -- "$work/app/.github" "$work/app/docs/screenshots" "$work/app/tests"
if [[ ! -f "$source/vendor/autoload.php" ]]; then
    echo "Install production Composer dependencies before building a release." >&2
    exit 1
fi
cp -a "$source/vendor" "$work/app/vendor"
# Source-installed packages carry their Git history, which installations never need.
find "$work/app/vendor" -name .git -prune -exec rm -rf {} +
printf '%s\n' "$tag" > "$work/app/.workflowcraft-version"

(cd "$work/app" && zip -q -r "$output/workflowcraft-app.zip" .)
(cd "$output" && sha256sum workflowcraft-app.zip > workflowcraft-app.zip.sha256)
cp "$source/deploy/public-zip/index.php" "$source/deploy/public-zip/.htaccess" "$work/install/"
cp "$output/workflowcraft-app.zip" "$output/workflowcraft-app.zip.sha256" "$work/install/"
(cd "$work/install" && zip -q -r "$output/workflowcraft-install.zip" .)
