# Production deploy and rollback

Production is the Beta install at `beta.dmv-rom.ca` until Cutover, when `dmv-rom.ca` points at the same install ([ADR-0035](adr/0035-beta-and-cutover.md) §3). A Release tag deploys it through `.github/workflows/deploy-production.yml`, after approval in the `production` GitHub Environment ([ADR-0042](adr/0042-releases-versions-and-feature-flags.md) §7). `scripts/deploy.sh` is the procedure.

## Server layout

On the Stormweb account (DirectAdmin), `~/domains/beta.dmv-rom.ca/`:

| Path                             | What it is                                                                                                              |
| -------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| `releases/<version>-<shortsha>/` | One folder per deploy. The deploy keeps the live one and the two newest others.                                         |
| `shared/.env`                    | The production settings. Every release links to it. Never in git.                                                       |
| `shared/storage/`                | Uploads, logs, sessions, the maintenance flag, database snapshots (`storage/db-snapshots/`). Every release links to it. |
| `current`                        | Symlink to the live release, such as `releases/0.1.0-a2b699e`.                                                          |
| `public_html`                    | The subdomain's document root: a symlink to `current/public`.                                                           |

A deploy rsyncs into a new release folder, which is not live, runs `composer install`, migrations and the caches there, and then switches `current` in one step (`ln -sfn` to a temporary name, then `mv -T`). Pending migrations put the site behind the maintenance page until the switch, with a `mysqldump` first. Without pending migrations, visitors see no downtime.

PHP caches resolved paths for up to two minutes (`realpath_cache_ttl`), so for a short while after a switch some requests can still run the previous release. Both releases share the database and storage, so this is harmless.

## Deploy

1. Cut a Release: Actions › **cut-release** › **Run workflow** on `main`, or `gh workflow run cut-release.yml` (add `-f version=2.0.0`, `-f major=true` or `-f dry_run=true`). It bumps from the last tag by the merged pull requests' labels (minor for any `feature`, else patch), refuses when nothing merged, tags `main`, creates the GitHub Release with grouped notes and starts `deploy-production.yml` for the tag. A **Version** typed by hand wins over the bump; Beta's first is `0.1.0`, Cutover is `2.0.0` (type it; the major switch would give `1.0.0`). Add a line to the `2.0.0` release notes saying `1.x` was the Legacy app. **Dry run** shows the Version and the pull requests without tagging.
2. Approve the deploy in the run's `production` environment.
3. The run ends with a smoke check of `https://beta.dmv-rom.ca/`.

Without the Cut release workflow, push a `vX.Y.Z` tag on `main`, or run the deploy by hand for a tag: `gh workflow run deploy-production.yml --ref v0.1.0`. That makes no GitHub Release.

## Rollback

Who decides: the maintainer. Roll back when a Release breaks something that switching a flag off does not fix ([ADR-0042](adr/0042-releases-versions-and-feature-flags.md) §14: switch the flag off first, then fix forward).

Over SSH:

```
cd ~/domains/beta.dmv-rom.ca
ls -lt releases/                 # newest first
readlink current                 # the live one
ln -sfn releases/<previous> current.tmp && mv -T current.tmp current
```

The switch takes effect at once. The previous release's caches are still in its folder.

**If the bad Release ran migrations**, the database is ahead of the previous code. Migrations only add while a feature is flagged, so the previous code usually runs fine on the newer schema. If it does not, restore the snapshot taken just before the migration:

```
ls -t shared/storage/db-snapshots/ | head -1
mysql -u <DB_USERNAME> -p <DB_DATABASE> < shared/storage/db-snapshots/<that file>
```

A restore loses every change made since the snapshot. On Beta that is only Tester work, which the nightly import overwrites anyway.

Then fix forward on `main` and cut a patch Release.

## Feedback

Beta runs the Feedback tool (#1186, [ADR-0035](adr/0035-beta-and-cutover.md) §8) on the **same feedback database as staging**. Each item records the environment that sent it, and each app reads only its own items, so Beta items (real Member data) never show on staging. `shared/.env` points the feedback connection at staging's database, with the same values as the staging `.env`:

```
FEEDBACK_DB_HOST=localhost
FEEDBACK_DB_PORT=3306
FEEDBACK_DB_DATABASE=dmvromca_v2_feedback
FEEDBACK_DB_USERNAME=<staging's FEEDBACK_DB_USERNAME>
FEEDBACK_DB_PASSWORD=<staging's FEEDBACK_DB_PASSWORD>
```

Optional: `FEEDBACK_NOTIFY_ADDRESS` emails each new Beta item there (ADR-0029 §16). Leave out `FEEDBACK_MCP_TOKEN` and `SESSION_CONNECTION=feedback`: only the staging seeder uses the token, and Beta keeps its sessions in its own database.

Staging's deploy runs the feedback migrations; production's never does. On Beta, a Tester reads their own items, super-tier reads every Beta item, and only the Support-operator (`members:grant-operator`) changes status or deletes.

### Feedback MCP server

Beta serves the feedback MCP server at `https://beta.dmv-rom.ca/mcp/feedback` ([ADR-0041](adr/0041-feedback-mcp-server.md)). It reads only Beta items. `.mcp.json` lists it as `dmv-feedback-beta`, without a token, because the repo is public. Set it up once:

1. Make sure that your Beta account has the Support-operator marker (`members:grant-operator`).
2. Create a Feedback token over SSH. The command prints the token once, on the last line:

    ```
    cd ~/domains/beta.dmv-rom.ca/current && /usr/local/php84/bin/php artisan feedback:token <your Beta email>
    ```

3. For local Claude Code, run this in the repo folder. Local scope keeps the token out of the repo and overrides the entry in `.mcp.json`:

    ```
    claude mcp add --scope local --transport http dmv-feedback-beta https://beta.dmv-rom.ca/mcp/feedback --header "Authorization: Bearer <token>"
    ```

4. For cloud sessions, add a network secret for `beta.dmv-rom.ca` to the cloud environment. Set the header to `Authorization` and the value to `Bearer <token>`.
5. Ask Claude to list the Beta feedback. Check that no staging items show.

The token lasts until you revoke it. `feedback:tokens` lists the tokens, and `feedback:tokens --revoke=<id>` deletes one.

### PostHog MCP server

PostHog's hosted MCP server lets Claude query DMV's PostHog project (page views on Beta) from this repo. `.mcp.json` lists it as `dmv-posthog`, without a key, because the repo is public. The server routes to the EU region by the key's account, so the URL is the same for EU projects. Set it up once:

1. Sign in to EU PostHog with the DMV account and create a personal API key with the **MCP Server** preset (Settings › Personal API keys). Scope it to the DMV project only. Copy the key once.
2. For local Claude Code, run this in the repo folder. Local scope keeps the key out of the repo and overrides the entry in `.mcp.json`:

    ```
    claude mcp add --scope local --transport http dmv-posthog https://mcp.posthog.com/mcp --header "Authorization: Bearer <key>"
    ```

3. For cloud sessions, add a network secret for `mcp.posthog.com` to the cloud environment. Set the header to `Authorization` and the value to `Bearer <key>`. The environment must also allow the host `mcp.posthog.com`.
4. Ask Claude how many page views Beta had this week. Check that the answer comes from the DMV project.

Revoke the key in PostHog to cut off access. A key scoped to one project can't reach any other project in the account.

## Scheduler

**Human step, once per environment, staging first.** One cron line per environment folder runs the Laravel scheduler every minute ([ADR-0024](adr/0024-emailing-model.md) §10). The deploy scripts do not add it: add it by hand in DirectAdmin › **Cron Jobs**, with the full PHP 8.4 path (the host's default `php` is 7.4). Everything else, the Drain (`mail:drain`) included, is scheduled in `routes/console.php`.

Staging:

```
* * * * * cd /home/dmvromca/domains/staging.dmv-rom.ca/dmv-rom-v2 && /usr/local/php84/bin/php artisan schedule:run >> /dev/null 2>&1
```

Beta (production):

```
* * * * * cd /home/dmvromca/domains/beta.dmv-rom.ca/current && /usr/local/php84/bin/php artisan schedule:run >> /dev/null 2>&1
```

On Beta, `cd current` resolves the symlink each minute, so the line never needs to change after a deploy. The same line runs the nightly `legacy:import` at 04:30 when `LEGACY_IMPORT_ENABLED=true`. Staging keeps `MAIL_MAILER=log`, so its Drain runs without sending real mail.

To check a line works, wait two minutes and open Officer Tools › **Site status** › Mail (super tier): "Scheduler last ran" should be under a minute old.

## Sentry: the heartbeat and crash reports

Sentry ([ADR-0024](adr/0024-emailing-model.md) §10) gets every reported exception from the app, with email addresses scrubbed out, and runs the cron monitor `mail-drain`. The Drain checks in at the start and end of every pass; when a check-in is more than two minutes late, Sentry emails the developer. That is how a dead cron line is noticed from outside the host. Sentry is off wherever `SENTRY_LARAVEL_DSN` is empty, which is every local and test run.

**Account:** the Sentry organization (`rom-dmv`) belongs to dev@dmv-rom.ca, the shared developer address. Sign in with it, not a personal account.

**Human step, once per environment, staging first:**

1. In Sentry, create one Laravel project for the app. Both environments share it; Sentry tells them apart by `APP_ENV`.
2. Copy the project's DSN (Settings › Client Keys).
3. Add it to the environment's `.env` (staging: `~/domains/staging.dmv-rom.ca/dmv-rom-v2/.env`; Beta: `~/domains/beta.dmv-rom.ca/shared/.env`):

    ```
    SENTRY_LARAVEL_DSN=<the DSN>
    ```

4. In the app folder, rebuild the config cache and send a test event:

    ```
    /usr/local/php84/bin/php artisan config:cache
    /usr/local/php84/bin/php artisan sentry:test
    ```

5. Within two minutes the `mail-drain` monitor appears in Sentry › Crons, created by the first check-in. Set its alert to email you.

The daily pass is not monitored: a dead scheduler trips the Drain's monitor, and a daily pass that throws reports as an error.

## PostHog: page views and clicks

PostHog ([ADR-0045](adr/0045-anonymous-page-view-analytics.md)) records page views and clicks on Beta, each signed-in Member by Member ID with their Category, officer and super-tier flags. Session recording is off. It is off wherever `POSTHOG_KEY` is empty, which is every local and test run and staging. Staging stays off, so test clicks don't mix with real use.

**Account:** the PostHog organization belongs to dev@dmv-rom.ca, the shared developer address. Sign in with it, not a personal account.

**Human step, once, Beta only:**

1. In PostHog, create a project for the app in the **EU** region.
2. Before anything else, open the project's settings and turn on **Discard client IP data**. PostHog then stores no IP address with any event.
3. Copy the project's API key (it starts `phc_`; Settings › Project › Project API key). It is a public key: it lets anyone send events, not read them.
4. Add it to Beta's `~/domains/beta.dmv-rom.ca/shared/.env`:

    ```
    POSTHOG_KEY=<the project API key>
    ```

    `POSTHOG_HOST` defaults to `https://eu.i.posthog.com`; leave it out.

5. In `~/domains/beta.dmv-rom.ca/current`, rebuild the config cache:

    ```
    /usr/local/php84/bin/php artisan config:cache
    ```

6. Open any Beta page, then check PostHog › Activity: a `$pageview` arrives within a minute, with `route` and `locale`, on a person whose distinct ID is your Member ID.
