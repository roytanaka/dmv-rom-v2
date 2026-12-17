---
status: accepted (dev role-switcher) / proposed (production view-as)
date: 2026-05-28
amended: 2026-07-01
---

# User switching and support impersonation

> **Amendment 2026-07-01 (dev role-switcher):** the dev half is now **accepted** and specified for implementation (PRD: role-switcher). Three specifics below are refined by that PRD: seeded profiles are realistic-identity **Personas** driven by a code **persona catalogue** (not the `admin@example.test` fixed logins of §1, and not a database flag); "operates on fake seed data only" is now backed by a standing policy that **staging never holds real data**, so the dev tool has no PII dimension _by construction_; and the floating widget gains a **rebase + return-to-impersonator** escape hatch (become a Persona, always get back to the operator). The production view-as half (§2) is unchanged and stays proposed. See `GLOSSARY.md` for the Persona / Role-switcher / Impersonation (become vs view-as) / return-to-impersonator vocabulary.

> **Amendment 2026-07-02 (operator marker, split out of super-tier):** the dev switcher was previously gated on **super-tier** (§1). It is now gated on a dedicated `support_operator` marker on `Member` (`isSupportOperator()`), so the §1 entry condition becomes `non-prod AND (support_operator OR active impersonation session)`. Rationale: running the switcher is a **maintainer** power, different in kind from a President's **org authority** (super-tier). Sharing one flag conflated the two principals — a super-tier executive got the engineer's impersonation power for free. Splitting them means a super-tier executive is _not_ an operator and does not see the switcher unless independently marked one. Two further points: (a) `support_operator` is deliberately a **separate marker from the production tool's `initiate-support-session` permission** (§2) — two tools, two gates, per this ADR's "two separate capabilities with different gates"; and (b) the marker is **read directly, not as a Laravel gate**, because [ADR-0017 §1](0017-authorization-enforcement.md)'s `Gate::before` grants super-tier every ability — a gate-backed operator check would hand impersonation straight back to the President. See [ADR-0017 §5](0017-authorization-enforcement.md) for the general rule this instantiates.

> **Amendment 2026-12-13 (sessions survive a staging reseed, #1022):** staging sessions now survive a deploy, so an impersonation can outlast the reseed that rebuilt its accounts. The session saves the operator's id and email at the first become, beside the stored operator id, and keeps them across a rebase. A request is signed out when the operator id, or the impersonated Persona's id, now belongs to someone with a different email. It never resumes as a different Persona. See [ADR-0029](0029-tester-feedback.md).

## Context

The app distinguishes roles (volunteer, administrator today; finer-grained roles like committee chairs and schedulers are anticipated — see ADR-0001 and `GLOSSARY.md § Roles today`). Two distinct needs have surfaced around "acting as another user," and they are easy to conflate but have different threat models:

1. **Developer testing.** The maintainer needs to verify role-gated behaviour and UX across every role without maintaining a password for each seeded test profile and logging in and out constantly. Recreating role edge cases by hand on volunteer-pace spare time is the cost this avoids.

2. **Production support.** The volunteer base skews 70–80 years old. Phone support is dramatically more effective when the supporter can see the same screen state the volunteer sees ("I can't find my schedule" is far faster to resolve by viewing their account than by narrating clicks). The maintainer is also a volunteer and cannot reproduce every real-world account state on their own time, so seeing the real account is a genuine operational need, not a convenience.

These are **two features**, not one. Conflating them produces either an unsafe dev tool shipped to production or an over-locked support tool that defeats its purpose. This ADR separates them and defines the safety contract for each.

Relevant constraints:

- The data is more sensitive than "email and phone." Schedules reveal when a person is away from home; volunteer records may carry emergency contacts and accessibility notes.
- Hosting is in Canada specifically for data residency (ADR-0002), which puts **PIPEDA** in scope. PIPEDA does not forbid impersonation, but expects PII access to be purpose-limited, consented, and accountable. A silent "become anyone" backdoor is the posture it disfavours; a consented, logged, time-boxed support session is squarely defensible.
- The dominant real risk is **not** bulk PII theft. It is (a) loss of accountability ("who actually did this?") and (b) amplification (one phished admin = every account). Both are addressed by design below.

## Decision

Build **two separate capabilities** with different gates.

### 1. Dev user-switcher (non-production only)

A convenience for `local` and `staging` to switch between **seeded fake profiles**, one per role type, to test authorization and UX.

- **Environment is the hard boundary.** The feature must be _absent_ in production, not merely hidden. Enforce in two independent layers (belt-and-suspenders):
    - The route is only **registered** when `app()->environment('local', 'staging')` — in production the route does not exist (router returns 404 automatically).
    - The controller _also_ calls `abort_unless(app()->environment('local', 'staging'), 404)` — so even if a future refactor registers the route everywhere, the handler still refuses in production.
- UI may be a floating dev widget (Vercel-toolbar style) rather than typed URLs. **The widget is presentation only; the security boundary is the server-side route gate, never the visibility of the button.**
- Mechanism: Laravel's `Auth::login($user)` — a full **become**. No package (see "Considered alternatives"). _(Amended: the become is single-level and rebases to the original operator rather than stacking; a session-stored operator id + a persistent, tier-independent toolbar provide **Stop** — return to impersonator — and **Switch** — rebase to another Persona.)_
- UI is one stateful floating dev toolbar, shipped as a server-driven Inertia prop (like `chromeNav`/`rail`); the toolbar is presentation only — the security boundary is the server-side route gate + environment check, never the widget's visibility. Entry is ~~`non-prod AND (super-tier OR active impersonation session)`~~ _(Amended 2026-07-02:_ `non-prod AND (support_operator OR active impersonation session)` _— the dev-operator marker, split out of super-tier; see the amendment banner.)_; Stop needs only an active session.
- ~~Seeded profiles use predictable logins (e.g. `admin@example.test`, `coordinator@example.test`)~~ _(Amended: seeded profiles are realistic-identity **Personas** — realistic names + `@dmv.test` emails — one per authorization gate and membership standing, defined in a code **persona catalogue** that is the single source for seeding them, listing them in the toolbar, and the impersonation allowlist. The switcher becomes only catalogued Personas.)_ Known dev password on the accounts.
- ~~Operates on fake seed data only, so there is no PII or consent dimension.~~ _(Amended: backed by policy — **staging never holds real data** — so the dev tool has no PII or consent dimension by construction, not by luck. The impersonation allowlist (catalogued Personas only) is defence-in-depth behind the environment gate, not a privacy control.)_

### 2. Production support impersonation ("view-as")

A deliberately narrower, consented, audited capability for helping real volunteers.

- **View-as, not full become, by default.** The session is read-mostly: the supporter can navigate the volunteer's screens but cannot perform destructive or identity-changing actions (change password, change email, delete account, etc.). This covers the overwhelming majority of phone support and removes the worst failure modes. A full-impersonation capability, if ever truly needed, is a separate, more-gated decision — not granted by this ADR.
- **Just-in-time consent via a support code.** The volunteer initiates: a "Get help" action shows a short-lived (~15 min) numeric code on _their_ screen, which they read to the supporter over the phone; the supporter enters it to open a time-boxed view-as session. This gives consent + authentication + expiry in one mechanism an elderly user can operate ("read me the number on your screen"). No standing backdoor exists — access only opens when the volunteer opens it. (A settings-based standing pre-consent toggle is a possible secondary path, deferred.)
- **Every session is audit-logged** — who, whom, start, end, duration. Non-negotiable. This is the control that converts "backdoor" into "defensible support tool" for PIPEDA, volunteer trust, and the maintainer's own protection.
- **Persistent, loud banner** for the entire session ("You are viewing Jane Doe's account — End session").
- **Restricted initiator — an explicit, narrowly-granted permission.** Starting a session requires holding a dedicated _initiate-support-session_ permission — not merely being an administrator, and not implied by any officer or executive tier. It is modelled as an explicit named permission in the authorization model (the same mechanism used for other cross-cutting abilities), granted to the maintainer and any designated support helpers. This is deliberate least privilege: a supporter needs only to _open a consented, read-mostly view-as session_ — they should not need broad administrative power to do phone support.
- Time-boxed; the session auto-expires.

### Relationship between the gates

For the dev switcher, the environment check and any permission check combine with **AND**, never OR. The environment gate is the outer, non-negotiable wall (feature absent in production). A permission check is at most an _inner refinement within_ dev/staging (e.g. only seeded-admin profiles see the switcher). A permission check must **never** be the sole guard, because that would ship the auth-bypass to production and rest its safety entirely on the permission system being flawless forever.

The production support tool is a different feature with its own consent + audit + role gates, as above — it is not the dev switcher with a production flag flipped on.

## Considered alternatives

- **One tool gated only by a super-admin permission, available everywhere (the initial proposal).** Rejected for the dev switcher: a permission-only guard ships a complete auth-bypass to production whose safety depends solely on the permission system never having a bug, and it is circular — the tool used to test permissions would depend on the permission system being correct. Permission checks answer "who is allowed," not "should this exist here"; for this feature both questions must be answered, environment first. (A permission gate remains correct _inside_ the non-prod boundary and for _initiating_ the production support tool.)
- **Full impersonation ("become") in production from day one.** Rejected as the default. Most support is read-only; full become carries the destructive-action and password-change risks for marginal added benefit. Reserved as a separate future decision if a concrete need appears.
- **No production tool; reproduce issues from staging only.** Rejected. The maintainer is a volunteer; reproducing every real account state by hand is exactly the spare-time cost this avoids, and elderly-user phone support is materially better with shared screen state.
- **Admin can silently impersonate without volunteer consent.** Rejected on PIPEDA and trust grounds. The just-in-time code makes access volunteer-initiated and self-evidently consensual.
- **A package (e.g. `lab404/laravel-impersonate`).** Deferred per the rule of three (`docs/architecture.md`) and the "flag packages for review" rule (CLAUDE.md). The dev switcher is a small controller over `Auth::login()`; the production tool's value is in the consent/audit/view-as constraints, which a generic package does not provide out of the box. Revisit if the mechanics grow.

## Consequences

### What this enables

- Fast role/UX testing across every role in dev/staging without per-profile login juggling.
- Effective phone support for an elderly user base, with the supporter seeing real screen state.
- A privacy posture that is defensible under PIPEDA: consented, time-boxed, audited, purpose-limited.

### What this requires

- The role system must exist first — both capabilities are downstream of roles being modelled (ADR-0001 defers the role representation to "when the second role-bearing feature lands"; this may be that moment). Seeding "one profile per role" presupposes role types exist. The authorization model now being defined supplies both the role types the dev switcher seeds against and the explicit _initiate-support-session_ permission the support tool gates on.
- A seeder producing one fixed-login profile per role for non-production.
- Server-side environment gating on the dev-switcher route (two layers).
- For the production tool: a support-code issue/verify flow, a time-boxed view-as session mechanism, an audit log table, a session banner, and the explicit _initiate-support-session_ permission.
- The view-as session must enforce read-mostly restrictions at the policy/gate layer, not just in the UI.

### What we accept

- The production support tool is real PII-access surface. We accept this deliberately, mitigated by consent + audit + view-as + expiry + restricted initiator. The audit log is the accountability backstop.
- Maintenance of a bespoke support flow rather than a package, in exchange for the consent/audit/view-as semantics we specifically want.

### Open implementation questions

- Who holds the _initiate-support-session_ permission in practice (the maintainer alone at first; whether designated volunteer supporters are granted it later).
- Code length / lifetime / rate-limiting specifics for the support code.
- Precise boundary of "read-mostly" — which actions are blocked in view-as.
- Audit log retention period and whether the impersonated volunteer can see their own support-session history (a trust-positive option).
- Whether a standing pre-consent toggle is ever added alongside the just-in-time code.
- Whether full "become" is ever needed beyond view-as.

## References

- ADR-0001 — roles and identity (role representation deferred; this feature depends on it)
- ADR-0002 — Canadian data residency / PIPEDA scope
- [ADR-0011](0011-authorization-model.md) — authorization model; the _initiate-support-session_ gate is an explicit named permission in its terms, and the restricted-initiator design here depends on it.
- `GLOSSARY.md § Roles today` — anticipated finer-grained roles
- `docs/architecture.md` — rule of three; package-flagging
- CLAUDE.md § Hard rules — never bypass authorization checks for document downloads (the view-as read-mostly boundary must not become a path around document policies)
