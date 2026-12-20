---
status: accepted
date: 2026-12-20
accepted: 2026-12-20
---

# Meetings have Participants, and their files belong to the meeting

From a grilling session on 2026-12-19 and 2026-12-20, after Roy's Beta review with Adrian, who called Meetings the main blocker. Today a **Meeting** belongs to one **Group**, only that Group's members see it, and its agenda, minutes and report are three pasted links. The Legacy app instead had three kinds of meeting per committee: General, Executive and Training Sessions. GI also had Trainer Meetings, shown only to trainers. Its Executive meetings hid their minutes and reports from non-officers, and its chairs credited meeting hours from an attendance list. We replace the kinds with one idea, **Participants**: the people a meeting is for. A meeting still belongs to one Group, and that Group's Secretaries and Chair run it. See `GLOSSARY.md` for **Meeting**, **Participant**, **Attendee** and **Executive**.

## Decision

1. **A meeting belongs to one Group.** There is no "host" and no separate Meetings page. The Group's Secretaries and Chair add, edit, publish, copy and delete it, and add its files. A parent Group's Chair gets nothing from parentage, as in [ADR-0036 §11](0036-group-administration.md). The Legacy app let them, but v2 keeps that rule. Legacy "assistants" were extra Secretaries, and a v2 roster already allows several.
2. **Participants are chosen as whole Groups, a Group's Executive, and named people.** They start as the meeting's own Group, so a normal meeting needs nothing picked. Picking a Group means its own roster, not its sub-groups. Picking DMV means every Member. A Group's **Executive** is every membership that holds a role there, the set ADR-0024 calls "the Group's officers". A named person can be anyone with a record, such as a board member or a trainee. A Group follows its roster as it changes, so a new Executive member can read last year's minutes. Only present standing counts ([ADR-0024 §5](0024-emailing-model.md)). A training cohort is a sub-group with its own Meetings, so its sessions need no picking either.
3. **Who sees what.** Any signed-in Member sees a published meeting's title, date, place and Group. Only Participants, the Group's Secretaries and Chair, and the super-tier can open its files and video link. The agenda is included: the Legacy app showed agendas to everyone, but one rule is easier to explain now that Participants are chosen on purpose. This **amends [ADR-0037 §2](0037-group-tab-visibility.md)** for Meetings: a non-member now sees the list, not just the join prompt.
4. **Files belong to the meeting.** Each meeting has at most one agenda and one minutes file, and any number of reports. They are uploads, not links, stored and downloaded through the document storage layer ([ADR-0003](0003-document-storage-architecture.md)) with a policy check. They do not sit in the Group's Document library. A library Folder can't say "these Participants only". The agenda can be added when the meeting is created. Minutes and reports come later. A new upload replaces the old file. The Legacy app kept v1 and v2 copies, but nobody could see them.
5. **Draft, publish, copy, delete.** A new meeting is a draft, which only the Group's Secretaries and Chair see. Publishing it puts it on the Group's Meetings tab and in each Participant's **My Calendar**, under a new Meetings option in Show. No email is sent; the Secretary can send one from the Group's Email. **Copy** makes a new draft with the same title, Participants, location and video link. Only a draft can be deleted. A published meeting can go back to draft, because past **Meeting hours** point at it. There are no replies: a meeting is not an **Invitation**.
6. **Attendance waits for Cutover.** Beta gets Participants, files and My Calendar. At Cutover, a Secretary ticks the **Attendees** from the Participants and enters one meeting length, and each Attendee is credited that many **Meeting hours**, as in the Legacy app. Until then, imported meeting hours still show in reports ([ADR-0022](0022-hours-and-statistics-model.md)).
7. **Import.** General meetings import with the whole Group as Participants, and Executive meetings with the Group's Executive. Their files now import too. GI and Outreach section 1 and 2 meetings (Training Sessions, Trainer Meetings, Tours) import onto the committee with the whole Group. Today the import reads those section numbers as sub-group ids, and that is a bug. Meeting files attach to their meetings rather than to yearly "Meetings" Folders.
8. **Behind a feature flag** until it is finished, then on for Beta ([ADR-0042](0042-releases-versions-and-feature-flags.md)).
9. **"Executive", not "officers", on screen.** Adrian's word. The Email Audience "The group's officers" becomes "The group's Executive". **DMV Executive** stays the name of one Group. Picking it as a whole Group means its roster, while "DMV · Executive" means DMV's own role holders.

## Considered Options

- **Keep the Legacy kinds** (General, Executive, Training) as a field. Rejected: each kind is just a different set of Participants, and Training needed a list the Legacy app never had.
- **One org-wide Meetings page.** Rejected: My Calendar already lists what a Member is part of, and each Group's Meetings tab is the archive.
- **Meeting files in the Group's Document library**, which is where today's import puts them. Rejected: a Folder's visibility can't follow a meeting's Participants.
- **Participants frozen when the meeting is published.** Rejected: new Executive members need the old minutes.
- **Saved "cohort" lists of people.** Rejected: a sub-group already is one, with a roster and its own Meetings.
