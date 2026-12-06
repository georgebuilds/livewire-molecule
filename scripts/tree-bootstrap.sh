#!/usr/bin/env sh
set -eu

SCRIPT_DIR=$(CDPATH='' cd -- "$(dirname -- "$0")" && pwd)
REPO_ROOT=$(CDPATH='' cd -- "$SCRIPT_DIR/.." && pwd)
cd "$REPO_ROOT"

# Resolve Composer executable: prefer COMPOSER_BINARY when invoked via Composer,
# otherwise fall back to `composer` on PATH.
COMPOSER_CMD=""
if [ -n "${COMPOSER_BINARY:-}" ] && [ -x "${COMPOSER_BINARY}" ]; then
    COMPOSER_CMD="$COMPOSER_BINARY"
elif command -v composer >/dev/null 2>&1; then
    COMPOSER_CMD=$(command -v composer)
elif [ -n "${COMPOSER_BINARY:-}" ] && [ -f "${COMPOSER_BINARY}" ] && command -v php >/dev/null 2>&1; then
    exec php "$COMPOSER_BINARY" install --no-interaction --prefer-dist
fi

if [ -z "$COMPOSER_CMD" ]; then
    printf '%s\n' "tree:bootstrap: composer is not installed or not on PATH; skipping PHP dependency installation." >&2
    exit 0
fi

# Install or hydrate worktree-local dependencies using Composer's shared global cache.
# Works cleanly whether or not a gitignored composer.lock or vendor/ already exists.
"$COMPOSER_CMD" install --no-interaction --prefer-dist
