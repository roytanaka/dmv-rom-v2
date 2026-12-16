---
status: accepted
date: 2026-12-12
accepted: 2026-12-12
---

# News Posts follow email Audiences, not a News Editor role

From a grilling session on 2026-12-12, prompted by Feedback item 112: the President saw "New post" with an empty Posting group list and got a 403. News becomes **Posts** for one of two **Audiences**, All Members or one Group's Whole Group, and who may post follows the people who already speak for those Audiences: an **org-wide sender** for All Members, and that Group's **Officers** for a Group. So the `announcements` Group capability and the **News-editor** role are retired. This **replaces the `announcements` amendment to [ADR-0010](0010-group-model.md)** and **the "Can edit news" bullet of [ADR-0017 §5](0017-authorization-enforcement.md)**, and the News-editor example in [ADR-0011](0011-authorization-model.md). See `GLOSSARY.md` for **Post** and **Pinned Post**.

## Considered Options

- **Keep the capability and role, and fix the empty list** (super-tier gets every announcements-on Group). Dropped: it fixes the 403 but keeps a second permission system beside email's, a role few Groups would ever be given, and one org-wide feed with no way to speak to just a Group.
- **Give Communications its own stewardship for posting.** Dropped: super-tier can already make Communications an **org-wide sender** on DMV Settings if its members should post to everyone, at the cost of also letting them email everyone. Off by default.

## Consequences

- Posting to a Group is stricter than emailing it: any member may email Whole Group, but only an Officer may post to it, because a Post stays on everyone's feed.
- On News, a Group Post is read by every member of that Group who has not departed, on leave or inactive included; the email copy follows the Whole Group Audience exactly.
- Super-tier reads another Group's Posts only on that Group's page and its News link, to moderate them; their main feed and its filter chips show only the Groups they belong to (#1021).
