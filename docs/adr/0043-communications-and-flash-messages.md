---
status: accepted
date: 2026-12-18
accepted: 2026-12-18
---

# Communications is one page to speak to the DMV, and a Flash Message is its own thing

From a grilling session on 2026-12-18 ([#1116](https://github.com/roytanaka/dmv-rom-v2/issues/1116), [#1119](https://github.com/roytanaka/dmv-rom-v2/issues/1119)). The Legacy app has no Communications page. Org-wide email lives on Who's Who, News is edited by the DMV Chair, the Secretary and the Communications sub-committee, and Flash Messages have their own DMV menu item. v2 departs from that on purpose: **Communications** in **Officer Tools** is the one place an **org-wide sender** speaks to the whole DMV. It has two tools. The first writes one message and sends it as a **Broadcast**, a **Post**, or both. The second holds the **Flash Messages**. A Flash Message stays its own noun, separate from a Post, because it is written differently: it pops up at sign-in and is gone once the reader hides it. See `GLOSSARY.md` for **Communications** and **Flash Message**.

## Decision

1. **Gate.** The Communications row and page are for an **org-wide sender** and the super-tier only (`Member::isOrgWideSender()`). A Group's **Officers** keep emailing and posting to their own Group from the Group page.
2. **Post or email.** One form, with an org-wide **Audience** from [ADR-0024 §5](0024-emailing-model.md) and two ticks: Post to News and Email. Post to News is offered only when the Audience is All Members, because a Post has no other org-wide Audience ([ADR-0040](0040-news-posts-follow-audiences.md)). It reuses the existing composer and endpoints. The News page and the Directory keep their own ways in; Communications adds a front door and replaces neither.
3. **Flash Message.** It has the same two Audiences as a Post (All Members, or one Group's Whole Group) and the same rule for who may send each one. That is stricter than the Legacy app, which let any poster target any committee. It is rich text with no images, of any length, in one language as written, and signed by its author. An end date is required and defaults to 10 days out, as in the Legacy app. The sender, or anyone else who may send to that Audience, can end it early or edit it.
4. **Where a Flash Message is written: only on Communications**, as in the Legacy app's one Flash Messages page. Its To offers All Members and each Group where the sender is an **Officer**, and its list shows every live message the viewer may change. A Group page has no Flash Message control. Every active Group's Chair is already an org-wide sender, so nearly everyone who posted in the Legacy app reaches the page. Non-Chair Officers who hold no org-wide sending right (a Secretary, a Scheduler) cannot send one, as in the Legacy app.
5. **How it is read: a pop-up, as in the Legacy app.** A Flash Message only ever shows in one dialog on the first page of a visit, never on the Dashboard or anywhere else. A visit starts with a sign-in or a return on a remembered session. The dialog lists every live Flash Message the reader has not hidden. Each message has a **Don't show again** button, which records that the reader has seen it, so it never pops up for them again. The message then reads "This message won't pop up again" with an **Undo** link while the dialog is open. ("Archive" was rejected: it suggests a place to find the message later, and there is none.) A long message is cut to a few lines with **Read more**, and the list scrolls inside the dialog. The footer has only **Close**; any message not hidden pops up again next visit, as Later did in the Legacy app. An edit does not bring a message back to anyone who hid it; to announce something again, send a new one. Only a per-Member hidden flag is kept, and there is no "who has seen it" report. Required content tracking ([#1109](https://github.com/roytanaka/dmv-rom-v2/issues/1109)) is a separate thing.
6. **Import ([#1136](https://github.com/roytanaka/dmv-rom-v2/issues/1136)).** Legacy Flash Messages still showing import. A Member whose read count has reached the message's OK count has hidden it; everyone else still sees it in the dialog. Nothing else of the read counts carries over. A message whose author matches no Member has no author, and shows "DMV" as its sender in both languages.
7. **Composer email is held on Beta.** Beta holds real Members and the Legacy app keeps emailing them. `MAIL_DAILY_PASS_OFF` silences only the daily pass and Notices, so a Broadcast, Direct message, or a Post's email copy would reach real people. On Beta every composer send writes its record but queues no Delivery, and the sheet says email is off on Beta. This extends [ADR-0035 §6](0035-beta-and-cutover.md). _(Amended 2027-01-02, [#1281](https://github.com/roytanaka/dmv-rom-v2/issues/1281).)_ Invitation sends are held the same way, and no Notice is queued on Beta either.

## Considered Options

- **Fold Flash Messages into Post** as a "show at sign-in until a date" option. Rejected: a Flash Message is written differently from a Post, and its life (seen once, then gone) is not News.
- **One form with three ticks** (News, Email, Sign-in). Rejected because of the decision above: the Flash text would be a second message squeezed into the same form.
- **Keep the Legacy read count** (show until OK is pressed 1 to 3 times). Rejected: nobody ever read the counts.
- **Got it and Later buttons**, with a line explaining them. Rejected after the mockup: Later is unclear alone, and nobody reads the explanation.
- **A footer tick beside OK** ("Show these again next time I sign in", on by default). Rejected after the mockup: it did the same job as Don't show again, so Members would have to work out how the two interact, and one stray untick hid messages they never read.
- **A Flash Message control on each Group's Overview**, so any Officer could send a Group Flash. Rejected after the mockup: the Legacy app has one page, and its posters are already org-wide senders.
- **Keep a Flash Message on the Dashboard** after the dialog closes. Rejected: a Flash Message is a pop-up, as in the Legacy app, and News already shows what stays on screen.
- **Flash Messages as their own Officer Tools row** ([#1119](https://github.com/roytanaka/dmv-rom-v2/issues/1119)'s stub). Rejected: it is one of the jobs of speaking to the DMV, so it lives on Communications. The `officer.flash-messages` stub goes.
- **An environment-driven site banner** ([#899](https://github.com/roytanaka/dmv-rom-v2/issues/899)). Already closed as not planned; a Flash Message from the super-tier covers a one-off notice.

## Consequences

- The Legacy facts behind this: 80 Flash Messages since 2013, about 12 a year lately, 79 of them to everyone, from about 20 different Chairs and executives, mostly committee recruiting, DMV events and calls for shifts, usually live for 3 to 20 days.
- On Beta, Flash Messages come from the Legacy app each night. One written in Beta is overwritten by the next run, like every Beta write ([#1114](https://github.com/roytanaka/dmv-rom-v2/issues/1114)).
- **Broadcast attachments lose their two-file cap** ([ADR-0024 §4](0024-emailing-model.md), amended): any number of files up to 10 MB in all, for every composer, not only Communications. `SendBroadcastRequest::MAX_ATTACHMENTS` goes.
- Communications needs a help article when it ships ([ADR-0025](0025-help-centre.md)).
