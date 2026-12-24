---
status: accepted
date: 2026-11-05
accepted: 2026-11-05
---

# Objects as a capability with their own tab, and Tours edited on theirs

From a grilling session on 2026-11-04 and 2026-11-05. It makes **Objects** a Group capability, `has_objects`, with an **Objects** tab where Members browse them and officers manage them. It gives Objects and **Tours** a link to a **Folder** in the Document library. It ports the Gallery Interpreters' favourites and the Object usage report. It moves the Tours cards from Settings to the Tours tab, the same move Objects makes. It **amends [ADR-0026 §3](0026-gallery-interpreters-self-serve-shifts.md)** (the sign-up rule and the gate), **[ADR-0027 §2](0027-group-settings-tab.md)** (the setting/record rule), **[ADR-0036 §5](0036-group-administration.md)** (six capability flags become seven) and **[ADR-0037 §1](0037-group-tab-visibility.md)** (one new row in the tab matrix). See `GLOSSARY.md` for **Object**, **Favourite** and **Tour**.

The rule for the legacy parts is the faithful-port rule: keep the Legacy app's design, and deviate only for a security defect or a fundamental flaw. Each deviation is listed in §11.

## Context

Objects are the main thing Gallery Interpreters (GI) work with. In v2 today an Object is a name, an active flag and a sort order ([ADR-0026 §3](0026-gallery-interpreters-self-serve-shifts.md)). An officer edits the list in a card on the Settings tab. A Member sees it only in the sign-up and self-serve dialogs on the Scheduling tab. The gate is the scheduling capability: a Group without `has_scheduling` cannot have Objects.

That gate is wrong for the second Group that keeps objects. Outreach's `outreachObjects` go with presentations, not shifts. GI's legacy menus show what a Member does with Objects outside a shift: read the Object's information package, and post a favourite with a note on why they like it. The information packages are Documents in v2 ([ADR-0030](0030-document-library.md)). Nothing links an Object to them.

Tours have the same shape one step ahead. A Tour has its own tab ([ADR-0033](0033-tours-and-tour-qualifications.md)), but an officer edits Tours and the Tour rules in two cards on the Settings tab. ADR-0027 §2's rule, "a setting moves, a record stays", put them there. Tours are the one list with its own tab that is edited on a different tab. Objects would be the second as soon as they get a tab. Docents' tour data sheets are Folders named after Tours ([ADR-0030 §2](0030-document-library.md)), with no link between the two.

## Decision

### 1. `has_objects`, the seventh capability

**A Group switches Objects on with its own flag, `has_objects`.** Objects no longer depend on `has_scheduling`. The super-tier sets the flag on the structure form in DMV Settings, beside the other six ([ADR-0036 §5](0036-group-administration.md)).

- **Reserving an Object on a Sign-up needs both flags on.** With `has_scheduling` off, the Objects tab still works, and nothing can reserve an Object.
- **The flag cannot go off while any future Sign-up in the Group carries an Object.** The form blocks the save and gives the count. This follows the role guard of ADR-0036 §5. The officer removes the Objects from those Sign-ups first, or waits. Past Sign-ups and the Object rows stay. The tab and its routes return 404 while the flag is off, as for every other capability.

**Seeded on:** Gallery Interpreters only. Outreach stays off until its presentations work is specced. Docents and Guides du ROM stay off, because their objects are Folders.

### 2. The name stays "Object"

**The capability, the tab and the record are called Object.** GI and Outreach both lend out real museum handling objects, and their Members say "object". Favourites and information packages make sense only for museum objects. The general part of the model already works for any lendable thing: a Sign-up reserves it, it cannot be double-booked, and an off-site kind widens the hold. If a Group someday lends something that is not a museum object, a per-Group display label can be added then (§12).

### 3. The Objects tab

**A new Group tab, Objects, placed after Tours.** It shows while `has_objects` is on. Its row in the [ADR-0037 §1](0037-group-tab-visibility.md) matrix copies the Tours row:

| Tab     | Non-member       | Member | Officer extras                 |
| ------- | ---------------- | ------ | ------------------------------ |
| Objects | join prompt (§2) | yes    | Scheduler/Chair manage Objects |

_(Rewritten 2026-12-15, before anything was built, from the design pass on the tab: "list and detail", option C of the Objects tab design canvas. The first version listed the Objects in sort order with an **Out** badge and the Favourites below.)_

**The tab is a list and a detail, with two views: Objects and Favourites.** A switch at the top picks the view. The view and the selected Object live in the tab's own address, `?view=favourites` and `?object=12`, so Back, refresh and a shared link all work. There is still no separate page per Object. On a phone the list and the detail are two screens, with a Back link.

**The Objects view:**

- **The list.** Every Available and Unavailable Object, **A to Z**, with a search box. An Unavailable Object carries an **Unavailable** badge. Officers also see a closed **Archived (n)** line under the list; opening an Archived Object lets them restore it. Members do not see Archived Objects.
- **The detail** of the selected Object: its name, its comment, its status, its information package (the linked Folder, §5), two figures and its coming reservations.
    - **Past 12 months:** the number of Sign-ups that carried the Object in the last twelve months, up to today. A rolling year, so the figure does not drop to nothing every April. The usage report (§9) keeps the fiscal year and units; this is the quick glance.
    - **Last used:** the date of the most recent past Sign-up that carried it.
    - **Coming up:** each future Sign-up that carries it, with the date, time, Member and shift kind. Hidden while `has_scheduling` is off.
- **Officer actions** in the detail: Rename, edit the comment, Change folder, Mark Unavailable / Make Available, Archive / Restore. **Add Object** opens a dialog for the name and an optional Folder, then selects the new Object.

**There is no Out badge.** A badge that names the next reservation reads as "you cannot have it", when the Object may well be free at the time a Member wants. The picker answers the real question at the right moment (§7). Coming up shows the reservations as dates, which read as "booked at these times".

**The Favourites view** is the Group's Favourites (§8) in one table, sorted by Object: the Object, the note, the poster and the like count, with Like, and Change and Remove on the viewer's own rows. **Add Your Favourite** picks from Available and Unavailable Objects. The Objects view shows no Favourites.

### 3a. Object status, comment and order

**An Object has a status: Available, Unavailable or Archived.** It replaces the active flag.

- **Available:** listed, and a Member can reserve it.
- **Unavailable:** out of rotation for a while, such as a broken Object at conservation. It stays on the list with a badge, and the picker shows it greyed out with "Unavailable". The comment says why.
- **Archived:** off the list. Only officers see it, under Archived (n), and they can restore it. The picker leaves it out.
- **An Object is never deleted.** Past Sign-ups and the usage report keep its name. A mistyped new Object is renamed or archived.
- **Changing an Object with future Sign-ups to Unavailable or Archived is allowed, with a warning** that gives the count ("3 upcoming sign-ups have this object"). Those Sign-ups keep the Object; Coming up lists them so the officer can follow up. Blocking would keep a broken Object Available until every Sign-up is sorted out.
- **A name stays unique in the Group, Archived Objects included.** When an officer adds a name that an Archived Object already has, the dialog offers to restore that Object instead.
- **The sign-up rule** of [ADR-0026 §3](0026-gallery-interpreters-self-serve-shifts.md) ("a self-serve Sign-up must carry at least one Object") counts Available Objects only, so a Group whose Objects are all Unavailable is not blocked.

**An Object has an optional comment**, up to 255 characters, written by an officer and shown to Members in the detail. It is ported from legacy's `giArtefact.Comment`.

**Objects are always A to Z**, on the tab, in the picker and in the usage report. The authored sort order and its reorder action are removed. Legacy always sorted by name; the up-and-down reorder was a v2 addition, and the picker is a searchable list anyway.

### 4. A list that has its own tab is edited on that tab

**[ADR-0027 §2](0027-group-settings-tab.md) gains one rule:** a list that has its own tab is edited on that tab, not on Settings. The rule "a setting moves, a record stays" still holds for everything else.

- **The Objects card leaves Settings** for the Objects tab.
- **The Tours card and the Tour rules card leave Settings** for the Tours tab. Their gates do not change: Vetting (with Chair) manages Tours, and Chair manages the Tour rules ([ADR-0033](0033-tours-and-tour-qualifications.md)).
- Shift kinds stay on Settings. They have no tab of their own.

This is the same reason ADR-0027 gave for keeping the About text on the Overview: the officer edits a thing in the place where it is read.

### 5. A Folder link on each Object and each Tour

**`objects.folder_id` and `tours.folder_id`: nullable, set by the officer from the Group's own Folders.** The Objects and Tours tabs show the link to Members, and the Member opens the Folder in the Document library. The reader's access to the Folder is checked as usual. A Member who cannot read the Folder sees the name without a link.

- **The library never depends on Objects or Tours.** The dependency goes one way and is nullable. When a Folder is deleted, the link clears.
- **The library keeps its own names.** [ADR-0030 §2](0030-document-library.md) accepted that a Tour's name exists twice, once as the Tour and once as the Folder. The link does not change that. A rename still needs two edits.
- **The demo seed links each Docents Tour to its Folder of the same name.** The seeder already builds both.

### 6. Who manages

**A new `ObjectPolicy`, gated on `has_objects`.** `manage` lets the Group's Scheduler and Chair add, rename, reorder, deactivate and link Objects, and remove any Favourite (§8). `view` lets the Group's Members see the tab. `SchedulePolicy::manageObjects` is removed. No new role. When Outreach is specced, it decides whether its presentations maintainer needs this right.

### 7. Reserving Objects

**[ADR-0026 §3](0026-gallery-interpreters-self-serve-shifts.md)'s sign-up rule becomes:** when `has_objects` is on and the Group has an Available Object (§3a), a self-serve Sign-up must carry at least one. The clash rule and the off-site hold do not change.

**The picker marks taken Objects before save.** When the dialog has a start and a length, it asks the server which Objects are held then. Each held Object shows as disabled, with "Taken at :when". An Unavailable Object shows as disabled, with "Unavailable"; an Archived Object is not listed (§3a). The list is A to Z. The server check on save stays, and it is still the rule. The picker only shows the answer early.

### 8. Favourites

**A Favourite is one Member's note on one Object: the Object and a "why I like it" text of up to 255 characters.** It is ported from legacy GI's `giFavourite` and `giFavouriteLikes`.

- **Any Member of the Group adds a Favourite**, one per Member per Object.
- **Every Member of the Group sees every Favourite** on the Favourites view of the Objects tab (§3): the Object, the note, the poster's name and the like count.
- **A Member likes a Favourite once.** There is no unlike. The poster's own like is added when they post, so the poster cannot like it again. This is the legacy design.
- **The poster edits or removes their own Favourite.** An Object manager (§6) may remove any Favourite. The server checks both.
- **A Favourite on an Archived Object is hidden.** The row stays and shows again if the Object is restored. A Favourite on an Unavailable Object still shows.

### 9. The Object usage report

**A port of legacy GI's Object Usage Statistics, under the Hours tab's reports**, beside the Tour Summary ([ADR-0032 §12](0032-docents-gdr-bookings.md)). It uses the same shape as the Tour Summary: a print page and a CSV export, one fiscal year (April to March) selected with `?fy=YYYY`, and the `viewReports` gate (Chair or Statistician of the Group or an ancestor, and the super-tier).

- **It counts units, not visitors and not Sign-ups.** For each Object, it adds up the units of every Sign-up that carries the Object. A unit is the Shift's length divided by the Group's `self_serve_unit_minutes`. Legacy sums `gischeduledTours.Count`, which is units.
- **Rows are Object × shift kind.** Columns are the year total and one column per month.
- **Only past months count.** Legacy skips the current month and later. Sign-out is not required: legacy counts every filled row.

### 10. Trainers stay out

Legacy GI keeps a list of Trainers, which is a flag on a GI Member that the Chair sets. It is a role question for GI, not an Objects question, and it is not decided here (§12).

### 11. Deviations from the Legacy app

1. **A Favourite has no gallery.** Legacy pairs each favourite with a gallery from `giGalleryTheme`, and keeps one per Object and gallery. v2 has no gallery record: galleries became Folders and shift kinds. A gallery picker would tie Favourites to the shape of the library. A Favourite is the Object and the note, one per Member per Object. The import adds the legacy gallery name to the front of the note, so the text is not lost.
2. **The server checks who may edit or remove a Favourite.** Legacy hides the buttons and checks nothing on the server.
3. **An Object manager may remove any Favourite.** Legacy gives no one this right. A shared, Member-written list needs a moderator.
4. **Unavailable and Archived are two states.** Legacy has one switch, `hasObject` Yes/No, on the catalog row, and a row set to No drops out of the picker and every Object list. v2 keeps an Unavailable Object visible with a badge, because it is coming back, and adds Archived for one that is not.

### 12. Not decided here

- **Trainers** (§10).
- **A per-Group display label** for Objects (§2). Add it when a Group lends something that is not a museum object.
- **Outreach.** Its objects go with presentations. Turning `has_objects` on for Outreach, and who manages its Objects, wait for that spec.

## Interaction with the import

- `giArtefact` rows with `hasObject = 1` → Objects, status Available, with `Comment` as the Object's comment ([ADR-0026 §10](0026-gallery-interpreters-self-serve-shifts.md), amended). Rows with `hasObject = 0` are documents, not Objects, unless a Favourite or a GI Sign-up names one: that row is a retired Object (§11.4) and becomes Archived, so the Favourite and the Sign-up keep it. A catalogue row Legacy deleted becomes Archived too, when a GI Sign-up that chose it alone still holds its name. Live rows keep their names; a retired row whose name is taken gets its Legacy ID after it. _(Amended 2026-12-23, [#1245](https://github.com/roytanaka/dmv-rom-v2/issues/1245): every row in a gallery that legacy shows also imports as a Document, with or without an object. The file of an Object's row is its information package. The import does not link the two: the Folder link stays v2's, §5.)_
- v2 Objects retired before §3a ships become Archived.
- `giFavourite` → Favourites. The legacy gallery name goes at the front of the note (§11). If a Member has more than one favourite on the same Object, the import keeps the earliest and appends the other notes to it.
- `giFavouriteLikes` → likes. The import skips the poster's own like when it would duplicate the like added on post.
- **v2-only** (add to the [ADR-0036](0036-group-administration.md) list): `has_objects`, `objects.folder_id`, `tours.folder_id`.

## Considered alternatives

- **Keep Objects behind `has_scheduling`.** Rejected. Outreach keeps objects for presentations, not shifts. A flag of their own costs one column and gets an admin home in DMV Settings for free.
- **A general name, such as Item or Resource.** Rejected for now (§2). "Item" is vague, "Resource" is IT language, and neither fits Favourites or information packages.
- **A Tour or an Object that owns and creates its Folder.** Rejected. ADR-0030 kept the library free of scheduling, and this would merge them again.
- **Leave the Tours and Objects cards on Settings.** Rejected. An officer would edit a list on one tab and read it on another. The ADR-0027 rule was written before any list had its own tab.
- **A Favourite with a Folder as its gallery.** Rejected (§11).
- **An unlike toggle.** Rejected. It costs almost nothing, but legacy has no unlike, and no Member has asked for one.
- **An Out badge on the list** (this ADR's first §3). Dropped before it was built: a badge naming the next reservation reads as "unavailable" when the Object may be free at the Member's time.
- **A manual sort order.** Dropped (§3a). Legacy sorts by name, and nobody needs to maintain an order for a searchable list.
- **A Delete action for an Object never reserved.** Rejected (§3a). Archive covers it, and one way out is easier to explain.
- **Blocking Unavailable or Archived while future Sign-ups carry the Object.** Rejected (§3a). A broken Object would stay Available until every Sign-up was dealt with.
- **A page per Object.** Rejected. The detail lives in the tab's address (`?object=`), which gives Back and shareable links without a route of its own.
- **A usage report that counts visitors.** Rejected. Legacy counts units, and the report answers how much each Object is out.

## Consequences

- **A seventh capability flag**, `has_objects`, on the structure form in DMV Settings. GI's seed turns it on.
- **A new Objects tab**, after Tours, and a new row in the ADR-0037 matrix.
- **New tables:** `favourites` and `favourite_likes`. **New columns:** `groups.has_objects`, `objects.folder_id`, `tours.folder_id`, `objects.status` (replaces `objects.active`) and `objects.comment`. **Dropped:** `objects.sort_order` and the reorder route.
- **`ObjectPolicy`** replaces `SchedulePolicy::manageObjects`.
- **Settings loses three cards:** Objects, Tours and Tour rules. Each goes to its tab.
- **The self-serve and sign-up dialogs** ask the server which Objects are held before save.
- **A new report under Hours:** Object usage, print and CSV.
- **Help articles** ([ADR-0025](0025-help-centre.md)): a new Objects article. Re-shoot `objects-and-off-site-stations`, `tours-and-qualifications`, `group-settings` and `write-your-own-shift`.

## References

- [ADR-0026](0026-gallery-interpreters-self-serve-shifts.md): Objects, the clash rule and the off-site hold. §3 amended here.
- [ADR-0027](0027-group-settings-tab.md): the Settings tab. §2 amended here.
- [ADR-0030](0030-document-library.md): the Document library and the twice-named Tours.
- [ADR-0032](0032-docents-gdr-bookings.md): the Tour Summary, the pattern for §9.
- [ADR-0033](0033-tours-and-tour-qualifications.md): Tours and the Tours tab.
- [ADR-0036](0036-group-administration.md): capability flags, the role guard and the v2-only list. §5 amended here.
- [ADR-0037](0037-group-tab-visibility.md): the tab matrix. §1 amended here.
