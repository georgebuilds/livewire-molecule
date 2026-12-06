#!/usr/bin/env sh
set -eu

SCRIPT_DIR=$(CDPATH='' cd -- "$(dirname -- "$0")" && pwd)
REPO_ROOT=$(CDPATH='' cd -- "$SCRIPT_DIR/.." && pwd)
cd "$REPO_ROOT"

# Remove worktree-local generated artifacts while preserving Composer's shared cache.
rm -rf \
    vendor \
    build \
    .phpstan \
    .phpunit.cache \
    .phpunit.result.cache \
    coverage \
    coverage.xml

# Remove local composer.lock only when it is not tracked by git.
if [ -f composer.lock ]; then
    if ! command -v git >/dev/null 2>&1 || ! git ls-files --error-unmatch composer.lock >/dev/null 2>&1; then
        rm -f composer.lock
    fi
fi

printf '%s\n' "tree:teardown: removed worktree-local artifacts (shared Composer cache preserved)."
