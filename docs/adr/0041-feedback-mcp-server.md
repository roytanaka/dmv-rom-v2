---
status: accepted
date: 2026-12-13
accepted: 2026-12-13
---

# An MCP server for the feedback board, behind Feedback tokens

The Support-operator answers **Feedback items** from a browser: sign in, read the Feedback table, open each item, type replies, change statuses one page at a time. An AI assistant helping with triage has to drive a browser through the same pages, which needs a password sign-in and breaks every time staging reseeds. This ADR gives the feedback board an MCP server that an assistant can reach from the cloud, and the **Feedback token** that opens it (spec #1023). It **amends [ADR-0029](0029-tester-feedback.md) §3 and §7**. See `GLOSSARY.md` for **Feedback token**.

## Decision

1. **One MCP server, served by the app.** `laravel/mcp` serves it at `/mcp/feedback` (`routes/ai.php`) on the existing Stormweb hosting ([ADR-0002](0002-stay-on-stormweb-shared-hosting.md)). MCP over HTTP is plain request and response, so no long-running process is needed. The route sits outside the localized route groups and the `web` middleware: no session, no CSRF.

2. **Every environment, each with its own items** _(amends ADR-0029 §3; amended 2026-12-29)_. The route is registered in every environment, production (**Beta**) included, like the flags server ([ADR-0042](0042-releases-versions-and-feature-flags.md) §11). There is no environment check: the Feedback token (§3) is the only way in. Staging and Beta write to the same feedback database ([ADR-0035](0035-beta-and-cutover.md) §8), but each app reads only its own items (#1186). The Beta endpoint reads only Beta items, and the staging endpoint reads only staging items. _(Was: staging and local only, because the staging endpoint would cover Beta items too. #1186 ended that, so no endpoint could reach Beta items.)_

3. **Feedback tokens.** A Feedback token is a `laravel/sanctum` personal access token with the single `feedback` ability, stored as a hash in the main database. Sanctum reads bearer tokens only, never the session. Every request needs one, and its owner must pass `isSupportOperator()` on that request, read directly and never through a Gate, so super-tier does not get it through `Gate::before` ([ADR-0017](0017-authorization-enforcement.md) §5). Removing the marker stops the owner's tokens at once. Nothing is tied to one person: any Member with the marker can have one.

4. **Signing name.** A Feedback token's name is the name its comments are signed with. It defaults to the owner's full name. On staging the seeded Support-operator is "Support Operator", so the staging token carries the maintainer's real name from configuration, never from code.

5. **Commands, no page.** `feedback:token <email> [--name=]` creates a token, refuses a Member without the marker, and prints it once. `feedback:tokens` lists tokens and `--revoke=<id>` deletes one. Tokens last until revoked. No settings page in this pass.

6. **Staging tokens survive reseeds.** Staging wipes the main database on every deploy. The seeder recreates the Support-operator's token from a secret in the staging `.env` (`FEEDBACK_MCP_TOKEN`, signing name `FEEDBACK_MCP_NAME`), stored only as its hash, so the same secret keeps working. Empty means no token. The repo is public, so the secret is never in the code.

7. **Tools.** `get_feedback` opens one item with its captured context, every comment oldest first, and every image from its screenshots and comments as MCP image content. `list_feedback` lists items by last activity, with the Feedback page's status and type filters. `comment_on_feedback` posts a text comment signed with the token's name, with the usual Follower email (ADR-0029 §15). `set_feedback_status` sets a status, optionally with a comment in the same transaction. A status change alone sends no email.

8. **Status through a token** _(amends ADR-0029 §7)_. The Support-operator may change status through their Feedback token as well as on the website. Deleting items or comments, attaching images, and creating items stay website-only.

9. **One code path.** Comment saving, Follower email and status changes run through one shared action that both the website controllers and the MCP tools call, so the two cannot drift apart.

10. **Last activity and the flag.** Feedback items gain a last activity time (create, every comment, every status change), which `list_feedback` filters and sorts by. A Tester comment on a Fixed, Won't fix or Duplicate item does not reopen it: the item is flagged until the Support-operator sets a status or replies. The website does not show the flag in this pass.

11. **Audit log.** Each comment and status change made through a token is recorded in a table in the feedback database (token id and name, owner name, item number, the comment id or old and new status, time). Names are plain text with no link into the main database (ADR-0029 §2). It shows on no page. Testers see nothing that marks a token reply as different.

## Considered options

- **Drive the website with a browser.** The status quo: slow, needs a password sign-in, and breaks on every staging deploy.
- **A Feedback token stored in the feedback database**, so it survives reseeds on its own. Dropped: it would need its own token guard instead of Sanctum's, and the recreate-from-secret seeder step gives the same result.
- **An endpoint on the production install too.** First dropped, because staging read the whole shared feedback database. Adopted 2026-12-29 (§2), after #1186 limited each app to its own items.
- **Let the staging endpoint read Beta items** (2026-12-29). Dropped: Beta items hold real Member data, and staging must never load them (#1186).
- **OAuth for the MCP client.** Dropped for now: it needs `laravel/passport` and a consent flow, for one operator who can paste a token.

## Consequences

- Two new first-party packages: `laravel/mcp` and `laravel/sanctum`. The `personal_access_tokens` table lives in the main database.
- A leaked token reaches only the feedback board of the app that issued it, and only while its owner is the Support-operator. Revoke it with `feedback:tokens --revoke`.
- A Beta token reads real Member data: names, emails and screenshots. An AI session that holds one sees that data, and nothing from it goes into the public repo.
- Staging and Beta need one token each. The Beta token is created once with `feedback:token`. It lasts across Releases and the nightly import, which does not touch `personal_access_tokens` and keeps each Member's id. `FEEDBACK_MCP_TOKEN` stays out of Beta's `.env`: only the staging seeder reads it.
- Super-tier Members who are not the Support-operator get no token access, unlike the Feedback page, where they read every item.
