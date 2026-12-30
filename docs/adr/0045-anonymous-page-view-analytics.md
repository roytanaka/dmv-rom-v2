---
status: accepted
date: 2026-12-30
accepted: 2026-12-30
---

# Anonymous page-view analytics with PostHog

Beta opens to all Members on February 1, 2027. We want to know which pages people use and where they stop, without recording who they are (#1271). The **Sign-in log** already answers who signed in and when; this does not try to. [Sentry](0024-emailing-model.md) covers crashes, not use. PostHog's free plan (1,000,000 events a month) covers the counting, but PostHog Cloud hosts only in the US and the EU, and [ADR-0002](0002-stay-on-stormweb-shared-hosting.md) keeps Member personal information in Canada. So this ADR sends PostHog page counts that identify nobody.

## Decision

1. **PostHog, EU region, off by default.** Package `posthog-js`, **flagged for package review** in the pull request. The project key comes from `POSTHOG_KEY` in each environment's `.env`, the host from `POSTHOG_HOST` (default `https://eu.i.posthog.com`). With no key the server shares no `analytics` prop, the browser never imports PostHog, and no request is made. Tests force the key empty.

2. **Page views only, sent by hand.** The SDK captures nothing by itself: autocapture, automatic page views, page leaves, dead clicks, heatmaps, exceptions, web vitals, session recording, surveys and feature flags are all off. It is loaded from the `no-external` build with external scripts off, so it never fetches more code from PostHog. After each Inertia visit (Inertia's `navigate` event), the app sends one page view. A reload of the same address (a partial reload, a form sent back with errors) is not a new visit.

3. **What a page view carries.** The route name (`members.show`, the same in English and French), the locale, and PostHog's device type (Desktop, Mobile or Tablet). PostHog also needs its project key, a random ID it makes up for the browser tab, the tab's visit ID and the marker that keeps the event anonymous (`$process_person_profile: false`), plus its library name and version. That is all.

4. **An allowlist, not a blocklist.** PostHog's `before_send` hook (`keepAllowlisted` in `resources/js/lib/analytics.ts`) keeps a page view with only the properties in §3 and drops every other event and every other property, `$set` and `$set_once` included. The page title (a Member's or Applicant's page is titled with their full name), the full address, path, query string (which can hold search text), referrer, screen size, browser and operating system never leave the browser. The route name comes from the server, so it never holds a record's ID.

5. **Never identify.** The app never calls `identify` or `alias`, and never sends a Member ID, name, email, Group membership, role or Category. No person profiles are made (`person_profiles: 'identified_only'` with nothing identified).

6. **One browser tab, no cookie.** PostHog keeps its random ID in the tab's `sessionStorage`, so a visit hangs together across pages and reloads, but the same person is not followed from one day to the next, and no cookie is set.

7. **No support sessions.** While a Support-operator is impersonating a Member, the server shares no `analytics` prop and the browser sends nothing. Page views start again once the support session ends.

8. **No IP addresses.** The PostHog project has **Discard client IP data** turned on before the key is set in any environment. The browser cannot stop PostHog's servers seeing the connection's address, so this setting is what keeps it out of the stored events. The setup steps are in `docs/production-deploy.md` § PostHog.

9. **Members are told.** The Beta FAQ says, in English and French, that the app counts page visits anonymously.

## How this fits ADR-0002

ADR-0002 keeps Member personal information in Canada. A page view under §3 to §8 holds nothing that identifies a Member or that could be tied back to one: a route name, a language, a device type and a random ID that lasts for one browser tab. No personal information is sent, so none leaves Canada. Like Sentry's scrubbed crash reports ([ADR-0024](0024-emailing-model.md) §10), the payload is the residency story: the data at PostHog is counts.

## Considered options

- **Self-hosted PostHog or another tool in Canada.** Needs a server or a container host, which ADR-0002 ruled out for this project.
- **Server-side counting from our own logs.** Stays in Canada, but Inertia visits after the first page don't reach a page-level log with the device and language in one place, and building reports by hand costs more than the question is worth.
- **A blocklist of known-bad properties.** Dropped: any property PostHog adds in a later version would be sent until someone noticed. The allowlist sends nothing new until we add it.
- **Cookieless mode.** PostHog's cookieless mode needs a project setting and hashes the IP address on PostHog's servers. `sessionStorage` gives the same "no cookie, no tracking across days" result without sending more to PostHog.
- **Session recordings and heatmaps.** Out of scope: they need every piece of page text masked, so they are a separate decision.

## Consequences

- PostHog's Web analytics dashboard and its URL-based Paths read `$current_url`, which is never sent. Reports break down page views by the `route` property instead.
- Unique visitors are counted per browser tab, not per person, so the numbers run high when one person opens several tabs.
- An ad blocker can stop PostHog loading. The counts are a floor, not a total.
- Adding a property to a page view means changing `ALLOWED_PROPERTIES` and its test, and checking it against §4 and ADR-0002.
