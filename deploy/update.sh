#!/usr/bin/env bash
set -euo pipefail
umask 077

tag="${1:-}"
if [[ ! "$tag" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "Usage: bash deploy/update.sh vMAJOR.MINOR.PATCH" >&2
    exit 2
fi

repository="${WORKFLOWCRAFT_REPOSITORY:-https://github.com/kristiangl/WorkflowCraft.git}"
source_dir="$(mktemp -d)"
trap 'rm -rf -- "$source_dir"' EXIT

git init --quiet "$source_dir"
git -C "$source_dir" fetch --quiet --depth=1 --no-tags "$repository" "refs/tags/$tag"
umask 022
git -C "$source_dir" checkout --quiet --detach FETCH_HEAD
echo "Updating to $tag at $(git -C "$source_dir" rev-parse HEAD)"
WORKFLOWCRAFT_RELEASE_TAG="$tag" bash "$source_dir/deploy/cpanel.sh"
