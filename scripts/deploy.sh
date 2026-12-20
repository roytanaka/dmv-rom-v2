#!/usr/bin/env bash
#
# Deploy procedure for the DMV-ROM rebuild on Stormweb shared hosting.
#
# Invoked over SSH after the workflow has rsync'd the build artifact:
#   - deploy-staging.yml rsyncs into staging's project root, which is live.
#   - deploy-production.yml rsyncs into a fresh, not-yet-live release folder,
#     <base>/releases/<version>-<shortsha>, and runs this script from there (#1090).
#
# Production layout (atomic releases, #1090):
#   <base>/releases/<version>-<shortsha>/   one folder per deploy; the last 3 are kept
#   <base>/shared/.env, <base>/shared/storage/   kept across releases, linked into each
#   <base>/current -> releases/<...>        switched in one step at the end
#   <base>/public_html -> current/public    the domain's document root
# The live site keeps serving the previous release until `current` switches, so a
# visitor never sees half-copied files. Rollback: docs/production-deploy.md.
#
# Usage:  scripts/deploy.sh <environment> <commit-sha> <deployed-at> <version>
# Where:  <environment> is "staging" or "production".
#         <commit-sha> is the deployed git commit (the workflow's github.sha).
#         <deployed-at> is the deploy instant, ISO 8601 UTC.
#         <version> is the Version, such as 0.4.1 (ADR-0042 §15): the Release's tag on
#         production, the last `v*` tag on staging (0.0.0 before the first). The app adds
#         the short commit on staging (App\Support\AppVersion).
#
# This script is the single source of truth for the deploy procedure. The
# six steps below match issue #6 / ADR-0007.
#
# Staging server .env: SESSION_CONNECTION=feedback keeps sessions in the feedback
# database, which this script never resets, so a deploy does not sign testers
# out (#1022, ADR-0029). Production leaves it unset.

set -euo pipefail

ENVIRONMENT="${1:-}"
COMMIT_SHA="${2:-}"
DEPLOYED_AT="${3:-}"
VERSION="${4:-}"

if [[ "$ENVIRONMENT" != "staging" && "$ENVIRONMENT" != "production" ]]; then
    echo "Error: environment must be 'staging' or 'production' (got: '$ENVIRONMENT')" >&2
    exit 2
fi

if [[ ! "$COMMIT_SHA" =~ ^[0-9a-f]{7,40}$ || ! "$DEPLOYED_AT" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$ ]]; then
    echo "Error: pass the commit SHA and the deploy time (got: '$COMMIT_SHA' '$DEPLOYED_AT')" >&2
    exit 2
fi

if [[ ! "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "Error: pass the Version as MAJOR.MINOR.PATCH, such as 0.4.1 (got: '$VERSION')" >&2
    exit 2
fi

# Stormweb's default `php` is 7.4; the app requires 8.4. See CLAUDE.md memory.
PHP_BIN="${PHP_BIN:-/usr/local/php84/bin/php}"
COMPOSER_BIN="${COMPOSER_BIN:-/usr/local/bin/composer}"

ARTISAN="$PHP_BIN artisan"
COMPOSER="$PHP_BIN $COMPOSER_BIN"

echo "==> Deploying to $ENVIRONMENT"
echo "    PHP:      $PHP_BIN"
echo "    Composer: $COMPOSER_BIN"
echo

# Step 1 (rsync) is handled by the workflow itself before this script runs.
# By the time we get here, the build artifact has already landed in the
# project root (staging: with .env / storage/ / bootstrap/cache/ preserved;
# production: in a fresh release folder, linked to shared/ just below).

if [[ "$ENVIRONMENT" == "production" ]]; then
    RELEASE_DIR="$(pwd -P)"
    RELEASES_DIR="$(dirname "$RELEASE_DIR")"
    BASE_DIR="$(dirname "$RELEASES_DIR")"
    RELEASE_NAME="$(basename "$RELEASE_DIR")"

    if [[ "$(basename "$RELEASES_DIR")" != "releases" || ! -f "$BASE_DIR/shared/.env" || ! -d "$BASE_DIR/shared/storage" ]]; then
        echo "Error: production runs from <base>/releases/<name>, beside <base>/shared/.env and <base>/shared/storage (got: $RELEASE_DIR)" >&2
        exit 2
    fi

    if [[ "$(readlink "$BASE_DIR/current" 2>/dev/null || true)" == "releases/$RELEASE_NAME" ]]; then
        echo "Error: releases/$RELEASE_NAME is already live; refusing to deploy over it" >&2
        exit 2
    fi

    # Every release shares one .env and one storage/ (uploads, logs, sessions, the
    # maintenance flag, database snapshots). The artifact's own storage/ is a skeleton.
    echo "==> Step 1b: link shared .env and storage into releases/$RELEASE_NAME"
    rm -rf .env storage
    ln -s ../../shared/.env .env
    ln -s ../../shared/storage storage
fi

echo "==> Step 2: composer install --no-dev --optimize-autoloader"
$COMPOSER install --no-dev --optimize-autoloader --no-interaction

# Profile photos (#233) live on the public disk and are served as static files, so the
# webroot needs the public/storage symlink. The artifact's public/ is replaced on every
# rsync (--delete), which drops the link; recreate it here. Idempotent, and the real
# files under storage/app/public are preserved across deploys. --force replaces a stale
# link left pointing elsewhere. The upload lane is public by design (contrast the gated
# Documents lane, ADR-0003 + amendment).
echo "==> Step 2a: php artisan storage:link"
$ARTISAN storage:link --force

if [[ "$ENVIRONMENT" == "staging" ]]; then
    # Staging is disposable: rebuild + reseed on EVERY deploy, regardless of
    # whether migrations are pending. Seeding must NOT be gated behind pending
    # migrations — a seeder- or demo-data-only change (no new migration) would
    # then silently never reach staging, leaving the DB stale (the empty-org
    # 404). migrate:fresh also heals a drifted ledger that would otherwise wedge
    # the deploy: e.g. a renamed migration (users→members, #133) leaves the old
    # name recorded while the new one re-creates an existing table → "1050 Table
    # already exists". It drops everything and replays the current set cleanly;
    # --seed then repopulates the full demo org + roster (DatabaseSeeder →
    # DemoSeeder). No mysqldump — there is no staging data worth keeping.
    echo "==> Step 3: rebuild the database (staging — disposable, always reseed)"

    # The branded bilingual maintenance page (#1155), pre-rendered and served before
    # the framework boots. --refresh makes the page reload itself; --retry sets
    # Retry-After. No --secret: the repo and its Actions logs are public, so a printed
    # bypass token would leak.
    $ARTISAN down --render="errors::503" --retry=60 --refresh=30

    # Trap so an interrupted rebuild still flips maintenance off.
    trap '$ARTISAN up || true' EXIT

    # The config cache from the previous deploy can predate new settings (the feedback
    # connection, the Feedback token below), so clear it before anything reads config;
    # Step 5 rebuilds it.
    $ARTISAN config:clear

    # Tester feedback (ADR-0029 §1) lives in a second database that deploys never
    # reset: a plain migrate from its own folder, NEVER fresh. Production (Beta) shares
    # this database (ADR-0035 §8, #1186) but staging owns its migrations, so production
    # skips this: every main push reaches staging before any Release tag reaches Beta. It runs before the reseed: staging sessions
    # (SESSION_CONNECTION=feedback) and the saved remember tokens below live in that
    # database (#1022).
    echo "==> Step 3a: php artisan migrate --database=feedback (staging — never fresh)"
    $ARTISAN migrate --database=feedback --path=database/migrations/feedback --force

    # Keep "Remember me" across the reseed (#1022): save each Member's token by email,
    # reseed, then give each token back to the Member with the same email.
    echo "==> Step 3b: save remember tokens, reseed, restore remember tokens"
    # The seed also recreates the staging Feedback token (ADR-0041 §6) from two lines in
    # the staging .env: FEEDBACK_MCP_TOKEN (the secret; empty seeds no token) and
    # FEEDBACK_MCP_NAME (the name its comments are signed with). Set both by hand on the
    # server; the repo is public, so neither is in the code.
    $ARTISAN remember-tokens:save
    $ARTISAN migrate:fresh --seed --force
    $ARTISAN remember-tokens:restore

    $ARTISAN up
    trap - EXIT
else
    # Production: never fresh, never auto-seed — the data is real. Migrate only
    # when something is pending, wrapped in maintenance mode with a snapshot;
    # otherwise take the zero-downtime path.
    echo "==> Step 3: detect pending migrations"
    # `migrate:status` prints a table with "Pending" rows when work is queued.
    # On a virgin DB it prints either "No migrations found" (table exists, empty)
    # or "Migration table not found." to stderr (table doesn't exist yet). Capture
    # stdout+stderr so the virgin-DB branch fires on a fresh production deploy.
    WENT_DOWN=0
    STATUS_OUTPUT=$($ARTISAN migrate:status 2>&1 || true)
    if echo "$STATUS_OUTPUT" | grep -qE '(Pending|No migrations found|Migration table not found)'; then
        HAS_PENDING=1
    else
        HAS_PENDING=0
    fi

    if [[ "$HAS_PENDING" -eq 1 ]]; then
        echo "    Pending migrations detected — wrapping in maintenance mode."

        # Same maintenance page as staging (#1155).
        $ARTISAN down --render="errors::503" --retry=60 --refresh=30

        # Trap so an interrupted migration still flips maintenance off.
        trap '$ARTISAN up || true' EXIT

        SNAPSHOT_DIR="storage/db-snapshots"
        mkdir -p "$SNAPSHOT_DIR"
        TIMESTAMP="$(date -u +%Y%m%dT%H%M%SZ)"
        SNAPSHOT_PATH="$SNAPSHOT_DIR/pre-migrate-$TIMESTAMP.sql"
        echo "==> Step 3a: mysqldump → $SNAPSHOT_PATH"
        # Read DB creds from .env via artisan tinker — avoids parsing .env in shell.
        DB_HOST="$($ARTISAN tinker --execute='echo config("database.connections.mariadb.host");')"
        DB_PORT="$($ARTISAN tinker --execute='echo config("database.connections.mariadb.port");')"
        DB_DATABASE="$($ARTISAN tinker --execute='echo config("database.connections.mariadb.database");')"
        DB_USERNAME="$($ARTISAN tinker --execute='echo config("database.connections.mariadb.username");')"
        DB_PASSWORD="$($ARTISAN tinker --execute='echo config("database.connections.mariadb.password");')"
        mysqldump \
            --host="$DB_HOST" \
            --port="$DB_PORT" \
            --user="$DB_USERNAME" \
            --password="$DB_PASSWORD" \
            --single-transaction \
            --routines \
            --triggers \
            "$DB_DATABASE" > "$SNAPSHOT_PATH"

        echo "==> Step 3b: php artisan migrate --force"
        $ARTISAN migrate --force

        # Stay down until `current` points at the new release (Step 7): the old code
        # must not serve the new schema. The trap above still lifts maintenance on error.
        WENT_DOWN=1
    else
        echo "    No pending migrations — skipping maintenance-mode wrapping (zero-downtime path)."
    fi
fi

# The footer and each Feedback item show the deployed version (#673, #1089).
# config/app.php reads this file, so write it before config:cache bakes it in.
# The rsync --delete drops the previous deploy's copy (it is not in the bundle);
# this writes the new one.
echo "==> Step 4a: write version.json ($VERSION, $COMMIT_SHA, $DEPLOYED_AT)"
printf '{"version":"%s","commit":"%s","deployed_at":"%s"}\n' "$VERSION" "$COMMIT_SHA" "$DEPLOYED_AT" > version.json

echo "==> Step 5: framework caches"
$ARTISAN config:cache
# Locale-aware route cache (mcamara/laravel-localization). The stock route
# cache only registers the default locale, so every `/fr/` route would 404
# (#120). Clear first: the deploy rsync excludes bootstrap/cache/, so a stale
# stock routes-v7.php can otherwise persist and shadow the per-locale files.
$ARTISAN route:trans:clear
$ARTISAN route:trans:cache
$ARTISAN view:cache
$ARTISAN event:cache

echo "==> Step 6: queue:restart (no-op today; correct as queues come online)"
$ARTISAN queue:restart

if [[ "$ENVIRONMENT" == "production" ]]; then
    # The switch: a new link under a temporary name, renamed over `current` in one
    # step, so the document root never points at nothing or at a half-built release.
    echo "==> Step 7: switch current -> releases/$RELEASE_NAME"
    ln -sfn "releases/$RELEASE_NAME" "$BASE_DIR/current.tmp"
    mv -T "$BASE_DIR/current.tmp" "$BASE_DIR/current"

    if [[ "$WENT_DOWN" -eq 1 ]]; then
        $ARTISAN up
        trap - EXIT
    fi

    # Keep the live release and the two newest others (rollback targets).
    echo "==> Step 8: prune old releases (keep 3)"
    ls -1t "$RELEASES_DIR" | { grep -vxF "$RELEASE_NAME" || true; } | tail -n +3 | while read -r OLD; do
        echo "    removing releases/$OLD"
        rm -rf "${RELEASES_DIR:?}/$OLD"
    done
fi

echo
echo "==> Deploy to $ENVIRONMENT complete."
