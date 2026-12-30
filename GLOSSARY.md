# DMV-ROM

Volunteer management for the Department of Museum Volunteers at the Royal Ontario Museum. The app supports ~500 bilingual (EN/FR) members who staff tours, programs, and committees. This document is the canonical glossary for domain terms — when language in the codebase, ADRs, or issues drifts, this file is the tiebreaker.

## Language

**Member**:
A person who belongs to the Department of Museum Volunteers and uses the app — the canonical identity of the system (the `members` table, model `Member`). A Member _has memberships_ in Groups; "Member" is the person, never the join-row (see **Membership**).
_Avoid_: Volunteer (the department's name contains "Volunteers," but the person/identity term is **Member**), user (too generic; survives only as the framework concept — `Auth::user()` returns a `Member`).

**Membership**:
A Member's join-row in a **Group** — carrying that Member's status within the Group and the **role(s)** they hold there. A Member may hold many memberships; each is scoped to exactly one Group.
_Avoid_: reusing **Member** for this (the person is the Member; the relationship is the Membership). "Group member" is fine prose for a person in a Group, but is never the schema name for the identity.

**Position** (on a Membership):
Optional free text on a **Membership** that says, in the Group's own words, what the Member does there, for example "Representing Gallery Interpreters" on a council (#1004). Shown beside the role(s) on the Members tab. The Leadership card of a Group with an Executive list (Legacy's `<symbol>Exec`, the top-level committees) lists the Members with a Position, one row per position (#1238). Any other Group, such as a Legacy sub-committee, lists only its Chairs, each under their Position if they have one: there Position is free text that often names a Friends group or a trip, and Legacy treats only its Chairs as leaders (#1253). It grants nothing: no authorization check reads it.
_Avoid_: confusing it with a **role** (a closed permission set), a board position (a history on the Member, not a Membership), or the legacy scheduling "position" (a **shift kind**).

**Category** (of a Member):
A Member's standing in DMV _as a whole_ — Active, Sustaining, Honorary, Provisional, Pre-active, LOA, Resigned, Withdrawn, Deceased, and the non-member standings Donor, Guest, Volunteer, Admin and Security. Lives once on the `members` record and sets the base access tier (Full / Limited / None) and whether the Member can sign in: every Category but Resigned, Withdrawn and Deceased can, as in the **Legacy app**. **Independent of the per-Group status a Membership carries** — a Member can be DMV-wide Active yet on leave from one Group. A Category changes only through a **Category history** entry. Resigned and Withdrawn carry a **departure reason**. See [ADR-0038](docs/adr/0038-records-office-tools.md).
_Avoid_: conflating with a **Membership**'s within-Group status; they are different facts set by different officers. And the Legacy app's eighteen reason-coded categories: a reason is a field beside the Category, not a Category.

**Category group**:
The coarse bucket a **Category** falls in, derived and never stored: Current, Resigned, Deceased, Admin, Non-member, Security. **Past** is a Resigned or Deceased Member whose personal data was removed. The **Member lists** filter on it.
_Avoid_: "status" (that is a Membership's within-Group fact) and the Legacy app's `Category_Group` letter codes.

**Category history**:
The dated list of a Member's **Category** changes, one entry per change: the category and the date it took effect. The newest entry is the Member's Category. **Reinstate** adds two entries, Reinstate then Active.
_Avoid_: reading it for **Service awards**; awards run on the entry year and the last award year, never on this list.

**Departure reason**:
Why a Member left, recorded beside a Resigned or Withdrawn **Category**: family, job, health, moved, none given, age, schedule, stopped, other, involuntary. An **Applicant** marked Incomplete carries one too.
_Avoid_: folding the reason into the Category name.

**Member record**:
A Member's full DMV record as the Records office sees it: identity, contact, address, ROM **membership number** and expiry, the **paid-through year**, entry year, **Service awards**, emergency contact, languages, **notes**, the **Category history**, board positions and **Memberships**. Read and edited by **member administration**; a Member edits only their own contact fields, expiry, photo, skills and the **Renewal** form.
_Avoid_: "profile" (that is the Member's own Account settings view) and the **Directory** row (read-only, no contact fields).

**Emergency information**:
The one list **Security** reads: every Current Member's name, phones, and emergency contact name and number. Read-only, opened by Security and by **member administration**. It is how the ROM security desk reaches a Member's family in an emergency; Security sees no other contact details.
_Avoid_: the **Directory** (no contact fields) and "Who's Who" (the legacy screen name).

**Add donor**:
A Friends Group's Secretary or Chair putting a person on the Group's roster as a **Donor**. It finds an existing person first, so nobody is entered twice, and creates a new Member with Category Donor only when none matches.
_Avoid_: reading it as a gift being recorded; it adds a person.

**Donation**:
A gift recorded on a **Membership** in a Friends Group: a date and an optional amount. The newest is the Member's Last donation for that Group. Any standing can carry Donations, not only a **Donor**.
_Avoid_: reading a Donation as what makes someone a Donor; that is the Category and the standing.

**Member list**:
One of seven Records office rosters under **Officer Tools** → Members: Current, Resigned, Past, Deceased, Admin, Donors, Applicants. Each is a **Category group** or, for Donors, one Category; Applicants lists **Applicants**. Each has the row actions the Legacy app gave it, Current and Resigned have Send email, and Current has **Add member**, which can create a person in any Category.
_Avoid_: the **Directory**, which is for every Member and never an editing surface.

**Membership number**:
A Member's ROM membership card number, with its expiry date or "Life". Records-only field-visibility tier. Its last four characters are the Legacy app's password and what a Member types at their **First sign-in** ([ADR-0035 §7](docs/adr/0035-beta-and-cutover.md)), so it is never a **Saved query** output field.
_Avoid_: "Museum ID" (the legacy column name) and "member ID" (the row key).

**Paid-through year**:
The last year for which a Member's DMV dues are paid, typed by **member administration** after the money arrives. A **Renewal** year after the paid-through year means renewed and not yet paid. It is what turns the renewal link off.
_Avoid_: "fees year" (the legacy column) and reading it from any payment system; nothing comes back from the ROM's payment page.

**Notes** (on a Member record):
A dated log on the **Member record** that **member administration** adds to. Each entry carries the date and the author; earlier entries are never edited.
_Avoid_: "comments" (the legacy column) and treating it as a message to the Member.

**Service award**:
A years-of-service award recorded by hand on the **Member record**: the list of awards given (5 to 60 years), the last award year, and the next award year, which is last + 5, or entry year + 5 when the Member becomes Active.
_Avoid_: computing it from hours or from the **Category history**.

**Reinstate**:
The Records office action that returns a Resigned Member to Active: two **Category history** entries and the Member's access reopened. Sends nothing.
_Avoid_: "reactivate" and editing the Category by hand.

**Remove personal data**:
The Records office's yearly privacy action: for every Resigned or Deceased Member whose status date is before a chosen year (default seven years back), blank contact details, membership number, experience, skills, languages, photo and notes, and mark the personal data as removed. Name, **Category history** and **Hours records** stay. It also deletes **Applicants** older than that year. Typed confirmation, logged.
_Avoid_: "delete" (Delete removes the whole Member, and only on Past, Deceased and Admin) and "anonymise" (the name stays).

**Saved query**:
A named filter over Member data, kept by **member administration**: up to ten clauses of field, operator and value joined by AND or OR, over the **Member record**, Memberships, board positions and the **Category history**, with one sort field. A run lists the matching Members with Send email, CSV, **Labels** and Email results.
_Avoid_: "report" (the two hours reports are reports; a query is a filter the office keeps) and storing it as SQL.

**Labels**:
A print-styled page of a **Saved query**'s result in the Avery 5160 grid, three by ten, name and mailing address.
_Avoid_: "PDF".

**Applicant**:
A person who has applied to volunteer and is not yet a Member: their own record, with contact fields, the ROM **membership number**, languages, a mentor, a placement **Group**, and an **Applicant status**. Administered by the Group that holds the **`applicants` Stewardship** (Membership today). Accept creates a Provisional Member from it. See [ADR-0038 §8](docs/adr/0038-records-office-tools.md).
_Avoid_: "pre-active Member" (an Applicant is not in the Members table, the **Directory**, any **Audience** or sign-in) and "candidate".

**Applicant status**:
Where an **Applicant** is in intake: New, Assigned for interview, Accepted, Placed, Yellow card completed, Ready to go active, Incomplete. The status date moves on every change. Accepted and Placed trigger accept; Placed, Yellow card completed and Incomplete each send a **Notice**.
_Avoid_: a Member **Category** (an Applicant has none until accepted).

**Applicant code**:
The one shared code, with a publish flag and an expiry date, that the holder's Chair sets so the sign-in page shows the public application form. Checked before any Applicant row exists.
_Avoid_: "promo code" (the legacy name) and per-person codes.

**Renewal**:
A Member's yearly four-step pass: code of conduct, the renewal form (membership number, expiry, contact fields, placements, emergency contact, the Category and fee chosen), skills, then the payment page with the ROM's payment link and cheque instructions. It records the renewal year and status; the **paid-through year** is recorded later by **member administration**. See [ADR-0038 §9](docs/adr/0038-records-office-tools.md).
_Avoid_: "membership renewal" without saying which: the ROM membership (card expiry) and the DMV renewal (dues) are two different things.

**Renewal settings**:
The Records office page that drives a year's **Renewal**: the show flag, the renewal year, the send dates, the opening message and the two reminder texts for Active and for Sustaining Members, and the Sustaining attachment. Edited once a year by **member administration**.
_Avoid_: "renewal control" (the legacy table) and putting it under **DMV Settings** (that is the super-tier's page).

**Renewal reminder**:
An automatic mail from the daily pass to each Active or Sustaining Member not yet paid for the renewal year: the optional **opening message** on the send date (open a week; blank sends none), the first reminder once on or after the send date plus six weeks, the second at ten weeks, which closes a week later. A window with a sent record, like a **Reminder**. Its sibling the **ROM-expiry notice** goes every second month to Members whose ROM card has expired. Both off during Beta.
_Avoid_: "fees not paid" (the legacy name of the expiry notice, which is not about dues), "renewal notice" for the opening message (a **Notice** is fired by an event), and an exact-day match.

**Sign-in log**:
One row per sign-in: Member, time, IP address, user agent. After a year the IP address and user agent are blanked; the row stays for statistics and "last sign-in". Read by **member administration**.
_Avoid_: "audit log" (it records sign-ins, not changes) and keeping the IP forever.

**First sign-in**:
A Member's first sign-in to v2, with their email and the last 4 characters of their **Membership number**, the same characters they use in the **Legacy app**. Then they must choose a new password before they do anything else. After 10 wrong tries it stops working for that Member until they use "Forgot password". It keeps working after **Cutover** for any Member who has not chosen a password yet ([ADR-0035 §7](docs/adr/0035-beta-and-cutover.md)).
_Avoid_: "legacy password", "PIN" and "4-digit code" (the characters are not always digits), "first login".

**Officer**:
A Member who holds at least one authority-bearing **role** (Chair, Secretary, Scheduler, Booker, Statistician, Vetting, Librarian, Treasurer) in a given **Group**. Always **per-Group** — a Member can be an officer of one Group and an ordinary member of another; there is no global officer status. A departed Membership (Resigned or Deceased) holds no role: resigning or dying removes the roles, and reinstating brings none back. See [ADR-0011](docs/adr/0011-authorization-model.md).
_Avoid_: using "officer" as an org-wide rank or as a synonym for the all-DMV grant (that is the **super-tier** — see **Admin**). On screen, a Group's officers together are its **Executive**.

**Executive** (of a Group):
Every membership in present standing that holds a **role** in a given **Group**, taken together: the screen word for that Group's **Officers**, as Adrian says it. "Gallery Interpreters Executive" is a set of people, not a Group.
_Avoid_: "officers" on screen, and confusing a Group's Executive with **DMV Executive**, which is a Group of its own.

**DMV Executive**:
A specific **Group** (Kind: standing committee) — DMV's top governance body, one committee under the DMV root. Its leadership offices (President, VP1, VP2) are the Members seeded into the **super-tier**, but "Executive" names the _Group_, not the grant.
_Avoid_: equating "DMV Executive" with all-DMV access (that is the super-tier), or treating it as the org root (the root Group is DMV itself). And reading it as DMV's **Executive** (DMV's own role holders), which is a different set.

**Admin** (disambiguated — never use the bare word):
"Admin" means three different things; use the precise one:

- **Super-tier** — the single org-wide "see and do everything" grant, seeded with President / VP1 / VP2 (a flag on the Member; [ADR-0011](docs/adr/0011-authorization-model.md)).
- **Member administration** — managing member records and all-DMV reports; authority comes from holding a **role in the Records Group** (a stewardship), not a flag.
- **Group administration** — creating, configuring and archiving **Groups** and assigning **Stewardships**, from **DMV Settings**; a **super-tier** power, except that a Group's Secretary or Chair administers the structure and roster of its **sub-groups** ([ADR-0036](docs/adr/0036-group-administration.md) §11).
- **Support administration** — a maintainer administering data or impersonating for support; the explicit `initiate-support-session` permission ([ADR-0009](docs/adr/0009-user-switching-and-support-impersonation.md)), deliberately _not_ super-tier.
  _Avoid_: "admin" unqualified; admin-ness is a role or grant, never a membership standing.

**Directory**:
The org-wide, read-only roster of **Members** — every Member whose DMV-wide **Category** grants a listing (Active, Honorary, Sustaining, LOA), shown to any logged-in Member at `/directory`. Each row carries avatar, name, **Group** memberships, and standing — but never contact details (email/phone are a profile-only concern, gated by `viewContact`). The departed (Resigned/Withdrawn/Deceased) and the not-yet-activated (PreActive/Provisional) are excluded.
_Avoid_: treating the Directory as a member-administration or editing surface — it is read-only; managing member records is a separate authority (see **Admin** → member administration).

**Field-visibility tier**:
Which viewers a **Member** field reaches, enforced once in `MemberResource` ([ADR-0017 §6](docs/adr/0017-authorization-enforcement.md)) as an allowlist. Three tiers: **always-public** (name, photo, standing, Groups/roles — any logged-in Member); **peer-visible** (email + the three phones, gated by `viewContact`); and **Records-only** (the Member themselves, Records/member-administration, and super-tier — never a peer, even one who passes `viewContact`). The **home address** and a Member's **skills** are Records-only: the address is gated behind `viewAddress`, while skills are simply never added to any peer-visible payload (absent from `MemberResource` entirely) and surface only on the owner's own Skills settings page (#232, #247).
_Avoid_: calling Records-only fields "private" as if self-only — the Member's own record, Records, and super-tier all read them; only _peers_ are excluded. And a blocklist framing — the tier is an allowlist, so a new field is non-public until deliberately exposed.

**Login**:
The act of authenticating into the app with email + password. The only authentication flow in the rebuild.

**Impersonation**:
Acting as another **Member** via `Auth::login`. Two variants, distinguished by _depth_, not just environment: **become** — full login-as, the operator _is_ the other Member (the non-production dev **Role-switcher**); and **view-as** — read-mostly, consented, audited (the future production **support administration** tool, [ADR-0009](docs/adr/0009-user-switching-and-support-impersonation.md)). "Impersonation" is the umbrella; become / view-as is the safety axis.
_Avoid_: using "impersonation" to mean the production tool only — it covers both; name the variant when the depth matters.

**Persona**:
A curated, seeded, catalogued identity that exists only to be impersonated for dev/QA — realistic name and email, but fictional. Personas cover every authorization gate and membership standing so the whole authorization surface can be walked from the **Role-switcher**. They live in a code **persona catalogue** (the single source for seeding them, listing them in the switcher, and the impersonation allowlist), not behind a database flag. See [ADR-0009](docs/adr/0009-user-switching-and-support-impersonation.md).
_Avoid_: calling bulk-roster filler Personas — those are ordinary seeded Members; a Persona is specifically a catalogued impersonation target.

**Role-switcher**:
The non-production dev toolbar (`local`/`staging` only) that lets a **Support-operator** **become** a **Persona** to exercise role-gated behaviour and UX fast. Presentation over a server-driven prop; the environment boundary — not the toolbar's visibility — is the security control ([ADR-0009](docs/adr/0009-user-switching-and-support-impersonation.md)).
_Avoid_: "user switcher" (ADR-0009's older name) and conflating it with the production **view-as** support tool; the Role-switcher does full **become** on **Persona** data only. Note the operator is a **Support-operator**, _not_ super-tier (the two were split — see below).

**Support-operator**:
The maintainer capability to _operate_ the **Role-switcher** — a `support_operator` marker on **Member** (`isSupportOperator()`), deliberately **separate from super-tier**: running the switcher is a maintainer power, not a President's org authority, so a super-tier executive is _not_ an operator unless independently marked one. Read as a **direct predicate, never a Laravel gate** — [ADR-0017 §1](docs/adr/0017-authorization-enforcement.md)'s `Gate::before` grants super-tier every ability, so a gate-backed check would hand impersonation straight back to super-tier ([ADR-0009](docs/adr/0009-user-switching-and-support-impersonation.md) amendment; [ADR-0017 §5](docs/adr/0017-authorization-enforcement.md)). Distinct too from the production tool's `initiate-support-session` permission — two tools, two gates.
_Avoid_: equating it with super-tier or bare "admin"; it confers no org authority, only operating the dev switcher.

**Return to impersonator**:
The Role-switcher's escape hatch back to the original operator, from any impersonated Persona. Keyed on the operator id stored in the session at the start of impersonation, so it works regardless of the impersonated Persona's tier.
_Avoid_: "return to super" — the mechanism keys on the stored impersonator id, not on tier; and the operator is the **Support-operator** who began the session, who is deliberately _not_ super-tier (that split is the point — [ADR-0009](docs/adr/0009-user-switching-and-support-impersonation.md)).

**Tester**:
A person trying out the app before **Cutover**, on staging or **Beta**, and sending **Feedback items**. On staging, a Tester is known by the name they type, not by the account they log in with: testers share seeded logins and switch **Personas**, so the account says nothing about who they are. On Beta, a Tester signs in as themselves.
_Avoid_: using "Member" or "user" for this person — the Member on the request may be a **Persona** the Tester is impersonating.

**Feedback item**:
One thing a **Tester** sends from staging or **Beta**: a bug, a feature request, a translation problem, a legacy feature that is missing, something confusing, or other. On staging, every Tester can read every Feedback item and comment on it. Beta items can show real Member data: a Tester reads only their own, super-tier reads all of them, and only the **Support-operator** sets status or deletes.
_Avoid_: "report" (taken by Officer reports and the post-shift report), "issue" and "ticket" (GitHub issues, where the work is tracked), "bug" for the whole set (a bug is one type).

**Follower**:
An email address that gets an email when a **Feedback item** gets a new comment. A status change alone sends nothing. A **Tester** becomes a Follower by ticking a box when they send the item or comment on it, and stops with the link in any of those emails. On staging the Tester types the address; on **Beta** it is their account's email.
_Avoid_: "subscriber", "watcher"; "notification" (retired); calling these emails **Notices** (a Notice goes to Members about Members, a Follower is only an address).

**Feedback token**:
A token a **Support-operator** creates so an assistant can read and triage **Feedback items** through the feedback MCP server. It reaches only the feedback board, carries the name its comments are signed with, lasts until revoked, and stops working as soon as its owner loses the Support-operator marker ([ADR-0041](docs/adr/0041-feedback-mcp-server.md)).
_Avoid_: "API key", "access token" (too broad: it opens nothing else in the app).

**Legacy app**:
The old DMV-ROM app that this rebuild replaces. It is the system of record until **Cutover**, and afterwards a read-only archive ([ADR-0035](docs/adr/0035-beta-and-cutover.md)).
_Avoid_: "v1" and "the old site" in docs; "legacy" alone when the Legacy database or Legacy code is meant.

**Beta**:
The stage before **Cutover** when **Testers** use the production install of v2 with real data that is copied from the **Legacy app** every night. Work done only in Beta is overwritten by the next copy ([ADR-0035](docs/adr/0035-beta-and-cutover.md)).
_Avoid_: "early access", "pilot", "early adopters" for the people (they are **Testers**).

**Cutover**:
The one-time switch that makes v2 the live app at the main domain and turns the **Legacy app** into an archive ([ADR-0035](docs/adr/0035-beta-and-cutover.md)).
_Avoid_: "launch", "go-live", "migration" (the migration is the data copy, which also runs during Beta).

**Group**:
The single organizing entity in DMV. Every committee, subcommittee, program, working group, project, and event cohort is a **Group** — a named set of people, each holding **role(s) in that Group**, with one parent, a lifecycle state, and a set of capabilities it switches on (meetings, documents, scheduling, vetting, bookings, objects). Two capabilities are **always on** and carry no flag: **roster** and **hours** ([ADR-0022](docs/adr/0022-hours-and-statistics-model.md)). "Subcommittee" is not a separate noun: it is a **Group whose parent is another Group**. A **sub-group** is any Group in the subtree below a given Group. It is the word the app shows a Member. Authorization and document visibility are decided from a Member's Group memberships and the roles they carry there. A Group is **archived**, never deleted: an archived Group, or a time-boxed Group past its end date, is read-only ([ADR-0036](docs/adr/0036-group-administration.md)). See [ADR-0010](docs/adr/0010-group-model.md) for the Kind / Lifecycle axes and the capability set (the Scope axis was withdrawn by ADR-0036), and [ADR-0011](docs/adr/0011-authorization-model.md) for how authorization reads from it.

**Committee**:
A **Kind** of **Group**: a standing, org-scoped group that meets and holds documents but runs no shift scheduling (governance, operations, social). One Kind among several — not the central entity.
_Avoid_: treating "committee" as the organizing entity, or "subcommittee" as a separate noun. Both are Groups (see **Group**).

**Program**:
A **Kind** of **Group**: the member-facing operating units that run scheduling and stats (docents, gallery guides, GDR, reception, special events). Distinguished from a **Committee** mainly by having the scheduling + stats capabilities turned on.

**Document library**:
A **Group**'s own collection of **Documents**, arranged the way that Group likes to browse it. One capability serves every arrangement: a committee's minutes and reports, Docents' Data Sheets by tour, a program's publications. Who may read a Document is decided from the reader's Membership in the owning Group; parentage never grants a read ([ADR-0019](docs/adr/0019-group-listing-visibility-and-parentage-authority.md)).
_Avoid_: "content catalog" and "content" for this. The content catalog was a separate capability in [ADR-0010](docs/adr/0010-group-model.md); it is merged into the Document library, and "content" means Member-authored text (see **Chrome / content translation boundary**). Also avoid "Data Sheets", "publications", "How-To" and "infosheet" as names for the capability; they are legacy names for one Group's arrangement.

**Document**:
One item in a **Document library**: an uploaded file, shown and downloaded under the name it was uploaded with. Every download is checked against the reader's access first ([ADR-0003](docs/adr/0003-document-storage-architecture.md)). Its title and description are as-authored **content**.
_Avoid_: "file" for the entity (the file is what is stored; the Document is the row a Member sees), "attachment" (a **Broadcast** attachment is never stored as a Document).

**Folder**:
A named container in a **Document library**. Folders nest, up to 5 levels. A top-level Folder sets who may read everything inside it: the owning **Group**'s members, or every signed-in **Member**. Each **Document** sits in one Folder, or at the library root, which only the Group's members read.
_Avoid_: legacy's "Topic", "Sub-topic" and "Category" as names for this; they are one Group's Folder levels. A legacy docent "Section" is a **Document category**, not a Folder and not a scope for a role.

**Document category**:
A heading inside one **Folder**, or at the library root, that groups the Folders and **Documents** directly in it. Each Folder and the root keep their own list: the root of Docents' library has Data Sheets and Publications, and the World Culture tours Folder has AAAP, Canadian Heritage and so on. An item sits under at most one Document category; items with none show under Other. Readers filter one Folder's view by one of its Document categories. A Document category never changes who may read anything, and it is not a level of Folders.
_Avoid_: bare "category" outside the Documents screen (a Member's **Category** is a different thing); "Tag" (a Document never shows in two places); "Section" (legacy's word for the same idea, kept out to spare a second name).

**Librarian**:
The **role** in a **Group** that organizes its **Document library**: uploads, replaces, arranges, categorizes and deletes **Documents** and **Folders**. Requires the Group's documents capability. Covers the whole library; there is no Folder-scoped Librarian.
_Avoid_: "Content Maintainer" (merged into this role, [ADR-0030](docs/adr/0030-document-library.md)) and "Section Head" for a Librarian.

**Schedule**:
The container a **Group** publishes its **Shifts** in — a **named date range** owned by exactly one Group, in one of two states: `draft` (seen only by the Group's Scheduler/Chair and super-tier) or `published` (seen by the Group's `listing_visibility` audience). A calendar month is the common case, not a separate kind: "August 2026" and a Visitor Wayfinders occasion are the same entity with different ranges and names. Schedules may overlap, are kept indefinitely, and can be un-published or deleted only while they hold zero **Sign-ups**. Its `name` and `description` are as-authored **content** — never translated. See [ADR-0021](docs/adr/0021-scheduling-first-pass.md).
_Avoid_: "the month" or "the event" for this (see **Event** under Legacy vocabulary); and calling the _authoring screen_ a Schedule — that is a surface, this is the row.

**Past Schedule**:
A **Schedule** whose end date is before today. It leaves the Group's Schedule list. The Group's Chair, Statistician and Scheduler reach it through "Past schedules". Any Member who can read it can still open it by link. See [ADR-0037](docs/adr/0037-group-tab-visibility.md).
_Avoid_: "archived Schedule" (archive is a **Group** state) and "period" (the entity is a Schedule).

**Shift**:
A dated thing a **Member** signs up to staff — a tour, a desk slot, an event role. The unit of scheduling. Belongs to exactly one **Schedule** (mandatory — there are no orphan Shifts) and carries a start and end time, an integer **capacity**, an optional **shift kind**, and an **audience**. Programs name it differently — docents say "tour," Visitor Guides say "shift" — but **Shift** is the canonical umbrella term. Authored by the Group's **Scheduler**, or, in a **self-serve** Group, by the Member who will take it (see **Self-serve Shift**).
_Avoid_: reading a Shift as one person's seat — it is a **slot** that holds up to `capacity` **Sign-ups**. Per-seat facts (one volunteer's hours, one volunteer's visitor count) belong on the Sign-up. And note what a Shift does **not** carry: no location (kind is the only descriptive axis), no state of its own (it inherits the Schedule's), no qualification flag (a requirement hangs off the **shift kind**), and no repeat rule — recurring Shifts are **bulk-written**, never spawned from a stored pattern.

**Shift kind**:
An entry in a **Group**'s small list of the kinds of shift it runs — "Desk", "Shadow", "Level 2 greeter", "Egypt - GI # 1". Per Group, nullable on a **Shift** (Reception's Shifts carry none). Model `ShiftKind`, table `shift_kinds`. This is [ADR-0015](docs/adr/0015-scheduling-model.md)'s **Catalog**, renamed. A Group whose kinds are places names them that way; Gallery Interpreters' kinds are **stations** (a gallery and a cart number). A kind may be flagged **off-site**, which makes its Sign-ups' **Objects** subject to an **Object hold**. In a Group with **Tours**, a kind maps to one or more Tours: Docents' "Museum Highlights" maps to one, "Gallery/Theme" to dozens. A **qualification** is held on a Tour, never on the kind or the dated Shift ([ADR-0033](docs/adr/0033-tours-and-tour-qualifications.md)).
_Avoid_: "Catalog" (already taken twice in this repo: the role catalog, the persona catalogue; and the retired content catalog), and legacy's `Activity` / `Role` / `Type` / `Location` (see Legacy vocabulary). "Station" is fine in Gallery Interpreters prose; the entity is still the shift kind.

**Self-serve Shift**:
A **Shift** a **Member** authors for themselves, in a **Group** whose `self-serve shifts` setting is on ([ADR-0026](docs/adr/0026-gallery-interpreters-self-serve-shifts.md)). The Member picks the start (any 15-minute step on the day, including one already passed today), the **shift kind**, their **Objects**, and a number of **units**; the app writes the Shift (capacity 1, audience `group`) and their **Sign-up** in one action. The author may edit or delete it until it starts; after that only the **Scheduler** may. Gallery Interpreters is the Group this exists for.
_Avoid_: "open block", "sign-in shift", and reading it as a different entity — it is an ordinary Shift with a different author. And "kiosk": the legacy page it replaces was a logged-in member page, and the shared-device kiosk is closed (see **Attendance**).

**Unit**:
The length a **self-serve Shift** is sized in: a Group setting, `self-serve unit minutes`, 45 for Gallery Interpreters. A Member picks 1 to 8 units; the Shift's end is its start plus units × the unit length, and the unit count is never stored. Hours credit sees a unit as one whole hour through the Group's decimal `hours_multiplier` (4/3 for GI, [ADR-0022 §7](docs/adr/0022-hours-and-statistics-model.md) as amended).
_Avoid_: legacy's `Count` for this (see Legacy vocabulary — the column means three things at once), and "shift" in the plural for a run of units: a two-unit stint is one Shift.

**Object**:
One museum object in a **Group**'s handling collection that a **Member** takes onto the floor: "Ostrich Egg", "Owl Skulls". A Group has Objects when its objects capability is on, and they have their own tab. Each has a name, an optional comment, a **status** (Available, Unavailable or Archived) and an optional link to a **Folder** that holds its information package. Objects are always listed A to Z. Reserved on the **Sign-up**, zero or more per Sign-up. **An Object cannot be double-booked**: no two Sign-ups whose **Object holds** overlap may carry the same Object. Gallery Interpreters only, today ([ADR-0039](docs/adr/0039-objects-tab-and-capability.md)).
_Avoid_: "artefact" (legacy's `giArtefact` is a 452-row content catalog of which 144 rows are Objects; the rest are gallery themes and links, which are files in the Group's **Document library**); "item" or "resource" (too vague, and an Object is a museum object); putting an Object on the **Shift** (several Members on one Shift each reserve their own).

**Object status**:
Whether an **Object** can be picked now. **Available**: listed, and a **Member** can reserve it. **Unavailable**: out of rotation for a while (broken, at conservation), still listed with a badge, and greyed out in the picker; the Object's comment says why. **Archived**: taken off the list for good, restorable by an officer; past **Sign-ups** keep its name. An Object is never deleted.
_Avoid_: "retired" and "inactive" (v2's earlier words, which ran the two cases together); "Out" for an Object reserved later on (it reads as unavailable when it may be free at your time).

**Object hold**:
The window during which an **Object** counts as in use for the double-booking check. Normally the **Shift**'s own start and end. When the Shift's **shift kind** is flagged **off-site**, the window widens to the start of the day before the Shift through the end of the day after, because the Object leaves the building. Automatic; nothing is written or maintained.
_Avoid_: an "event" entity or a manual hold record — legacy's `giEvent` window (`ObjectStart` / `ObjectEnd`) is what the off-site flag replaces, and an event in v2 is Scheduler-authored Shifts whose kind is an off-site event station.

**Favourite**:
One **Member**'s note on one **Object**, saying why they like it. One per Member per Object. Every Member of the Group sees every Favourite and may like it once.
_Avoid_: tying a Favourite to a gallery (legacy's `giFavourite` did; v2 has no gallery record).

**Tour**:
One concrete tour a **Group** gives: "Museum Highlights", "Auschwitz", "Le Canada au musée". Docents and Guides du ROM each keep their own list, with a name, an active flag, an **open to all** flag and an optional link to the **Folder** of its data sheets. A **shift kind** maps to one or more Tours. When a **Shift**'s kind maps to several, the Member picks the Tour at sign-up and the **Sign-up** records it. A **Booking** names one Tour. See [ADR-0033](docs/adr/0033-tours-and-tour-qualifications.md).
_Avoid_: reading a shift kind as a Tour. "Gallery/Theme" is a kind: a slot in the daily roster that any of 48 Tours can fill. And "tour" in loose speech often means the dated Shift ("I have a tour at 11"); say Shift for that.

**Qualification**:
That a **Member** may give one **Tour**, with the **Last vet date** on which they were last checked on it. A qualification is active or inactive; an inactive one is kept but counts for nothing. Kept by the Group's **Vetting** role. A Member needs an active qualification to take a Shift for that Tour themselves, unless the Tour is **open to all**. A **Scheduler** or **Booker** may still place anyone.
_Avoid_: reading it as a credential with an expiry. Nothing expires; the Last vet date is a record, not a deadline.

**Last vet date**:
The date a **Member** was last checked giving one **Tour**, on their **qualification**. Shown, never enforced.

**Booking**:
An outside client engaging a **Group** for one dated tour, which the Group then staffs. A school books a tour, a tour company books a Mandarin Museum Highlights. A Booking records the client, the expected number of visitors, the **booking type**, the group leader, the ROM order number and date, comments, and **Earned**. It names one **Tour**. Its staffing is exactly one **Shift**: the tour's time and the number of docents needed as the capacity. Docents and Guides du ROM have it today. Docents and GDR call a Booking a **group tour**, and the daily public tours **scheduled tours**. See [ADR-0032](docs/adr/0032-docents-gdr-bookings.md).
_Avoid_: "Group Tour" for the entity in code or docs. It reads as a tour of or by a **Group**, which is exactly the confusion that raised this term. Use it only as the Docents' and GDR's own label on screen. And do not read a Booking as a kind of Shift: the Shift is its staffing, the Booking is the client half.

**Booking type**:
The billing class of a **Booking**: Tour Paid, Tour Free, Tour Internal, Spot Paid, Spot Free. Each Group keeps its own list, and each type carries a rate per visitor and a rate per docent-hour. A "Spot" is docents stationed in a gallery for an event rather than leading a walking tour, so it is paid by the docent-hour.
_Avoid_: confusing it with a **shift kind**. The shift kind says which tour is given; the booking type says how the client pays for it.

**Earned**:
The money a **Booking** brings in. The app works it out from the **booking type**'s rates, the visitors, and the docent-hours. The **Statistician** may correct it, and a correction stands until the Statistician changes it again.

**Sign-up**:
The record that a **Member** has taken (or been assigned) a **Shift** — one Member, one Shift. Created by the Member themselves or by the Group's **Scheduler**; one entity, two actors. Carries **no state**: cancelling is deleting it, allowed for as long as the Member could have taken it (until the Shift starts — no deadline). A Member may hold Sign-ups on overlapping Shifts, but never two on the same Shift. Per-seat facts live here: the **visitor count**, and in a Group with a handling collection, the **Objects** the Member reserved.
_Avoid_: confusing with **Login** (authentication) — a Sign-up is _staffing a Shift_, not authenticating. And "cancel state", "swap", "assistant" — swap and assistants are not built, and cancel is a deletion, not a state. And "attended" — see **Attendance**.

**Attendance**:
**Not recorded.** A **Sign-up** says a **Member** took a **Shift**; nothing says they turned up. This is a decision, not an omission ([#401](https://github.com/roytanaka/dmv-rom-v2/issues/401)). **Scheduled hours** are already written from the Sign-up alone, so attendance makes no reported number more correct; no Group runs a no-show workflow the app could serve; and the correction already exists — a **Scheduler** may remove a Sign-up at any time, including after the Shift has passed. A no-show is fixed by removing the Sign-up, which drops the credit with it.
_Avoid_: legacy's `Confirmed`, which means _signed out at the end of a shift_ rather than _was present_, is live in only six of ten Groups, and gates credit in only four of those. Legacy's `Attended` is a column no live code reads or writes. And do not read a Sign-up on a past Shift as proof anyone was there — it is proof of a booking nobody corrected.

**Audience** (of a **Shift**):
Who may take it: `group` (the default — Members of the owning Group, in a per-Group standing that permits sign-up), `open` (any Member who can read the **Schedule**), or `chosen` (Members of the **Chosen groups** stored on the Shift). This is what makes cross-Group participation a **read filter** rather than a relationship — there is no second row and nothing to keep in sync. A **Scheduler** placing a named volunteer is not bound by it.
_Avoid_: reading audience as an eligibility gate. Two separate floors decide whether a person may work at all (`Category::canSignUp()` DMV-wide, `MembershipStatus::canSignUp()` per Group); audience only decides who is shown a Sign-up button.

**Chosen groups**:
The third **Audience** of a **Shift** ([#1012](https://github.com/roytanaka/dmv-rom-v2/issues/1012), [ADR-0021 §4](docs/adr/0021-scheduling-first-pass.md)): the Groups whose Members may take it, stored on the Shift itself. Offered only while the owning Group has **Choose who can sign up** on in its Settings tab. A Member qualifies with a membership in at least one chosen Group whose standing permits sign-up; the server checks it on every Sign-up, not just the button. Only active Groups with scheduling on may be chosen: Programs, Cohorts, and the Friends groups (Standing committees placed directly under a Container) ([#1054](https://github.com/roytanaka/dmv-rom-v2/issues/1054)).
_Avoid_: reading it as linked to a **Group list**. A list only fills the pick; the Shift keeps the Groups.

**Group list**:
A saved, named set of Groups the super-tier keeps in **DMV Settings**, such as "MIS" (legacy's hardcoded union of Gallery Interpreters, Docents, Guides du ROM, Visitor Guides, ROMForYou and Visitor Wayfinders). In a Shift form, picking a list adds its Groups to the **Chosen groups**. Editing or deleting a list never changes a Shift already saved.
_Avoid_: "MIS audience" as a fixed value; MIS is just the seeded list.

**Audience** (of a **Broadcast**):
A named set of recipients, resolved **on the server at send time** from the Group model: "Whole Group", "The group's Executive", "Sign-ups on this Shift", "All Members", "Board of Directors", and the rest of the table in [ADR-0024 §5](docs/adr/0024-emailing-model.md). Who may pick an Audience is part of its definition: any member of a Group gets its roster sets, the Group's officers get the officer and Sign-up sets, and the org-wide sets need an **org-wide sender** — a member of the Executive, Records, or Awards Group, or a Chair of any active Group at any depth (super-tier inherits it). The three leadership sets — Board of Directors, Committee Chairs, and All Chairs — are open to any Member. This is legacy's DMV-list rule ([ADR-0024 §5](docs/adr/0024-emailing-model.md)). An officer may remove names from a resolved Audience; the record then keeps the Audience's name with an edited flag.
_Avoid_: confusing it with a **Shift**'s `audience` (`group` / `open` / `chosen`), which decides who may take a Shift, not who gets mail. And never let the browser post a recipient list: the server resolves the Audience, the browser only names it.

**Broadcast**:
A message an **Officer** writes and sends to an **Audience**, from the "Email ▾" control on a Group page, roster, Schedule, Shift, or the Directory. Rich text, up to two attachments, one language as written (it is **content**). Sent by the app from one address with the Group's name as display name; Reply-To is the officer, who also gets a copy, sent last, naming anyone not reached. Stored as a sent record with its **Delivery** rows ([ADR-0024](docs/adr/0024-emailing-model.md)).
_Avoid_: "email blast", "mass mail", "newsletter" (the newsletter is a separate system); and using Broadcast for the one-to-one case, which is a **Direct message**.

**Direct message**:
A message any **Member** writes and sends to **one** other Member from the Directory or a profile. A peer of **Broadcast** sharing its composer, sent record, queue, and no-email rule; it differs only in who may send it and that its Audience is one Member. The sender never sees the recipient's address; Reply-To is the sender, so a reply discloses the recipient's address by their own choice. No abuse guard beyond authorization and the record.
_Avoid_: "member-to-member messaging" (the older ADR-0011 / ADR-0017 phrase), "DM", "chat", and any reading that implies an inbox: nothing is in-app, the app sends email.

**Post**:
A message a **Member** publishes on the News page for one of two **Audiences**: All Members, or one **Group**'s Whole Group (that Group's own members, not its **sub-groups**). It is signed by its author, and by its Group too when it goes to a Group, and is rich text with no attachments, as-authored **content**. Posting to All Members needs an **org-wide sender**; posting to a Group needs an **Officer** of that Group, a stricter bar than emailing it. The author may also send a Post as a **Broadcast** to the same Audience; that email follows the Audience exactly, but on News every member of the Group who has not departed reads a Group Post, on leave or inactive included, and no one else can open it.
_Avoid_: "news item", "announcement", and "article" (that is a **Help article**). There is no News Editor role and no announcements capability: who may post follows from roles and the **org-wide sender** stewardship.

**Pinned Post**:
The one **Post** an **Audience** keeps at the top of its readers' News, set by anyone who may post to that Audience. Each Audience has at most one, and a new pin replaces it; a pin does not expire.

**Communications**:
The **Officer Tools** page where an **org-wide sender** speaks to the whole DMV. It holds two tools: one that writes a message to an org-wide **Audience** and sends it as a **Broadcast**, a **Post** (All Members only), or both; and the **Flash Messages**, to All Members or to a Group where the sender is an **Officer**. It adds a way in and replaces none: News and the Directory still post and email as before.
_Avoid_: the Communications **Group** (a DMV-wide committee). Its members use this page only when their Group holds the **org-wide sender** stewardship.

**Flash Message**:
A message a **Member** sends to one of a **Post**'s two **Audiences** that pops up in a dialog on the first page of each visit until its reader chooses Don't show again or its end date passes. It never shows anywhere else. Written apart from a Post and not shown on News. It is rich text with no images, as-authored **content** in one language, and is signed by its author (or "DMV", for an imported one with no matching author). Who may send one follows the Post rule: an **org-wide sender** for All Members, an **Officer** of the Group for a Group. It must have an end date, 10 days out by default. A reader chooses Don't show again on one message at a time (with Undo while the dialog is open), and Close leaves the rest to pop up again next visit; an edit does not bring a message back to readers who chose Don't show again. Written only on **Communications**.
_Avoid_: "alert", "announcement", and "Important News" (the Legacy app's dialog title). A Flash Message is not a **Pinned Post**, which stays on News and does not expire.

**Reminder**:
An automatic mail about the recipient's **own upcoming Sign-up**, written by the daily pass for every Sign-up inside the Group's lead window (3 days by default) that has no Reminder **Delivery** yet, and sent by the **Drain**. Per-Group settings: on or off, lead days. Chrome, rendered in the recipient's **locale**; no Reply-To. A Reminder's Delivery expires at the Shift's start. The **empty-desk alert** is its sibling, a Group setting (watched shift kinds and days ahead, on for Visitor Guides): every third day of the month the roster is told which watched Shifts still have no Sign-up.
An Accepted **Guest** gets the same kind of mail before an **Invitation**, at a fixed 4 days.
_Avoid_: "notification"; and reading a Reminder as a date match. It is a window with a sent record, so a missed day catches up and a late Sign-up still gets one.

**Notice**:
An automatic mail triggered by an **event**: a Member cancelling a Sign-up (to the Group's Schedulers and Chairs, [ADR-0021](docs/adr/0021-scheduling-first-pass.md)), or a Member's **Category** moving to Resigned or Deceased (to the Chairs of every Group where their Membership is not already departed), or to Active from Provisional (to the mentor); an **Applicant** accepted (to the Records Audience and the mentor), placed, yellow-carded or marked Incomplete; a **Renewal** form saved (to the Records Audience, with the changed fields). Chrome in the recipient's locale, no Reply-To, plain links, never expires. Officer assign and remove, leave of absence, reinstatement, and Withdrawn send nothing, on purpose.
_Avoid_: "notification" (retired, see Flagged ambiguities); and building a Notice on a model observer. The hook is the action that makes the change.

**No-email flag**:
A **Records**-set switch on a **Member** that silences **all** mail to them: Broadcasts, Direct messages, Reminders, Notices. Records-only field-visibility tier; super-tier inherits it. Checked once, when Delivery rows are written. A sender learns a Member is unreachable only by trying to reach them: a Direct message is refused with "cannot be reached", and an officer is told the names skipped from their Audience after sending. The only opt-out there is; it replaces legacy's address sentinel (see **noemail** under Legacy vocabulary).
_Avoid_: "unsubscribe" (nothing self-service exists, and none is legally owed for this mail), "opt-out preferences", per-kind switches. One flag, everything.

**Delivery**:
One queued mail to one recipient: the unit the throttle counts and the sent record stores. A Broadcast to 450 Members is 450 Deliveries. Four states: **pending**, **sent**, **failed**, **expired**. Written by a send (or by the daily pass), drained by the **Drain** at most 8 a minute and 450 a rolling hour, retried on a temporary error (three tries) and failed at once on a permanent one. Kept forever, readable in the Records-only tier and by the sender for their own sends.
_Avoid_: Laravel's `jobs` table, or the word "job", for it. A Delivery is our own row and the record of truth. And "sent" for a pending row: the sender's flash says "queued".

**Drain**:
The every-minute scheduled task that sends pending **Deliveries**. **The only code path that talks SMTP.** Runs under an overlap lock; stops the pass on a connection-level error (which is also how the host's daily cap presents) and retries next minute without giving up; writes "scheduler last ran" and "last connection error" for the super-tier Mail status page; checks in with the Sentry cron monitor. A second task, the **daily pass** at 06:00, only writes Delivery rows for Reminders and the empty-desk alert.
_Avoid_: "worker" or "queue worker" ([ADR-0002](docs/adr/0002-stay-on-stormweb-shared-hosting.md): none exist; this is a cron pass), and sending mail from anywhere else.

**Invitation**:
An occasion a **Host** asks named **Members** to attend, together with its guest list. Members only, never outside people. An Invitation belongs to its Host, not to a **Group**: Invitations is an org-wide feature, not a Group capability. An Invitation is Draft (seen only by its Host), Open (Guests see it and reply), or Closed (its date has passed).
_Avoid_: "event", "e-Vite", "RSVP" as a noun for the occasion. And "Invitations Group": legacy's Invitations committee is not carried over.

**Host**:
The **Member** who creates an **Invitation** and runs it. Any Member whose **Category** gives Full access may host. A Host may invite any single Member, and whole Groups they belong to; an **org-wide sender** may also invite All Members or any Group. The super-tier may manage every Invitation.
_Avoid_: "organiser", "creator", and the legacy "executive host" or "super-host".

**Guest**:
A **Member** on an **Invitation**'s guest list. Each Guest carries one **Reply**. A Host who replies for a Member adds them as a Guest. Active, Honorary, Sustaining, LOA and Provisional Members may be Guests ([ADR-0034](docs/adr/0034-invitations.md) §3).
_Avoid_: "invitee", "attendee". And reading a Guest as someone who came: like a **Sign-up**, a Guest says nothing about **attendance**.

**Reply**:
A **Guest**'s answer to an **Invitation**: No reply, Accepted, or Declined. An Accepted Reply also names the **Options** the Guest chose.
_Avoid_: "RSVP" as a noun, "response", "confirmation", "cancellation" (legacy's word for a first-time decline).

**Option**:
A named extra within an **Invitation** that a Guest chooses separately when accepting, such as a lunch or a tour after the main occasion. Name only: no time or capacity of its own. An Invitation may have any number.
_Avoid_: "sub-event", "event 1 / event 2", "add-on".

**Visitor count**:
The number of visitors one **Member** served on one **Shift**, recorded after the shift on their **Sign-up** as a nullable integer (`visitor_count`). Null means _not recorded_; zero means _recorded as zero_. The Member enters it at sign-out; a Group **Officer** may set or correct it at any time, with no deadline. Nine of the ten scheduling Groups collect it, and whether a Group collects it is a **Group** setting rather than a **shift kind** one. It never feeds **hours** ([#404](https://github.com/roytanaka/dmv-rom-v2/issues/404)).
_Avoid_: reading it as a headcount of distinct people. Several volunteers on one Shift each record their own number, so a Group total counts _interactions_, not visitors. And do not confuse it with a **Booking**'s expected audience, which is a forecast typed before the event.

**Extra interaction count**:
Visitors a Member served on a **Shift** outside the tour they led, as a second nullable integer (`extra_interaction_count`) on the same **Sign-up**. Only tour-leading Groups show the field; for a desk or gallery Group the **visitor count** already is an interaction count. Kept because Docents and GDR have maintained the split for years, on 81% and 54% of their signed-out shifts, even though no legacy report ever read it.
_Avoid_: folding it into **visitor count** at entry. The two are stored apart and added only where a report asks for total interactions. "Extra" carries the same sense it has in **extra hours**: _not already counted_.

**Visitor provenance**:
Where the visitors on one **Shift** came from, as five nullable integers on the same **Sign-up** beside the **visitor count** — `visitors_france_europe`, `visitors_quebec`, `visitors_toronto`, `visitors_rest_of_canada`, `visitors_other_countries`. **GDR only**, switched on per **Group** exactly as the visitor count is. The five **must sum to the visitor count**, validated on the server. Ported because GDR has filled them in on every counted tour since 2020 and reports on them by fiscal year ([#426](https://github.com/roytanaka/dmv-rom-v2/issues/426)).
_Avoid_: building general per-Group breakdown machinery for it. One Group in fifteen years is not a pattern; five columns on `sign_ups` is the whole design, and a second Group asking is when it gets generalised.

**Visitor interaction total**:
What **Summary Visitor Interactions** counts for one **Group** in one month: the sum of that Group's **Sign-ups** (`visitor_count` plus `extra_interaction_count`) plus its **extra interactions**, rolled up through the whole sub-Group subtree ([#425](https://github.com/roytanaka/dmv-rom-v2/issues/425)). One rule for every Group. Legacy assembles the same figure five different ways and none of the special cases survive. A **Booking**'s expected audience is not part of it — that belongs to the group-booking work — so a Group whose visitors arrive mostly through bookings reads low until that lands, and the report says so beside the number.
_Avoid_: reading the total as a headcount of people. Two volunteers on one Shift both count the same visitor, which is why the report is named for interactions.

**Hours record**:
One Member's hours in one **Group** for one **calendar month** — the unit the department has reported in since 2013, ported unchanged from legacy's `MemberActivity` ([ADR-0022](docs/adr/0022-hours-and-statistics-model.md)). Model `HoursRecord`, table `hours_records`; the grain is (Member, Group, month, optional **Meeting**). It carries **scheduled hours** and **extra hours** as whole integers, and a derived `total_hours` that is their sum. It also carries **extra interactions**, which is not hours and never enters `total_hours` ([#425](https://github.com/roytanaka/dmv-rom-v2/issues/425)). Every Group has hours; there is no capability flag to switch off.
_Avoid_: "activity" and legacy's `MemberActivity` (see **Activity** under Legacy vocabulary — the word is already taken); and reading the record as a timesheet entry — it is a **monthly bucket**, not a dated row, so it has no start time, no duration, and no description.

**Extra hours**:
The half of an **Hours record** a Member **enters for themselves**: work done outside a **Shift** and outside a meeting. Any logged-in Member may enter them on any Group whose page they can open, for the current month or the previous one, because anyone is free to help any Group. Entry is **additive** — the number typed is added to what is on file, negatives correct a mistake, and the result floors at zero.
_Avoid_: reading "extra" as _overtime_ or _bonus_. It means _not already counted_ — the entry form says so out loud, telling Members to exclude scheduled shifts and meetings because those arrive by other routes.

**Extra interactions**:
Visitors a Member served for a **Group** outside any **Shift**. The interaction counterpart to **extra hours**, and built the same way: a whole integer on the **Hours record** (`extra_interactions`), entered by the Member on the same form, additive, floored at zero, and carrying an **hours adjustment** so a wrong number has an author ([#425](https://github.com/roytanaka/dmv-rom-v2/issues/425)). Legacy has this field and it is live but thinly used — 98 rows across twelve Groups. It matters out of proportion to its size: six Groups, **ROM Travel** among them, have no other route into **Summary Visitor Interactions**, and ROM Travel does not schedule at all.
_Avoid_: confusing it with **extra interaction count**, which sits on a **Sign-up** and means _served on this Shift, outside the tour_. Both words carry "extra" the same way — _not already counted_ — but one is per month and one is per shift. Say which when it is not obvious.

**Scheduled hours**:
The half of an **Hours record** derived from what a Member was scheduled to work, **stored rather than computed on read**. A Group officer runs _recalculate this month_ and the month's total is overwritten from that Group's **Sign-ups**. Storing is deliberate: deriving at report time would let a **Shift** edited years later silently restate a closed **fiscal year**. Recalculation is permitted for the current fiscal year only.
_Avoid_: assuming the number tracks Sign-ups live. It tracks them **as of the last recalculation**.

**Meeting**:
A gathering that belongs to one **Group** and is run by that Group's Secretaries and Chair. It is for its **Participants**, and carries at most one agenda, one minutes file and any number of reports. A Meeting is a draft until published. Any Member sees that a published Meeting exists; only its Participants open its files ([ADR-0044](docs/adr/0044-meetings-have-participants.md)).
_Avoid_: "host" or "host group" (a **Host** runs an **Invitation**), and the legacy kinds "General", "Executive" and "Training Session" as types: each is just a different set of Participants.

**Participant**:
Someone a **Meeting** is for. Participants are chosen as whole **Groups**, a Group's **Executive**, or named people, and start as the Meeting's own Group. A Group stands for its current roster in present standing, so Participants change as rosters change. A Participant sees the Meeting in My Calendar and opens its files.
_Avoid_: "invitee" and "guest" (those belong to **Invitations**), and "attendee", which means someone who came.

**Attendee**:
A **Participant** recorded as having come to a **Meeting**. Each Attendee is credited the Meeting's length as **Meeting hours**. Recording Attendees arrives at Cutover ([ADR-0044](docs/adr/0044-meetings-have-participants.md) §6).
_Avoid_: using it for Participants, or for a **Sign-up** on a **Shift**: Shifts record no **Attendance**.

**Meeting hours**:
Hours credited for attending a **Group**'s meeting. Stored on an **Hours record** that names the Meeting, and counted inside **extra hours** rather than as a third column — legacy's shape, kept. A Secretary enters them by ticking the **Attendees** and giving one meeting length, as legacy did; that entry path arrives at Cutover. Historical rows import and their reports run.
_Avoid_: treating them as a separate stored total; the only thing distinguishing them is the Meeting on the record.

**Hours adjustment**:
One append-only row recording a single change to an **Hours record**: the delta, and who made it. Model `HoursAdjustment`, table `hours_adjustments`. It exists because the monthly bucket is overwritten in place, so without it a mistyped number is unattributable and fixable only by another delta. Behind an unchanged entry screen; nobody sees it but the people who have to answer "who put 200 hours on this Member."
_Avoid_: calling it an audit _log_ in the sense of a system-wide trail — it covers hours writes and nothing else.

**Fiscal year**:
DMV's reporting year: **1 April to 31 March**, named for the year it ends in. "Fiscal 2026" runs 2025-04 through 2026-03. Every hours report is a twelve-month matrix over one fiscal year with a year-to-date column.
_Avoid_: the calendar year, and "FY26"-style shorthand; the reports say _Fiscal year ending March 31, 2026_.

**Org reports**:
The department-wide reports, always over the whole DMV, reached from the **Reports** row of **Officer Tools**: Summary Committee Statistics, Summary Visitor Interactions, Detailed Committee Statistics, Active Members Ranked Hours, the three Zero-hours lists, and **Wayfinders activity**. Seen by the DMV root's Chair, Secretary or Statistician, **member administration** and the **super-tier**; Summary Visitor Interactions alone is open to every Member. The two committee statistics are totals only; the ranked and zero-hours lists name Members. A **Group**'s own reports (its hours, Tour Summary, Object usage) are not org reports: they stay on that Group's Hours tab.
_Avoid_: "statistics" for the whole set (legacy's menu name), and "officer reports" (**Officer** is a Group role).

**Member hours** (on the Member record):
One Member's hours in every **Group** over one **fiscal year**, by month, as **member administration** sees it on the **Member record**. The same view the Member has of themselves in My Hours. Legacy calls it Member Activity, which is also its name for **Hours records**.
_Avoid_: "Member Activity", and a rolling twelve months.

**Wayfinders activity**:
An **org report**: for one month, each **Member** beside each Visitor Wayfinders **Schedule** they held a **Sign-up** on that month, whatever the Schedule's state. Who took part in which event, with no hours. Legacy calls it the Project Activity Report.
_Avoid_: "project" (v2 has no such thing: a Wayfinders event is a Schedule), and reading it as an hours report.

**Chrome**:
The application's persistent **frame** — the top bar, side rail, breadcrumb strip, and footer that wrap every screen and stay put while the page content changes. A UI term (after [GUI chrome](https://www.nngroup.com/articles/browser-and-gui-chrome/)), unrelated to the web browser. The Part 3 app shell _is_ the chrome; product screens render inside it.
_Avoid_: confusing with the Google Chrome browser. Synonyms "shell" / "frame" are fine.

**Rail** (reader-facing: **Left Side Bar**):
The **Chrome**'s left-hand navigation: My Groups, Browse Groups, and **Officer Tools** at the bottom. Built on the server ([ADR-0018](docs/adr/0018-server-driven-grouping-rail.md)). "Rail" is the code and ADR name. **Help articles** and other text a **Member** reads say **Left Side Bar** (French: _barre latérale gauche_).
_Avoid_: "the rail" in Help articles; bare "sidebar" there too, since "Left Side Bar" is the reader-facing name. Account settings has no sidebar: its Profile, Password and Skills pages are tabs. And the Directory's **A–Z jump rail** (the letter bar) is a different thing.

**Officer Tools**:
The rail's bottom cluster of **org-wide** administration, one row per job: Members, Applicants, Reports, Communications, DMV Settings and **Site status**. Built and gated on the server per rail item ([ADR-0018 §4](docs/adr/0018-server-driven-grouping-rail.md), [ADR-0027 §4](docs/adr/0027-group-settings-tab.md)). Nothing **Group**-scoped lives here. **DMV Settings** is where the super-tier administers Groups and **Stewardships**, and where a Group's Secretary or Chair administers its **sub-groups** ([ADR-0036](docs/adr/0036-group-administration.md)).
_Avoid_: reading "officer" here as a Group's **Officer**; the two senses are unrelated. Do not put a Group's tools in the rail.

**Site status** (French: _État du site_):
The super-tier's **Officer Tools** row for checking that the site is behaving. Four tabs: Mail (is mail going out), Help ledger (the **Help ledger**), Download log (who opened which **Document**) and Flags (which **Feature flags** are on, for whom). Each tab shows only to a viewer who may read it; today that is the super-tier alone.
_Avoid_: putting **Feedback items** here (Testers read them too, from the help menu), or member-facing work.

**Group Settings** (the Settings tab):
The last section tab on a **Group** page, shown only to a Member with at least one configuration right on that Group. Holds the Group's **settings** in five sections: Emails to members (Shift reminders, Empty-desk alert), Sign-ups (Self-serve shifts, Choose who can sign up), **Shift kinds**, Group tours (the booked-tour settings and **Booking types**) and Sub-groups (a link to **DMV Settings**). A setting is a value an **Officer** sets once and the app reads later. The on/off settings save together with one Save; the lists save as you change them. **Objects** has its own tab ([ADR-0039](docs/adr/0039-objects-tab-and-capability.md)); the Tours and Tour rules cards still sit below the form until the ADR-0039 work moves them. See [ADR-0027](docs/adr/0027-group-settings-tab.md).
_Avoid_: putting **records** or content work here. A **Schedule**, a **Shift**, a **Sign-up**, a **Meeting**, a roster line, the About text or the banner is edited inline on the tab where it is read. "Settings" names three scopes in the app: Account settings (the user menu), Group Settings (this tab), DMV Settings (**Officer Tools**).

**Section index**:
The list of a long page's own sections. It jumps to a section and marks the one in view. From the `lg` breakpoint it is a list at the left of the page. Below that it is one sticky line with the current section's name and place ("2 of 4"), and the line opens the list. The settings forms, the member and applicant records, Communications and a **Group**'s Meetings tab have one. A page with fewer than three sections has none, unless the page asks for one at two.
_Avoid_: "Section menu", which is the page's tabs on a small screen ([ADR-0013](docs/adr/0013-app-shell-section-nav.md)). The tabs change the page; the section index moves within it. Also avoid "table of contents".

**How to join**:
A section of a **Group**'s Overview that tells a Member how to join the Group. As-authored **content**, set by the Group's Secretary or Chair. When empty, it tells the reader to contact the Chair. A members-only tab (Meetings, Tours) shows a non-member a link to it. See [ADR-0037](docs/adr/0037-group-tab-visibility.md).
_Avoid_: putting join steps in the About text.

**DMV Settings**:
The **Officer Tools** page for the organisation's own settings. Two sections: **Groups** (the org tree, create a Group, and each Group's structure: name, parent, Kind, visibility, order, logo, time-box, capabilities, hours multiplier, archived) and **Stewardships**. The slug is set once at create and never changes. The **super-tier** sees all of it. A Group's Secretary or Chair sees only the Groups section, limited to the **sub-groups** below their Group, with name, parent, Chair and listing visibility on create and name, parent and listing visibility after. See [ADR-0036](docs/adr/0036-group-administration.md) §11.
_Avoid_: putting a Group officer's settings here (those are **Group Settings**), or calling this "admin". The root Group and a Container are not configured here past their About text and banner.

**Stewardship**:
An org-wide job held by a **Group**, so that every Member of that Group carries the job's authority. Three are live: **member administration** (held by exactly one Group, Records today), **org-wide sender** (held by several) and **applicants** (held by one, Membership today; its Chair edits every **Applicant**, its members edit the ones they mentor). Assigned on **DMV Settings**; the last holder of member administration cannot be removed, and a Group that holds a stewardship cannot be archived. See [ADR-0011](docs/adr/0011-authorization-model.md), [ADR-0036](docs/adr/0036-group-administration.md).
_Avoid_: confusing it with a **role** (a role is per-Member within a Group; a stewardship is per-Group across the org) or with a capability (a capability is what a Group can do for itself; a stewardship is what it does for everyone).

**Locale**:
The technical identifier for a language + regional convention pair. The app supports two locales: `en` (English, default) and `fr` (Canadian French, `fr-CA`). A **Member**'s `locale` column captures their saved preference. Laravel's `app()->setLocale()` consumes it.
_Avoid_: Language (the user-facing label is "Language" or "Langue," but in code and ADRs, use **Locale**).

**Chrome / content translation boundary**:
The line that decides what gets translated. **Chrome** (the frame's own words — UI labels, navigation, system emails, **Help articles**) is translated; short strings live in `lang/{en,fr}` files, Help articles in their own tree. **Content** (anything a **Member** authors into a DB row — **Group** names, news, document titles) is single-column and rendered **as-authored**, identical in both locales — never translated, no `_en`/`_fr` columns. See [ADR-0004](docs/adr/0004-chrome-only-translation.md) and [ADR-0025](docs/adr/0025-help-centre.md).
_Avoid_: "bilingual content," "translatable field" — content is as-authored, not bilingual.

**Default locale**:
English (`en`). It is the canonical, unprefixed locale — English URLs live at the root, French URLs live under `/fr/`. See [ADR-0008](docs/adr/0008-bilingual-url-routing.md).

**Help article**:
One page of instructions for one task in the app, written by the project for every **Member**, with screenshots and captions, in both **Locales**. Help articles are **Chrome**: the French version is machine-translated and shipped alongside the English one. See [ADR-0025](docs/adr/0025-help-centre.md).
_Avoid_: "doc," "guide," "FAQ," "tutorial" — all mean a Help article here. "Documentation" on its own means the developer docs in `docs/`, not this.

**Help section**:
A named group of **Help articles** that mirrors one area of the app's navigation (Getting started, My Hours, Groups, Scheduling, and so on). Each section has one overview article and any number of task articles.
_Avoid_: "category," "chapter."

**Required role**:
The role a **Member** needs before a **Help article**'s task applies to them: a Group role (Scheduler, Chair, and so on), **Super-tier**, or **Support-operator**. Shown as a badge; it never hides the article. Empty means every Member.
_Avoid_: "audience" — that word is taken by Shifts and Broadcasts.

**Article status**:
Where a **Help article** stands: `draft` (reachable by URL, hidden from the index) or `published`. Its French copy is separately `machine-translated` or `reviewed`.
_Avoid_: "done," "live," "WIP."

**Help ledger**:
The single list of every **Help article** with its **Help section**, **Required role**, **Article status**, screenshot state, and the app page it explains, plus every page with no article. It is the engineer's record of what is built. One list serves both the index Members see and the status page Super-tier sees.
_Avoid_: "feature inventory," "changelog," "roadmap" — the ledger records what exists, not what is planned.

**PRD** (product requirements document):
A scoped chunk of product work — large enough to need its own document, small enough to be implementable. PRDs are drafted as GitHub issues labeled `prd`, then broken into implementation tickets.
_Avoid_: epic, spec, brief, initiative — all refer to the same artifact in other vocabularies; in this project, call it a PRD.

**Release**:
One tagged commit of the app that is deployed to production and carries a **Version** and generated release notes. Every merged change belongs to exactly one Release; staging deploys are not Releases. See [ADR-0042](docs/adr/0042-releases-versions-and-feature-flags.md).
_Avoid_: "deploy" (staging deploys many times between Releases), "sprint", "drop".

**Version**:
The semantic number of a **Release**, such as 0.4.1. Members never see it; a **Feedback item** records it, and on staging records the last Version plus the commit, because staging runs ahead of every Release.
_Avoid_: "build number", "commit" (a Version names a Release, not a commit).

**Feature flag**:
A switch that keeps a finished-but-unreleased feature hidden, on for named **Members**, for the Members of chosen **Groups**, or for everyone. Every flag is temporary and is removed once it has been on for everyone through one **Release**.
_Avoid_: "toggle", "setting" (a setting is permanent configuration; a flag is meant to go away).

**Release news**:
The short plain-language **Post** to All Members that follows a **Release** with a change Members will notice. Fix-only Releases get none.
_Avoid_: "release notes" (those are the full record on GitHub, for the maintainer and AI sessions), "changelog".

## Relationships

- A **Member** has exactly one identity (one unique email, one password)
- A **Member** may belong to zero or more **Groups**; each **Membership** carries the **role(s)** that Member holds in that Group
- A **Group** has one parent (one tree, DMV at the root); **Committee** and **Program** are Kinds of Group
- A **Group** with the scheduling capability publishes **Schedules**; a **Schedule** holds **Shifts**; a **Member** takes a **Shift** via a **Sign-up**, and one Shift holds up to `capacity` Sign-ups
- In a **self-serve** Group, a **Member** authors their own **Shift** (a **Self-serve Shift**) and its **Sign-up** together; a **Sign-up** reserves zero or more **Objects**, and an Object is never on two Sign-ups whose **Object holds** overlap
- A **Group** with the objects capability keeps **Objects**; a **Member** posts at most one **Favourite** per Object; an Object or a **Tour** may link to one **Folder**
- Every **Group** holds **Hours records**, one per **Member** per month; a Group's report totals its own and every descendant's, to any depth
- **Login** to the app grants the **Member** their session and their authorization scope
- An **Officer** sends a **Broadcast** to an **Audience**; any **Member** sends a **Direct message** to one Member; both become one sent record and one **Delivery** per recipient
- The daily pass writes a **Reminder** Delivery per (Shift, Member) inside the lead window; a **Notice** fires from the action that changes something; the **Drain** sends every Delivery; the **No-email flag** stops a row being written at all
- A **Host** creates an **Invitation**; each **Guest** on it carries one **Reply**; an Accepted Reply names zero or more of the Invitation's **Options**
- A **Help section** holds **Help articles**; every article carries an **Article status** and a **Required role** and maps to one app page; the **Help ledger** is the full list, and every logged-in **Member** can read every published article, except an article about a tool that is off in production, which is hidden there

## Example dialogue

> **Dev:** "When a **Member** logs into the app, what determines what they can do?"
> **Domain:** "Their **Group** memberships and the roles they carry in each. Authorization isn't a global role flag — it's per-Group. The one exception is DMV's top leadership, who hold an explicit org-wide grant."
>
> **Dev:** "And households where two **Members** share an inbox?"
> **Domain:** "Not supported. Each **Member** has a unique email."

## Flagged ambiguities

- _"Member" vs "Membership"_ — **Member** is the person (the identity record); a **Membership** is that Member's join-row in a Group. Keep them distinct in schema names: the identity table is `members`; the Group join-table is `group_member`, never `members` again. "Group member" is acceptable prose for a person in a Group.
- _"Volunteer"_ — superseded as the person term by **Member**. Still correct only inside the proper noun "Department of Museum Volunteers." Earlier ADR prose may still say "Volunteer"; treat **Member** as canonical wherever they conflict.
- _"Audience"_ — two senses. A **Shift**'s `audience` (`group` / `open`) says who may take it; a **Broadcast**'s **Audience** says who receives mail. Both stay, because both are the natural word; qualify when a sentence could read either way.
- _"Notification"_ — **retired as a domain word** ([ADR-0024](docs/adr/0024-emailing-model.md)). Say **Reminder** (about your own Sign-up), **Notice** (fired by an event), or **Broadcast** (written by an officer). Earlier ADR prose that says "notification email" means a Notice.

## Legacy vocabulary

Words you will meet in the legacy app, in its database, in meeting transcripts, and in Adrian's speech — several of which collide with terms defined above. This section is **descriptive**: it records what a word means _over there_ and what we call it _here_. It commits to nothing that the glossary above has not already decided; where a decision is still open, it says so and points at the ticket.

Read this before legacy archaeology or migration work. Every one of these has already caused a misunderstanding at least once.

**Scheduler** — three senses, only one of which is ours:

- _our_ **Scheduler** — the per-Group authority-bearing **role** (see **Officer**). This is the only correct use.
- _legacy_ "Scheduler" — a **screen**, the authoring surface a Group's officers open to build a schedule. Never call our screen this.
- _loose speech_ "the scheduler" — the **person** who does the work. Say who they are and what role they hold: at Visitor Wayfinders that person is the **Chair**, not a Scheduler.

_Avoid_: "the scheduler" with no article of precision. Name the role, the screen, or the Member.

**Role** (legacy `specialRoles` / `RoleID`, and `outreachRole` / `outreachgroupToORMember.Role`):
In legacy scheduling, a _kind of position within an event_ — "Level 2 greeter", "Plan Your Visit desk", Outreach's "Leader" vs "Presenter". It is a **shift kind**, and has nothing to do with authority. Two Groups do this, not one: Wayfinders hangs it off the dated row, Outreach hangs it off the _assignment_ (the only place in ten Groups where it does), which turned out to be one booking row doing two jobs — two members with different kinds is two **Shifts** in one **Schedule**. Outreach's 2-character `Symbol` limit is a browser string-offset bug, not a domain rule; nothing carries it forward.
_Avoid_: reading legacy `RoleID` as one of our **roles**. Ours (Chair, Secretary, Scheduler, …) confer authority; legacy's describe work. Two unrelated concepts sharing a column name.

**Booking** (legacy `*groupTours`, `rombusTrip`, `walkerSchedules status='group'`):
Legacy's group tours, ROMBus trips and Walker group dates. Docents and GDR's group tours are our **Booking** (see above), ported faithfully. Outreach, ROMBus and Walker each run their own variant and are not covered by it. Legacy's "Group Tour" flag on a docent is a permission, not a kind of tour. In legacy, Earned is silently recalculated by an ordinary edit and overwrites the Statistician's correction; ours keeps the correction.
_Avoid_: treating a booking as a kind of Shift. And there is **no client table**: the client is re-typed every time and auto-filled from prior bookings.

**Event** — four senses:

- _legacy_ `specialEvents` — the **date-range schedule container** for Visitor Wayfinders. **We call this a `Schedule`** ([ADR-0021](docs/adr/0021-scheduling-first-pass.md)) — the same entity a monthly Group uses, with a different range and name.
- _plain English_ — a real-world happening at the ROM (an open house, an exhibit opening). Not a system concept — and deliberately unmodelled, so two Groups both staffing Doors Open produce two Schedules of the same name with nothing joining them.
- _our_ **Group** definition — "event cohort" appears as one of the things that is a Group.
- _legacy_ Invitations ("e-Vite") — an occasion with a guest list and replies. **We call this an `Invitation`**; its "event 1" and "event 2" are **Options**.

_Avoid_: bare "event". Say **Schedule**, **Invitation**, _the occasion_, or **Group**.

**Program** — three senses:

- _our_ **Program** — a Kind of **Group** (see above). The only correct use.
- _Adrian's_ "special programs" — time-boxed exhibits or initiatives. In our model these are Groups too, but the phrase is not a Kind.
- _"training program"_ — the thing a Member completes to earn a qualification. Unbuilt; deliberately out of the scheduling first pass ([ADR-0021](docs/adr/0021-scheduling-first-pass.md) § _Deliberately out of the first pass_), which decides only that a requirement hangs off a **shift kind** and points at a named **Qualification**.

**Activity** (legacy `specialActivities`, `ActivityID`):
An entry in Visitor Wayfinders' hand-maintained list of shift kinds, chosen from a picker when authoring. In practice many entries name a **place** ("Level 1 Oslo gate", "Level 2 dinosaurs") rather than a kind of work, so activity and location are conflated at source and will not split cleanly on migration.
Separately, "member activity" in reporting contexts means **hours and statistics rows** — an unrelated use, and the one that named the table (see **MemberActivity** below).
We **do** keep a per-Group list, and we call it a **shift kind** (`ShiftKind`), not ADR-0015's _Catalog_ — see the glossary above.

**Pattern** (legacy "daily pattern", "weekly pattern", "two-week pattern", "copy pattern from"):
A stored template a legacy generator fans out into dated rows. It conceals **two** different ideas:

- a repeating **Shift** template — the shifts that exist each week; and
- a repeating **Sign-up** — a Member who holds the same slot every week or every second week.

Reception's two-week pattern is the second wearing the clothes of the first: its shifts are weekly, and the fortnight exists only because some Members attend on alternate weeks. Confirmed by the schema, not only by testimony — `Colour` appears in exactly the two Groups that name a person on a pattern row (`receptionweeklySchedule.commID`, `vgweeklySchedule.VgID`) and nowhere else.
**We build neither** ([ADR-0021](docs/adr/0021-scheduling-first-pass.md)). This is pure legacy vocabulary: nothing recurring is stored, and a Scheduler **bulk-writes** N ordinary rows instead — bulk-create Shifts, bulk-place a Member weekly or biweekly, each with a symmetric bulk undo. Note also that legacy's "copy pattern from" copies the previous _event's day-pattern template_, never a Schedule or its Shifts — there is no schedule-duplication feature over there to port.
Gallery Interpreters' `giweeklySchedule` is a third thing wearing the same clothes: 13 half-hour starts, Tuesday to Sunday, that a volunteer never sees except as the list of start times on the advance sign-up dialog. Opening a month fans it into empty rows; closing a month deletes whatever is still empty. **Not ported** ([ADR-0026](docs/adr/0026-gallery-interpreters-self-serve-shifts.md)): a **self-serve Shift** takes any 15-minute start on the day.
_Avoid_: "pattern" unqualified. Say _shift template_ or _recurring Sign-up_ — and expect to be describing legacy when you do.

**Location** (legacy `gitour`, `TourID`, and the "Select a Location" picker):
Gallery Interpreters' word for the gallery and cart a GI staffs — "Teck Earth Sciences - GI # 1". 95 active rows in five categories, of which _Special Events_ names off-site event stations. It is a **shift kind**, and in GI prose a **station**; the categories are not ported. Not to be confused with **Shift** having no location column: the kind is the one descriptive axis, and for GI the kind _is_ the place.
_Avoid_: "location" as a v2 field name, and "tour" for a GI row — `gitour` never held a tour.

**Sign In** (legacy GI page "Sign In OR Sign up for a shift"):
A logged-in member page, not the shared-device kiosk. It lists today's shifts, lets a GI write their own for any start on the day, and later takes the visitor number. Its museum-network gate is dead code. In v2 it is the **self-serve Shift** create flow plus the sign-out panel of [ADR-0023](docs/adr/0023-scheduling-second-pass.md) — nothing separate.
_Avoid_: "kiosk" (closed, see **Attendance**) and "sign in" for authentication (see **Login**).

**Count** (legacy column):
Two meanings, neither of them capacity: **duration in hours** (Visitor Guides, Wayfinders, Reception, Gallery Interpreters) and **quantity of tours given** (Docents, GDR, and Gallery Interpreters again — the same column, both ways). In Gallery Interpreters alone it is **three things at once**: 45 minutes on the sign-out gate (`$mins=45*$shifts`), a whole hour in the clash arithmetic, and one abstract shift credit at month close (`Sum(Count)` with no factor, printed as "Total Shifts"). We call the 45-minute thing a **unit** and credit it as one hour through a 4/3 multiplier ([ADR-0026](docs/adr/0026-gallery-interpreters-self-serve-shifts.md) §7). The two are reconciled outside the tables by a hardcoded per-Group multiplier (`hoursper`: every Group `1`, **Walker `2`**), so any migration that maps `Count → Count` silently corrupts a Group's hours. The multiplier survives, as data rather than code: [ADR-0022](docs/adr/0022-hours-and-statistics-model.md) puts an `hours_multiplier` on the Group (default `1`, ROMWalks `2`), replacing the `2*$total` hardcoded in `walker.php`. Capacity is always a _different_ column (`Required`, `PresentersNeeded`) or it is N identical rows. A name to retire, never to carry forward — our **Shift** derives duration from its start and end times.

**`Visitors`** / **`Interactions`** (legacy columns — four of them, and only one is dead):

The two words name four different columns across two kinds of table, and both words are spoiled. Separated by research ([#399](https://github.com/roytanaka/dmv-rom-v2/issues/399), [#400](https://github.com/roytanaka/dmv-rom-v2/issues/400)) after ADR-0022 ruled one out and the map read it as another.

- **`Visitors` on the dated scheduling rows** — the live one, in nine of ten Groups, and **current**: every collecting Group's most recent value is in the present month. Three write moments: the Member at sign-out (six Groups), a Statistician after the fact (five), and — in Outreach alone — the **Scheduler before the event, as a forecast**. It **never feeds credit**: no Group's credit query reads it. Read by Summary Visitor Interactions and Detailed Committee Statistics. **Reception's rows do carry the column** — nothing writes it, and `Committee.visitorTable` is null so no report reads it, which is what makes Reception the tenth Group rather than a Group missing a column. **ROM Travel has no scheduling table in the production database at all.**
- **`Interactions` on the dated scheduling rows** — Docents and GDR only, labelled _"Visitor interactions excluding tour"_ at sign-out. **Nothing reads it, and volunteers fill it anyway**: 2,533 Docent rows and 364 GDR rows in 24 months, 81% and 54% of their signed-out shifts. Two Groups have typed a second number for years into a column no report touches, so the department under-reports its own interactions by roughly 2,900 records. **We call this an extra interaction count.**
- **`MemberActivity.Interactions`** — a per-Member, per-month count of visitors served outside any Shift, entered beside extra hours on every Group. **Live, not dead**: 98 of 71,388 rows carry a value, across twelve Groups, current through 2026, largest value 228. Earlier research recorded it as zero on every row ([#399](https://github.com/roytanaka/dmv-rom-v2/issues/399), [#400](https://github.com/roytanaka/dmv-rom-v2/issues/400), [#404](https://github.com/roytanaka/dmv-rom-v2/issues/404)); production says otherwise, and the code agrees. `mysql_select` returns `FALSE` on zero rows (`functions.php:35-40`), so although the UPDATE branch can never fire (`and Interactions>0` sits inside the row-matching `$where`, `servicesp.php:9769`), every entry lands through the INSERT branch below it. What is genuinely broken is correction: entry is **add-only, refuses zero or less, and has no second writer**, so a typo can never be undone by anyone. **We call this extra interactions.**
- **`MemberActivity.Visitors`** (carrying the comment `Click Count`) — genuinely dead. No reader, no writer, no reference anywhere in live PHP, and **zero on all 12,521 rows** of the last two years. Do not import it.
- **`Visitorsfr` / `Visitorspq` / `Visitorsto` / `Visitorsroc` / `Visitorsoth`** on `gdrscheduledTours` — **GDR alone, and live.** Visitor origin, labelled in French at sign-out: _France + Europe Fr_, _Prov Quebec_, _Toronto_, _Reste du Canada_, _Autres Pays_. Written at sign-out (`gdr.php:492`) and by the Statistician's row edit (`:3031`); read by a fiscal-year Tour Provenance PDF (`:5298`). **They sum to `Visitors` on 712 of 712 rows since 2022** — legacy enforces it, in the browser only. Filled on every counted tour since 2020, and no other table in the database has breakdown columns. **We call this visitor provenance** ([#426](https://github.com/roytanaka/dmv-rom-v2/issues/426)).

Four distortions live in the org-level reports, all measured over fiscal 2026 ([#425](https://github.com/roytanaka/dmv-rom-v2/issues/425)):

- **The booked group size is added to the actuals** for Docents and GDR — 8,548 and 238 visitors. It is not a stray forecast: a booked group tour has no other visitor record, because `docentgroupToDocent` and `gdrgroupToGDR` carry only `Shifts`, and `Earned = RatePerVisitor × Visitors` (`docent.php:4243`) makes it the billing quantity.
- **ROMWalks is counted twice.** 27 of its 31 booked walks carry both a booked size and walker-entered counts; the report adds 794 to 391 for the same people.
- **The per-shift `Interactions` column is never read** — 7,871 Docent and 830 GDR visitors in one year, typed by volunteers and dropped. Docents' figure alone is 40% of their reported total.
- **The two reports disagree about the future.** `interactions.php:110` restricts group tours to `Date<='$today'`; `detailedactivity.php:204` does not, so Detailed Committee Statistics counts tours that have not happened yet.

One surprise in the configuration underlies all of this: **`Committee.visitorTable` does not always name a shift table.** ROMForYou's is `groupTours`, so its whole contribution is booking-side — 762 of its 1,055 visitors in fiscal 2026. Hands-on Tours schedules with no visitor table at all.

**We call the live ones a visitor count and an extra interaction count** (see the glossary above). Both are nullable integers on the **Sign-up**, per volunteer, and no new entity ([#402](https://github.com/roytanaka/dmv-rom-v2/issues/402), [#404](https://github.com/roytanaka/dmv-rom-v2/issues/404)) — names chosen precisely because both legacy words are already spent. There are two rather than one because `Visitors` does not mean the same thing across Groups: on a Visitor Guide's row it is _people I talked to at the desk_, on a Docent's row it is _people on my tour_, with the talked-to number in `Interactions` beside it.

One legacy design decision is worth porting deliberately. Visitor Guides, Wayfinders and Gallery Interpreters **disable the Sign Out button until a number is typed**, and carry a count on 96-98% of signed-out shifts. GDR and Walker have no such gate and manage 54-59%. The forcing function is what makes the data usable, so the field is nullable in storage and **required at the entry surface** — validated on the server, since legacy's version is browser-only.
_Avoid_: the bare words "visitors" and "interactions" — each names more than one column, and the meanings differ. Say _visitor count_, and name the table when you mean a legacy column.

**Special** (legacy table prefix and menu symbol):
Means **Visitor Wayfinders**, the Group. Legacy names its tables `specialEvents`, `specialSchedule`, `specialActivities`, `specialRoles`.
_Avoid_: reading "special" as an adjective. It is that one Group's short name.

**Wayfinder** — two unrelated things:

- **Visitor Wayfinders**, a DMV **Group** (legacy symbol `special`).
- _Wayfinder_, the planning method used for large efforts, which produces a map issue labelled `wayfinder:map` and its decision tickets.

No relationship whatsoever. Both appear in this repo's issues.

**MemberActivity** (legacy table `dmv_MemberActivity`):
The whole legacy hours feature in one table — 74,248 rows, current through 2026-05. **We call this an Hours record** (see the glossary above), and unlike the scheduling tables it is ported almost unchanged ([ADR-0022](docs/adr/0022-hours-and-statistics-model.md)). Four things to know before touching it:

- `committee` is a **symbol string**, not a foreign key, and a **sub-committee's row stores its parent's symbol**. That is why legacy's rollup needs no code, and why our port needs some.
- `Total_Hours` is not written by any PHP. Two **database triggers** maintain it as `Total_Scheduled + Extra_Hours`. We keep the identity and drop the triggers.
- **Meeting hours hide inside `Extra_Hours`**, distinguished only by a non-zero `MeetingID`.
- `Visitors` is zero because nothing has ever touched it. **`Interactions` is not zero** — 98 rows carry a value and the column is live, correcting earlier research. We keep it, as **extra interactions**. See the `Visitors` / `Interactions` entry above, which separates all four columns wearing these two names.

_Avoid_: the name **Activity** for our model (already three things — see above), and mapping `subCommitteeID=0` as a real value; it is a sentinel meaning _the committee itself_.

**Meeting kinds** (legacy `Meeting.SectionID`):
Legacy's meeting menu per committee. `-1` General, `-2` Executive (minutes, reports and Zoom hidden from non-officers), `-3` Coordinator meetings (ROMWalks only). GI's `1` Training Sessions and `2` Trainer Meetings, and Outreach's `1` Training Sessions and `2` Tours, reuse positive numbers that elsewhere mean a sub-committee. **We have no kinds**: each becomes a **Meeting** with its own **Participants** ([ADR-0044](docs/adr/0044-meetings-have-participants.md)).
_Avoid_: reading a positive `SectionID` as a sub-committee without checking the committee.

**MIS** (legacy eligibility value `99`, labelled "MIS only"):
A coarse cross-Group audience for a legacy shift. **Not** a designation stored on a Member — it is evaluated on the spot as active membership in any of six Groups: Gallery Interpreters, Docents, GDR, Visitor Guides, Outreach, Visitor Wayfinders. A hardcoded union that nobody maintains.
**Not ported** ([ADR-0021](docs/adr/0021-scheduling-first-pass.md)). Our **audience** enum has two values, `group` and `open`; `MIS` and legacy's three other values (nobody, a committee id, a subcommittee id) are dropped. A proper Group-list audience covers this case when a Group needs it, and the two-value enum widens to one without reshaping **Sign-up**.
_Avoid_: treating it as a qualification or a standing.

**noemail** (the legacy opt-out sentinel):
Legacy has no opt-out flag. To silence a Member, an officer edits their email address to one containing a "noemail" domain, and every list page and the nightly job skip addresses that match. Four current Members carry it today, none with a role. **We call this the No-email flag** (see the glossary above): a Records-set switch on the Member, the address left intact. Moving the sentinel onto the flag is the migration plan's job, not a v2 ticket.
_Avoid_: reading a sentinel address as a bad address, and porting the string match.

**Send email** (legacy button) and **DMV Reminder** (legacy From name):
Every legacy list page carries a Send email button that posts the page's visible addresses to one shared composer. "Send email" is therefore a _surface_, not a kind of mail, and _which page it sat on_ is what we now call the **Audience** (of a **Broadcast**). "DMV Reminder" is the fixed From display name of the nightly job; ours is the Group's name on the app's one address, and the mail is a **Reminder**.
_Avoid_: "the emailer" as a feature name. Name the Broadcast, the Audience, or the Reminder.

**Records** (legacy `Members.Records` bit) and **Assistants** (legacy button):
A tinyint on the Member row: 1 for a Records officer, 2 for an "assistant" chosen on the Assistants button. Any value above 0 unlocks the whole Records menu, so an assistant is a full Records officer. No server function checks it. **We call this member administration**, a **Stewardship** held by the Records Group; Assistants is not ported.
_Avoid_: porting the bit, or reading 2 as a lesser power.

**Museum_ID** and **PWD** (legacy columns):
`Museum_ID` is the ROM membership card number, and its last four characters are the legacy password; `PWD` is a dead column that nothing compares, though the Records dialog still shows it. **We call the first the membership number**; the second is not ported.
_Avoid_: treating the membership number as public data.

**Category_Group** (legacy column) and **`X`**:
A one-letter bucket stored beside `Category` (A Admin, C Current, R Retired, D Deceased, S Security, N Non-member, X "expired retired"). Only X is not derivable: Remove personal data sets it. **We call this the Category group**, derived, with X as **Past**, a marker set by Remove personal data.
_Avoid_: importing the letter.

**Applicants** (legacy table) and **promocode**:
Intake lives in its own table, administered by the Membership subcommittee, with one shared `promocode` on a control row that opens the public form from the sign-in page. **We keep both shapes**: the **Applicant** record and the **Applicant code**, the latter with its expiry honoured and attempts throttled.
_Avoid_: modelling an applicant as a Member.

**MembersQueries** (legacy table) and **showresult.php**:
A saved query is stored as SQL text that the browser assembled, and "Email Results" mails a link that runs it with no login. **We call this a Saved query**: stored as structure, run by the server, emailed only to Members behind login.
_Avoid_: importing the SQL text as-is; the import rebuilds each query's clauses.

**Fees_Year**, **Renewal_Year**, **RenewalControl** (legacy columns and table):
`Fees_Year` is the year dues are paid through, typed by Records; `Renewal_Year` is the year the Member submitted the form; the one-row `MembersRenewalControl` holds the send dates and reminder texts. **We call these the paid-through year, the renewal year and Renewal settings.**
_Avoid_: reading "fees not paid" (`_DMVFeesNotPaid`) as a dues notice; it mails Members whose ROM card has expired.

**dmv_log** (legacy table):
One row per sign-in and per committee switch since 2011: Member, time, IP, browser, platform. 1.3 million rows, nothing reads them. **We call this the Sign-in log**, with the IP and user agent blanked after a year; the legacy rows import as Member and time only.
_Avoid_: "audit log".
