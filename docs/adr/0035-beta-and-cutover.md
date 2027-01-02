---
status: accepted
date: 2026-10-25
accepted: 2026-10-25
---

# Beta and Cutover: a nightly one-way import, then a domain switch

This ADR replaces [ADR-0006](0006-cutover-strategy.md). It comes from a grilling session on 2026-10-25. ADR-0006 planned a short period of parallel running on staging, followed by one big cutover night. Two things changed since then. Staging now runs `migrate:fresh --seed` on every push ([ADR-0007](0007-dev-staging-deploy-strategy.md)), so it can never hold real data. And the **Legacy app**'s credential is not a password: it is the last 4 characters of the Member's ROM membership number, stored as plain text, with no way to change it. ADR-0006 assumed a migrated password hash.

The new plan puts a **Beta** stage between staging and **Cutover**. During Beta, Members try v2 with real data that is copied from the Legacy app every night. See `GLOSSARY.md` for **Legacy app**, **Beta**, **Cutover** and **Tester**.

## Decision

1. **Four stages.**
    - **Staging.** Invited Members and Testers use fake data. Staging never holds real data. This closes the "staging refresh-from-prod" open question in ADR-0007.
    - **Beta.** Testers use v2 at `beta.dmv-rom.ca` with real data that the import refreshes every night.
    - **Cutover.** v2 becomes the live app at `dmv-rom.ca`.
    - **Archive.** The Legacy app stays reachable at `legacy.dmv-rom.ca`.

2. **Gates.**
    - Staging to Beta: the items in the feature-parity spec are done, and the import runs cleanly against a copy of real data.
    - Beta to Cutover: no open bug blocks Cutover, the import runs cleanly on two nights in a row, and the President approves.

3. **Beta is the production install.** It has its own folder and database on the Stormweb account ([ADR-0002](0002-stay-on-stormweb-shared-hosting.md)). It deploys from `main` through the production path of `scripts/deploy.sh` (no reseed, a database snapshot, then `migrate`) behind an approval step. At Cutover, `dmv-rom.ca` points at this install and `beta.dmv-rom.ca` redirects to it. The production deploy workflow that ADR-0007 deferred must exist before Beta starts.

4. **The import is one-way and idempotent.** It copies the Legacy app into v2. To run it many times has the same effect as to run it once. It runs every night during Beta and one last time at Cutover.
    - **The Legacy app is the system of record during Beta.** Members do real work in the Legacy app only. Nothing goes back from v2 to the Legacy app.
    - **It mirrors deletions.** A row that is gone from the Legacy app is removed from v2.
    - **It overwrites only fields that come from the Legacy app.** A field that exists only in v2 survives every run: a v2 password, the `support_operator` marker, and any later v2-only setting.
    - _(Amended 2026-12-16, [#1114](https://github.com/roytanaka/dmv-rom-v2/issues/1114).)_ **It matches rows by their Legacy key.** A Member is found by their Legacy MemberID, not by email, so an email that Records changes in the Legacy app during Beta updates the same Member. A row that v2 created in an imported table is Beta work and is deleted, Members included. The one exception is the sign-in log, which keeps the rows v2 writes. The Support-operator is a Legacy Member who gets the marker after the first import.
    - _(Amended 2026-12-16, [#1114](https://github.com/roytanaka/dmv-rom-v2/issues/1114).)_ **Paused programs.** ROMWalks, ROMBus, ROMForYou and ROM Travel are paused until 2027-04-01. Their memberships, roles, hours and documents import. Their schedules and bookings do not.
    - _(Amended 2026-12-20, [#1224](https://github.com/roytanaka/dmv-rom-v2/issues/1224).)_ **Legacy access workarounds stay behind.** The Legacy app's behaviour is the source of truth, but its workarounds do not come across. A roster row with the Admin status (StatusID 0) gives access without membership. The import skips it and its roles. An exec position account is a Members row that the Legacy app overwrites to make an exec seat: the title is the first name and ": <officeholder>" is the last name. The import does not make it a Member. Its seats and the Invitations it hosts go to the officeholder, the one Member with that name (a Member in `MembersExec` wins a tie). Its history stays behind: sign-ins, hours, uploads, replies and old sign-ups. The officeholder signs in with their own record. Access to other Groups comes from v2's own tiers.

5. **Documents follow the same rule.** The import copies only files that a Legacy document row refers to (about 4.2k of 19.5k files, [ADR-0030](0030-document-library.md)). It adds new files every night. The copy is also idempotent. Files that no Legacy document refers to have no owner and no access rule, so v2 cannot serve them safely. They stay in the archive. The redirect map for old document links is unchanged ([ADR-0003](0003-document-storage-architecture.md)).

6. **Email on Beta.** Account email sends: password reset and the first sign-in. The daily mail pass (shift reminders and the empty-desk alert) and invitation email are off. A new environment setting controls this. The Legacy app keeps sending its own reminders, so no Member gets the same reminder twice.

    _(Amended 2027-01-02, [#1281](https://github.com/roytanaka/dmv-rom-v2/issues/1281).)_ **Notices and Invitations follow the same setting.** A Member resigned on Beta got a real standing-change email sent to a Chair, because only the daily pass and composer sends checked the setting. Now, while it is on, no Notice is queued: standing changes, intake and mentor Notices, Booking Requests and Confirmations and their copies, Sign-up cancellations and substitutions, the Invitation-full Notice, emailed query results, renewal Notices and the external copies. The action itself still completes. An Invitation send is held like a composer send: the Broadcast record is written and nothing is queued. Nothing is kept to go out later, so turning the setting off at Cutover sends nothing from Beta. Account email, Feedback email and the import report still send.

    _(Added 2026-12-19, [#1117](https://github.com/roytanaka/dmv-rom-v2/issues/1117).)_ **Beta banner.** Every Beta page shows a banner. It welcomes the Tester to Beta, says that Beta is a copy of the Legacy app that is replaced every night and that changes there do not reach the Legacy app, and that real work continues in the Legacy app. It links to a Beta FAQ help article that anyone can read without signing in, so a Member who cannot sign in can still find help. That article is the one exception to [ADR-0025 §1](0025-help-centre.md) (help is for signed-in Members only). The same setting turns the banner on, and it shows on the sign-in page too. _(Amended 2026-12-23, [#1243](https://github.com/roytanaka/dmv-rom-v2/issues/1243).)_ A signed-in Member can close the banner until their next sign-in, because it takes space on every page. The server session keeps this, so the next person on a shared computer still sees the banner. The banner has no close button on the pages a guest sees or on Set password: a person who cannot sign in needs its link to the Beta FAQ.

7. **First sign-in.** A Member signs in to v2 for the first time with their email and the last 4 characters of their ROM membership number. Then they must set a new password.
    - _(Amended 2026-12-19, [#1117](https://github.com/roytanaka/dmv-rom-v2/issues/1117): v2 no longer keeps a separate hash of the 4 characters. The import already stores the whole membership number in plain text for Records ([ADR-0038 §13](0038-records-office-tools.md)), so a hash of part of it protects nothing.)_ While a Member has no v2 password, v2 checks the typed value against the last 4 characters of their stored membership number, without regard to letter case. A number that Records corrects works at once. A Member with no number, or one shorter than 4 characters, uses "Forgot password". Once the Member saves a password, the 4 characters stop working.
    - _(Amended 2026-12-20, people records grill.)_ A v2 password, on Set password, reset or Account settings, needs at least 8 characters, has no composition rules, and is refused when it appears in a known breach list (Laravel's `uncompromised()` check, which sends only a 5-character hash prefix). This follows current NIST advice.
    - _(Amended 2027-01-01, [#1277](https://github.com/roytanaka/dmv-rom-v2/issues/1277).)_ **The breach-list check is removed.** On Beta it refused almost every password Members tried, and Testers found its message confusing at first sign-in, the moment Members most need to succeed. We accept the risk of weaker passwords. The 8-character minimum and the no-composition-rules choice stay. Instead, a live hint under the new password field counts the characters against the minimum and says when the password is long enough.
    - The sign-in form stays one form. A correct challenge signs the Member in and sends every request to a Set password page until they save one. It writes a Sign-in log row. "Remember me" waits until the password is saved.
    - After 10 wrong attempts, the challenge locks for that Member, from any network, until they use "Forgot password". There is no time-out and no unlock for Records. A correct challenge resets the count. _(Amended 2026-12-19, [#1117](https://github.com/roytanaka/dmv-rom-v2/issues/1117): was 5.)_
    - Every failure shows the same message: a wrong password, wrong characters, a locked challenge, an unknown email, or a Member who cannot sign in. A separate "locked" message would tell a stranger that an email belongs to a Member.
    - "Forgot password" works for every Member who can sign in, also before their first sign-in. It is the way in for a locked Member and for a Member whose membership number is missing or wrong. A reset link goes only to a Member who can sign in.
    - _(Amended 2026-12-19, [#1117](https://github.com/roytanaka/dmv-rom-v2/issues/1117).)_ The challenge has no end date. It keeps working after Cutover for any Member who has not chosen a password yet, because some Members sign in only once a year.
    - Every Member who signs in needs a unique email before the first Beta import, not only before Cutover ([ADR-0001](0001-authentication-and-identity.md)). _(Amended 2026-12-16, [#1114](https://github.com/roytanaka/dmv-rom-v2/issues/1114): the email is what a Member signs in with, not how the import matches them (§4).)_ _(Amended 2026-12-19, [#1117](https://github.com/roytanaka/dmv-rom-v2/issues/1117): was "Only the Legacy app's Current, Admin and Security rows sign in. Donors do not sign in to v2.")_ Whoever can sign in to the Legacy app can sign in to v2, on Beta and after Cutover: the Current, Admin, Security and Non-member Category groups (Donor, Guest, Volunteer). Resigned, Withdrawn and Deceased Members cannot. Who uses Beta is controlled by who is told about it, not by an allowlist. What each Member sees follows the access tier of their Category ([ADR-0038 §4](0038-records-office-tools.md)).

8. **Feedback on Beta.** Beta sends Feedback items to the same feedback database as staging. A Beta item records the Tester's real name. Only a **Support-operator** reads Beta items, because their screenshots show real Member data. This amends [ADR-0029](0029-tester-feedback.md). _(Amended 2026-10-27, [ADR-0029 §15](0029-tester-feedback.md): a Tester reads their own Beta items and can comment on them. The app matches the item's stored email to the account's email, not a Member id. Super-tier reads every Beta item and can comment, because they can already see every Member's data. Only the Support-operator changes status or deletes.)_

9. **Cutover day.**
    1. The Legacy app shows a maintenance page. This is host configuration, not a code change.
    2. The final import and file copy run.
    3. Smoke test.
    4. `dmv-rom.ca` points at the v2 install. `beta.dmv-rom.ca` redirects there.
    5. A rollback window of about 4 hours. If a severe problem appears, `dmv-rom.ca` points back at the Legacy app. After the window, v2 is the only live app and problems are fixed forward.
    6. The Legacy app comes back at `legacy.dmv-rom.ca`, behind a server password, on a database user that can only read.

10. **The archive has no end date.** The Legacy app stays reachable as the historical record of the DMV's earlier years. It runs on an end-of-life PHP version with known defects, so it is never open without the server password. The read-only database user stops writes without a change to Legacy code.

11. **Kept from ADR-0006.** A full backup of the Legacy database, the document tree and the v2 database before the maintenance page goes up. No patches to Legacy code at any stage.

## Considered options

- **Parallel running on staging (ADR-0006).** Staging reseeds on every push, so it cannot hold real data for weeks. Testers would only see fake data until Cutover night.
- **Testers enter real work in Beta.** That needs a sync from v2 back to the Legacy app: the dual-write that ADR-0006 rejected. Instead, the nightly import overwrites Beta, and the Legacy app is the system of record.
- **A separate Beta install, and a new production install at Cutover.** It was rejected because Cutover would then be a first deploy. With Beta as the production install, Cutover is a domain switch plus one last import, and Beta tests the production deploy for weeks.
- **An email link for first sign-in, with no 4-digit challenge.** Proof of the inbox is stronger than 4 digits. The challenge was kept because Members already know it from the Legacy app. The per-Member lock and "Forgot password" limit the risk.
- **Keep a keyed hash of the 4 characters** (the 2026-11 import spec). Dropped on 2026-12-19 because the membership number sits in the same table in plain text. A hash would also have needed the import to rewrite it every night.
- **A hint on the sign-in page** ("First time in v2? Use the last 4 characters…"). Rejected: each Member gets detailed instructions separately, and a standing line on the page is clutter that people learn to ignore.
- **A Tester allowlist for Beta.** Rejected: it adds a list that someone has to keep up, and Beta work is overwritten every night anyway.
- **Copy every Legacy file.** Disk space is not a limit. It was rejected because orphaned files have no owner or access rule, and the archive already keeps them reachable.
- **Take the Legacy app offline and archive the database (ADR-0006).** It was rejected so that the Legacy app stays reachable as a historical record.
- **Beta sends no email at all.** It was rejected because Testers then cannot reset a password.

## Consequences

- The import needs a stable key for each Legacy row so that a re-run updates rows instead of adding them. Each imported table needs to know which v2 fields come from the Legacy app. The data-migration spec decides how.
- The daily mail pass and invitation email need an environment check. Today `RunDailyMailPass` and `DrainDeliveries` have none.
- The feedback form needs to work on Beta. Today its routes exist only in `local` and `staging` (ADR-0029 §3).
- The first-sign-in challenge and its per-Member lock are new auth work. The `password` column becomes nullable: empty means the Member has never chosen a v2 password, and the import inserts new Members with none. ADR-0001's email and password model is unchanged after the first sign-in.
- Feature-parity and data-migration specs do not exist yet. Both block Beta.

## Not covered here

- The email to Members that announces Cutover, and the Cutover date. These are operational.
- The rollback runbook: who decides, which command switches the domain, and what counts as severe.
- How each table and field maps from the Legacy app to v2. The data-migration spec covers this.
