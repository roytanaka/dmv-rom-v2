#!/bin/sh
# Make a fresh git worktree ready to build and test.
#
# Run from the worktree root:  sh scripts/worktree-setup.sh [--own-sail]
#
# A new worktree has no vendor/, .env, node_modules/ or public/build/, so
# typecheck, build and Pest all fail until they exist. This script:
#   1. copies vendor/ from the main checkout (a symlink breaks Composer's
#      autoload: App\ and Tests\ resolve to the main checkout), then runs
#      composer install in the main Sail container to match composer.lock,
#   2. copies .env from the main checkout,
#   3. runs a real pnpm install (a node_modules symlink corrupts the main
#      checkout's node_modules when the worktree is deleted),
#   4. builds the assets, so Inertia tests find public/build/manifest.json.
#
# Run Pest through the main checkout's Sail container (the worktree sits
# inside its bind mount), as the last lines of output show. Pass --own-sail
# only to start a separate Sail stack in the worktree: it moves the DB, app
# and Vite ports so they do not clash with the main checkout's stack.

set -eu

own_sail=0
for arg in "$@"; do
    case "$arg" in
        --own-sail) own_sail=1 ;;
        *) echo "Unknown option: $arg" >&2; exit 2 ;;
    esac
done

root=$(git rev-parse --show-toplevel)
main=$(cd "$(git rev-parse --git-common-dir)/.." && pwd)

if [ "$root" = "$main" ]; then
    echo "This is the main checkout. Run the script inside a worktree." >&2
    exit 1
fi

cd "$root"

if [ -L vendor ]; then
    rm vendor
fi
if [ -d vendor ]; then
    echo "vendor/ exists, kept."
else
    echo "Copying vendor/ from $main"
    cp -R "$main/vendor" vendor
fi

# The main checkout's vendor/ can lag this branch's composer.lock, so bring
# it level with composer install in the main checkout's Sail container.
name=$(basename "$root")
container_dir="/var/www/html/.claude/worktrees/$name"
sail="docker compose --project-directory $main"
if [ -n "$($sail ps --status running -q laravel.test 2>/dev/null)" ]; then
    $sail exec -T -w "$container_dir" laravel.test composer install --no-interaction --quiet
    echo "vendor/ matches composer.lock."
else
    echo "Main Sail is not running: vendor/ may lag composer.lock. Start it with 'pnpm sail:up' in $main and run the script again." >&2
fi

if [ -f .env ]; then
    echo ".env exists, kept."
else
    cp "$main/.env" .env
    echo "Copied .env"
fi

if [ -L node_modules ]; then
    rm node_modules
fi
CI=true pnpm install --frozen-lockfile --prefer-offline

node_modules/.bin/vite build

if [ "$own_sail" = 1 ]; then
    for pair in FORWARD_DB_PORT=3317 APP_PORT=8090 VITE_PORT=5183; do
        key=${pair%%=*}
        sed -i.bak "/^$key=/d" .env
        echo "$pair" >> .env
    done
    rm -f .env.bak
    echo "Set own-Sail ports in .env: DB 3317, app 8090, Vite 5183."
fi

echo
echo "Ready. Run the test files you need through the main checkout's Sail container (CI runs the full suite):"
echo "  $sail exec -T -w $container_dir laravel.test php vendor/bin/pest tests/Feature/GroupSchedulingTest.php"
