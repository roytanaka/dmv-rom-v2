---
status: accepted
date: 2026-12-30
accepted: 2026-12-30
amended: 2026-12-31
---

# PostHog analytics

Beta opens to all Members on February 1, 2027. We want to know which pages people use, what they click and where they get stuck (#1271). The **Sign-in log** already answers who signed in and when. [Sentry](0024-emailing-model.md) covers crashes, not use. PostHog's free plan (1,000,000 events a month) covers the rest.

> **Amended 2026-12-31.** The first version (2026-12-30) sent anonymous page counts only: a route name, a language and a device type, behind a `before_send` allowlist, with nothing that could identify a Member, because PostHog Cloud is outside Canada ([ADR-0002](0002-stay-on-stormweb-shared-hosting.md)). Roy decided page counts alone can't show where people get stuck, and that the app's use data is not sensitive enough to need that. This version sends page addresses and clicks and identifies each Member by Member ID. Session recording stays off.

## Decision

1. **PostHog, EU region, off by default.** Package `posthog-js`. The project key comes from `POSTHOG_KEY` in each environment's `.env`, the host from `POSTHOG_HOST` (default `https://eu.i.posthog.com`). With no key the server shares no `analytics` prop, the browser never imports PostHog, and no request is made. Tests force the key empty. Only Beta (and later production) sets a key; staging stays off.

2. **Page views by hand, clicks by PostHog.** After each Inertia visit (Inertia's `navigate` event) the app sends one `$pageview` carrying the route name (`members.show`, the same in both languages) and the locale, and registers both so every click on the page carries them too. A reload of the same address is not a new visit. PostHog's own capture is on for clicks (autocapture), rage clicks, dead clicks, heatmaps and page leaves, with PostHog's usual properties: the full address, page title, referrer, browser, device and the text of what was clicked.

3. **Each Member by Member ID.** A signed-in Member is identified with `identify(<Member ID>)` and three person properties: their Category, whether they hold an officer role in any Group, and whether they are super-tier. Their name and email are never sent by the app. A guest stays anonymous. After sign-out the app calls `reset`, so the next person on a shared computer starts with a fresh anonymous ID.

4. **What is not sent.** No session recording. No field values: PostHog's autocapture leaves out what is typed into inputs, and the app adds no form data to any event. No exceptions (Sentry has those).

5. **No support sessions.** While a Support-operator is impersonating a Member, the server shares no `analytics` prop and the browser sends nothing, so an operator's clicks never land on a Member's ID.

6. **IP addresses.** The PostHog project keeps **Discard client IP data** on.

7. **Members are told.** The Beta FAQ says, in English and French, that the app records which pages and buttons Members use, tied to their Member number, to improve the app.

8. **The account.** The PostHog organization and Sentry belong to the shared address dev@dmv-rom.ca, not a personal account, so access passes to whoever maintains the app.

## How this fits ADR-0002

ADR-0002 keeps Member records in Canada: the database and every stored file stay on Stormweb. What PostHog holds is a record of use: Member IDs, Categories, page addresses and the text of clicked buttons and links. Page titles and clicked links can include another Member's name, for example on a Member's page or in the Member list. Roy accepted this on 2026-12-31: it is use data for improving the app, not Member records, and it is not the personal information ADR-0002 protects (home addresses, emergency contacts, phone numbers, which are typed in fields or shown as text that is not clicked). Turning on session recording would change that, since recordings show whole pages, so it needs its own decision.

## Considered options

- **Anonymous page counts only** (the 2026-12-30 version). Dropped 2026-12-31: it can't show where people get stuck, return visits or paths through the app.
- **Self-hosted PostHog or another tool in Canada.** Needs a server or a container host, which ADR-0002 ruled out.
- **Mask all clicked text** (`mask_all_text`). Keeps names out of click events, but clicks then read as "a link" or "a button", which defeats the purpose. Kept as the one-line switch if names in click events become a problem.
- **Session recordings.** Left out for now (Roy, 2026-12-31). They would need every records page masked, so they are a separate decision.

## Consequences

- PostHog's Web analytics and Paths work, since page addresses are sent.
- An ad blocker can stop PostHog loading. The counts are a floor, not a total.
- Turning on session recording, or sending a name or email, needs this ADR amended first.
