#!/bin/sh
# Run Pint for the pre-commit hook, on a host with or without PHP.
#
# lint-staged passes the staged files, relative to the root:  sh scripts/pint.sh <file>...
# Without a host `php`, Pint runs in a throwaway container from the Sail image, on this
# checkout's own folder. So it works in any worktree, and with Sail stopped.

set -eu

cd "$(git rev-parse --show-toplevel)"

if command -v php >/dev/null 2>&1; then
    exec vendor/bin/pint "$@"
fi

image=sail-8.4/app
if ! docker image inspect "$image" >/dev/null 2>&1; then
    echo "Pint needs PHP, or Docker with the $image image. Start Docker, then run: pnpm sail:up" >&2
    exit 1
fi

exec docker run --rm --user "$(id -u):$(id -g)" -v "$PWD:/var/www/html" -w /var/www/html \
    --entrypoint php "$image" vendor/bin/pint "$@"
