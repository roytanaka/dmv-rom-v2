<?php

// URI-segment translation table (English) for mcamara/laravel-localization,
// resolved per-locale via LaravelLocalization::transRoute('routes.<key>').
// English is canonical at the root (ADR-0008). Mirrors lang/fr/routes.php
// key-for-key. Values are whole URI patterns, so dynamic params ({group}) and
// fixed prefixes (officer/…) live here verbatim and only the words change in fr.
return [
    'dashboard' => 'dashboard',
    'apply' => 'apply',
    'apply_code' => 'apply/code',

    // Zone A — personal
    'calendar' => 'calendar',
    'hours' => 'hours',
    'directory' => 'directory',
    // Member profile (#172, PRD #167). Canonical at /members/{member}; the French
    // twin is /benevoles/{member}. Its leading word collides with officer.members
    // ('members' → 'membres'): both share the English segment "members" but resolve
    // to different French words. The routeSegments table (HandleInertiaRequests) is
    // keyed by English segment, so only one French value can win there — and
    // officer.members is declared LAST, so the table keeps 'members' → 'membres'.
    // That table only localises relative chrome-nav hrefs; profile links are
    // server-generated via route(), so they get /benevoles from this entry directly.
    'members.show' => 'members/{member}',
    // One Document's gated download (#712, ADR-0030 §13). A stable URL the legacy redirect
    // map can point at; {document} is the id in both locales.
    'documents.download' => 'documents/{document}/download',
    // One meeting file's gated download (#1195, ADR-0044 §4). {meetingFile} is the id in both locales.
    'meeting-files.download' => 'meeting-files/{meetingFile}/download',
    'news' => 'news',
    'news.show' => 'news/{post}',
    // Invitations (#902, ADR-0034): My invitations at the root, the Hosting tab, a Host's
    // create and edit pages. {invitation} is the id in both locales.
    'invitations' => 'invitations',
    'invitations.hosting' => 'invitations/hosting',
    'invitations.create' => 'invitations/create',
    'invitations.invitation' => 'invitations/{invitation}',
    'invitations.edit' => 'invitations/{invitation}/edit',
    // Moving between Draft and Open, and a Guest's own Reply (#904).
    'invitations.draft' => 'invitations/{invitation}/draft',
    'invitations.reply' => 'invitations/{invitation}/reply',
    // The guest list (#903): the page and a single pick, a bulk pick, one Guest.
    'invitations.guests' => 'invitations/{invitation}/guests',
    'invitations.guests.audience' => 'invitations/{invitation}/guests/audience',
    'invitations.guest' => 'invitations/{invitation}/guests/{guest}',
    // The Host's Replies page and a Reply set for a Guest (#905).
    'invitations.replies' => 'invitations/{invitation}/replies',
    'renew' => 'renew',
    // The Renewal's steps 2 to 4 (#939, ADR-0038 §9).
    'renew.form' => 'renew/form',
    'renew.skills' => 'renew/skills',
    'renew.payment' => 'renew/payment',
    'renew.contact' => 'renew/contact',
    // Help centre (#517, ADR-0025). The index at 'help' and one article at
    // 'help/{article}'. The {article} slug is an identifier — the SAME string in
    // both locales — so only the 'help' word changes in the French twin.
    'help' => 'help',
    'help.show' => 'help/{article}',
    // Tester feedback (#676, #677, #678, ADR-0029): the Feedback page and the path the send
    // dialog posts to, one item's page, the path its comment form posts to, and a
    // screenshot's download. The Support-operator's status change and comment delete
    // (#679) sit under the item.
    // Registered outside production only.
    'feedback' => 'feedback',
    'feedback.show' => 'feedback/{feedbackItem}',
    'feedback.status' => 'feedback/{feedbackItem}/status',
    'feedback.comments' => 'feedback/{feedbackItem}/comments',
    'feedback.comment' => 'feedback/{feedbackItem}/comments/{feedbackComment}',
    'feedback.screenshot' => 'feedback/screenshots/{feedbackScreenshot}',
    'feedback.comment-image' => 'feedback/comment-images/{feedbackCommentImage}',
    // A Follower's stop-updates page (#857, §15): the signed link in every Follower email.
    'feedback.unfollow' => 'feedback/followers/{follower}/stop',

    // Zone C — officer/admin
    // The Member lists (#919, ADR-0038 §5). One route; each list word is keyed below so the
    // segment table carries it. The default list (Current) has a bare path.
    'officer.members.remove-personal-data' => 'officer/members/remove-personal-data',
    // Renewal settings (#937, ADR-0038 §9) and its Sustaining attachment.
    'officer.members.renewal' => 'officer/members/renewal',
    'officer.members.renewal.attachment' => 'officer/members/renewal/attachment',
    'officer.members' => 'officer/members/{list?}',
    'officer.members.list.current' => 'officer/members/current',
    'officer.members.list.resigned' => 'officer/members/resigned',
    'officer.members.list.past' => 'officer/members/past',
    'officer.members.list.deceased' => 'officer/members/deceased',
    'officer.members.list.admin' => 'officer/members/admin',
    'officer.members.list.donors' => 'officer/members/donors',
    'officer.members.emergency' => 'officer/members/emergency',
    'officer.members.list.applicants' => 'officer/members/applicants',
    'officer.members.applicants.create' => 'officer/members/applicants/new',
    'officer.members.applicants.show' => 'officer/members/applicants/{applicant}',
    'officer.members.applicants.print' => 'officer/members/applicants/print',
    'officer.members.applicants.print-record' => 'officer/members/applicants/{applicant}/print',
    'officer.members.record' => 'officer/members/records/{member}',
    // Saved queries (#923, ADR-0038 §7): the index, a new query, the form and the run.
    'officer.members.queries' => 'officer/members/queries',
    'officer.members.queries.create' => 'officer/members/queries/create',
    'officer.members.queries.edit' => 'officer/members/queries/{savedQuery}/edit',
    'officer.members.queries.run' => 'officer/members/queries/{savedQuery}',
    // A run's outputs (#924): the CSV and the Avery 5160 labels page.
    'officer.members.queries.csv' => 'officer/members/queries/{savedQuery}/export.csv',
    'officer.members.queries.labels' => 'officer/members/queries/{savedQuery}/labels',
    'officer.communications' => 'officer/communications',
    'officer.reports' => 'officer/reports',
    'officer.settings' => 'officer/settings',
    // DMV Settings (#841, ADR-0036 §3): the Stewardships section and one Group's structure form.
    'officer.settings.stewardships' => 'officer/settings/stewardships',
    'officer.settings.group' => 'officer/settings/groups/{group}',
    'officer.settings.group-lists' => 'officer/settings/group-lists',
    // Site status (#1167): one route per tab; the bare address is the Mail tab.
    'officer.site-status' => 'officer/site-status',
    'officer.site-status.help' => 'officer/site-status/help',
    // The Download log tab (#754, #1170, ADR-0030): super-tier only, read-only.
    'officer.site-status.downloads' => 'officer/site-status/downloads',
    'officer.site-status.flags' => 'officer/site-status/flags',

    // Dynamic group route. The {group} slug is content and echoes back
    // as-authored — it is NOT resolved against a Group model (ADR-0008).
    'groups.show' => 'groups/{group}/{section?}',

    // A Schedule permalink (#353, ADR-0021 §1). Addresses a Schedule by id — it has
    // no slug — under the owning Group. The 'scheduling' segment is translated in the
    // French twin (ADR-0008); {group} and {schedule} stay verbatim.
    'groups.scheduling.show' => 'groups/{group}/scheduling/{schedule}',
    // A Folder of a Group's Document library (#714, ADR-0030 §3).
    'groups.documents.folder' => 'groups/{group}/documents/folders/{folder}',
    // A Group's qualification screens (#789, ADR-0033 §4): by Tour (who gives this Tour) and by
    // Member (which Tours this Member gives). {tour} and {membership} are ids.
    'groups.tours.show' => 'groups/{group}/tours/{tour}',
    'groups.tours.member' => 'groups/{group}/tours/members/{membership}',
    // The Objects tab (#1059, ADR-0039 §3). No route of its own — it renders through groups.show;
    // the key is listed so the section word lands in the segment table (RouteSegments).
    'groups.objects' => 'groups/{group}/objects',

    // A Group's fiscal-year hours report (#411, ADR-0022 §5). A separate addressable route
    // rather than a mode of the Hours tab, so it is linkable and the CSV export can be its
    // sibling (#414). The 'hours/report' segments are translated in the French twin; {group}
    // stays verbatim.
    'groups.hours.report' => 'groups/{group}/hours/report',
    // The CSV export sibling of each report (#414, ADR-0022 §8). A '.csv' suffix on the report's
    // own path, so the export sits beside the page it exports; the extension is universal and
    // stays verbatim in the French twin.
    'groups.hours.report.csv' => 'groups/{group}/hours/report.csv',

    // The three officer surfaces after the fiscal-year matrix (#412, ADR-0022 §8): a month
    // picker, a Member History, and the two Member × twelve-month summaries. Each is its own
    // addressable route so a Chair can link it in an email. The words are translated in the
    // French twin; {group} stays verbatim.
    'groups.hours.month' => 'groups/{group}/hours/month',
    'groups.hours.member' => 'groups/{group}/hours/member',
    'groups.hours.extra' => 'groups/{group}/hours/extra',
    'groups.hours.meetings' => 'groups/{group}/hours/meetings',
    // Their CSV export siblings (#414) — a '.csv' suffix on each report's own path.
    'groups.hours.month.csv' => 'groups/{group}/hours/month.csv',
    'groups.hours.member.csv' => 'groups/{group}/hours/member.csv',
    'groups.hours.extra.csv' => 'groups/{group}/hours/extra.csv',
    'groups.hours.meetings.csv' => 'groups/{group}/hours/meetings.csv',
    // Tour Summary and Tour Detail (#800, ADR-0032 §12), with their CSV siblings.
    'groups.hours.tour-summary' => 'groups/{group}/hours/tour-summary',
    'groups.hours.tour-detail' => 'groups/{group}/hours/tour-detail',
    'groups.hours.tour-summary.csv' => 'groups/{group}/hours/tour-summary.csv',
    'groups.hours.tour-detail.csv' => 'groups/{group}/hours/tour-detail.csv',

    // The six DMV-wide fiscal-year reports (#413, ADR-0022 §8). Org-wide, not scoped to a
    // {group} — always rooted at the DMV root Group. Flat dotted keys (like groups.hours.*);
    // Arr::get matches the literal key first, so they never collide with the bare 'hours' key.
    // They live under Officer Tools › Reports (#1150) but keep their hours.* names; the old
    // hours/<segment> paths redirect here (routes/web.php). The words are translated in the
    // French twin.
    'hours.committee-summary' => 'officer/reports/committee-summary',
    'hours.committee-detailed' => 'officer/reports/committee-detailed',
    // Summary Visitor Interactions (#451, ADR-0023 §6). Org-wide like its siblings, but open to
    // any signed-in Member rather than officer-gated. The words are translated in the French twin.
    'hours.visitor-summary' => 'officer/reports/visitor-interactions',
    'hours.ranked' => 'officer/reports/ranked',
    'hours.zero-hours' => 'officer/reports/zero-hours',
    'hours.zero-shift-hours' => 'officer/reports/zero-shift-hours',
    'hours.zero-extra-hours' => 'officer/reports/zero-extra-hours',
    // Their CSV export siblings (#414) — a '.csv' suffix on each report's own path.
    'hours.committee-summary.csv' => 'officer/reports/committee-summary.csv',
    'hours.committee-detailed.csv' => 'officer/reports/committee-detailed.csv',
    'hours.visitor-summary.csv' => 'officer/reports/visitor-interactions.csv',
    'hours.ranked.csv' => 'officer/reports/ranked.csv',
    'hours.zero-hours.csv' => 'officer/reports/zero-hours.csv',
    'hours.zero-shift-hours.csv' => 'officer/reports/zero-shift-hours.csv',
    'hours.zero-extra-hours.csv' => 'officer/reports/zero-extra-hours.csv',
    // Wayfinders activity (#1152) — Legacy's Project Activity Report, one month at a time. New,
    // so it has no old hours/<segment> path to redirect from.
    'hours.wayfinders-activity' => 'officer/reports/wayfinders-activity',
    'hours.wayfinders-activity.csv' => 'officer/reports/wayfinders-activity.csv',

    // Settings → Profile / Password (#229, PRD #228). The self-service account
    // surface, brought into the localized group so each page has a French twin.
    // 'settings' is the bare redirect target (→ settings.profile); the two child
    // keys carry the pages themselves. The route NAME mirrors the key suffix so the
    // language switcher resolves the twin (HandleInertiaRequests::twinUrl).
    'settings' => 'settings',
    'settings.profile' => 'settings/profile',
    'settings.profile.photo' => 'settings/profile/photo',
    'settings.password' => 'settings/password',
    'settings.skills' => 'settings/skills',

    // Set password (#1177, ADR-0035 §7): the First sign-in's one page.
    'set-password' => 'set-password',

    // Sign in, Forgot password and Reset password (ADR-0008 §5, #1284). Keyed by route name, so
    // the language switch finds each page's twin. password.store is the reset form's POST.
    'login' => 'login',
    'password.request' => 'forgot-password',
    'password.reset' => 'reset-password/{token}',
    'password.store' => 'reset-password',
];
