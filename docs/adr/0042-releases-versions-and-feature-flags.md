---
status: accepted
date: 2026-12-16
accepted: 2026-12-16
---

# Releases, versions and feature flags on a single trunk

> **Amendment (2026-12-21).** Cutover is `2.0.0`, not `1.0.0` (item 3), so the Version in the footer matches the name v2.

> **Amendment (2026-12-16).** The agent loop of [ADR-0016](0016-autonomous-agent-loop.md) is retired. Items 4 and 16 still name it. Pull requests now come only from the maintainer and Claude sessions.

From a grilling session on 2026-12-15 and 2026-12-16. Once Members use v2 every day, the maintainer and the AI sessions that do most of the coding need to know what shipped when, and Members need to hear about changes they will notice. Every change must land in a **Release**: no fix or chore may ship without being recorded. This ADR moves the repo to a single trunk with **Feature flags**, makes a Release a git tag with a semantic **Version**, builds the release notes from pull request labels, and posts a short summary to News through Claude. It **replaces the branch model of [ADR-0007](0007-dev-staging-deploy-strategy.md)**, **amends [ADR-0016](0016-autonomous-agent-loop.md)** (the loop merges to `main`) and **amends [ADR-0029](0029-tester-feedback.md) §11** (what a Feedback item stamps). See `GLOSSARY.md` for **Release**, **Version**, **Feature flag** and **Release news**.

## Decision

1. **One trunk.** Every pull request merges into `main`. A push to `main` deploys to staging, which still reseeds on every deploy. The `staging` branch is retired. Unfinished work merges behind a **Feature flag** instead of waiting on a branch.

2. **A Release is a tag.** A Release is one tagged commit on `main`, deployed to production. Staging deploys are never Releases.

3. **Semantic Versions, bumped by the labels.** Tags are `vMAJOR.MINOR.PATCH`. The bump comes from the pull requests merged since the last tag: any `feature` makes a minor bump, otherwise a patch. Major bumps are made by hand for milestones: Beta starts at `0.1.0` and Cutover is `2.0.0` ([ADR-0035](0035-beta-and-cutover.md)). Cutover skips `1.x` on purpose: the rebuild is called v2, and the footer should say so. The **Legacy app** stands for `1.x`, and the `2.0.0` release notes say that in one line.

4. **Every pull request has exactly one type label**: `feature`, `fix` or `chore`. A required CI check fails a pull request with none or with more than one. The agent loop and Claude sessions set the label when they open the pull request.

5. **`main` is protected, with no bypass.** Every change reaches `main` through a pull request with green CI and a type label, the maintainer's own included. A direct commit would carry no label and could miss the release notes.

6. **Release notes are generated, never hand-written.** GitHub's generated release notes, grouped by `.github/release.yml` into Features, Fixes and Chores, list every merged pull request with its link. Each pull request links its issue and any ADR. A Claude session may add a short summary at the top. The GitHub Release is the record for the maintainer and for later AI sessions; Members never see Versions.

7. **Cutting a Release.** The maintainer decides when; there is no schedule. A "Cut release" workflow (`workflow_dispatch`, which the maintainer or a Claude session can start) computes the Version, tags `main`, creates the GitHub Release with its notes, and starts the production deploy. The deploy still waits for approval in the `production` GitHub Environment (ADR-0007).

8. **Release news.** After a successful production deploy, a `release-news` skill decides whether the Release has a change Members will notice. If it does, it writes a short plain-language **Post** to All Members, in English only, in the skill's set voice and format, and publishes it through an MCP tool on the app. Fix-only and chore-only Releases get no Post.

9. **News tokens.** The News tool sits behind a Sanctum token with a single `news` ability, separate from the **Feedback token** ([ADR-0041](0041-feedback-mcp-server.md)), and it runs in production. The Post goes out under the token's owner, the person running the session, and only while that person is an **org-wide sender** on that request ([ADR-0040](0040-news-posts-follow-audiences.md)). The app needs no system author and the posting rules are unchanged.

10. **Feature flags with Laravel Pennant.** A flag is checked against the signed-in Member. It can be on for named Members, for the Members of chosen Groups, or for everyone. On staging every flag defaults to on, so Testers see the newest work.

11. **Switching a flag.** An artisan command on the server, and a matching tool on the MCP server, switch a flag. There is no settings page. Each switch is logged with who made it and when.

12. **Every flag names its cleanup issue.** A CI check fails if a flag definition has no issue reference. Once a flag has been on for everyone through one full Release, its issue becomes `ready-for-agent`, and the loop removes the flag and its old code path as a `chore`.

13. **Migrations are additive while their feature is flagged.** Migrations run on every Release whatever the flags say. So while a feature is flagged, its migrations may only add: new tables, nullable or defaulted columns, indexes. Renames and drops wait for the flag's cleanup pull request. The pull request template gets a checkbox for this, and the loop's reviewer checks it.

14. **Fix forward.** A production bug is fixed on `main` and shipped as a patch Release cut from `main`, with unfinished work still flagged off. There are no hotfix branches. When a flagged feature is the cause, switching its flag off comes first.

15. **Feedback stamps the Version and the flags** _(amends ADR-0029 §11)_. On production a Feedback item stores the Version, such as `0.4.1`. On staging, which runs ahead of every Release, it stores the last Version plus the commit, such as `0.4.1+a2b699e`. It also stores which flags were on for that Member. The footer shows the same Version.

16. **When.** The trunk switch and the guardrails (items 1, 4, 5, 12 and 13) start now: `main` is brought level with `staging`, `deploy-staging.yml` triggers on `main`, the agent loop targets `main`, and the labels, label check and branch protection go on. The Cut release workflow, the production deploy, News tokens and the `release-news` skill are built during Beta prep, since nothing can be released before then.

## Considered Options

- **Keep two branches, `staging` → `main` per release** (ADR-0007). Dropped: unfinished work blocks a release unless it waits on a branch, and a promotion pull request hides which changes it carries. Flags let finished and unfinished work share one trunk.
- **Calendar versions** (such as `2027.01.2`). Dropped: the maintainer preferred semantic versions. Readability for people matters little when AI sessions read the tags, and the labels make the bump mechanical.
- **Conventional Commits to classify changes.** Dropped: [docs/conventions.md](../conventions.md) § Git chose descriptive commit subjects on purpose, and squash merges make the pull request the unit of change anyway.
- **Release Drafter or another release action.** Dropped: GitHub's built-in generated notes cover the need with no new dependency.
- **A Post written by hand from a "For members" paragraph.** Dropped in favour of the `release-news` skill posting through MCP, so the step cannot be forgotten.
- **Bilingual release Posts.** Dropped: a Post has one title and one body, and splitting Posts by language is a separate change to News.
- **Hotfix branches cut from the last tag.** Dropped: with flags, `main` is always releasable, and a second line of code is more to keep in step.

## Consequences

- A new first-party package: `laravel/pennant`, with its `features` table in the main database.
- The News tool and, from Beta, the flag tool are the first MCP tools that run in production _(amended 2026-12-29: the Feedback MCP server runs there too, [ADR-0041](0041-feedback-mcp-server.md) §2)_, so their tokens are the first production credentials an AI session holds. Revoke one as with a Feedback token.
- Every pull request costs one label. A pull request that forgets it cannot merge, which is the point.
- A flagged feature's schema reaches production before the feature does, so a half-built feature leaves additive tables or columns that nothing reads until the flag turns on.
