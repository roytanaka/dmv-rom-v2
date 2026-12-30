<?php

// Strings for the Group Hours tab (#408, PRD #406, ADR-0022) — the extra-hours entry
// surface and the Member's own record list. Chrome strings, translated like all chrome
// (ADR-0004); the Group's own name renders as-authored and never enters this lookup.
// Mirrors lang/fr/hours.php key-for-key.
return [
    // Said politely to screen readers while a report chip or tab loads the next report (#1254).
    'report_loading' => 'Loading the report…',

    // The entry form — the two-month additive dialog.
    'entry' => [
        'heading' => 'Record extra hours',
        // The one thing a Member must not double-count: shifts and meetings are counted
        // for them already, so extra hours are only the work outside those.
        'counted_note' => 'Scheduled shifts and meetings are already counted. Only add hours worked outside them.',
        // Additive: the number entered is added to what is on file.
        'help' => 'Hours you enter are added to the total already on file. Enter a negative number to correct a mistake.',
        'on_file' => 'On file: :hours',
        'last_updated' => 'Last updated :date',
        'never_updated' => 'Nothing recorded yet',
        'hours_label' => 'Hours to add',
        'add' => 'Add hours',
        // Beside the button after an entry: it was saved, or it had no effect (#435).
        'recorded' => 'Recorded.',
        'unchanged' => 'Nothing changed.',
        // Surfaced from the Form Request when a decimal is entered (story 17).
        'whole_hours' => 'Enter whole hours — we are not concerned with minutes.',
        // Extra interactions (#446, ADR-0023 §6) — visitors served outside a shift, entered
        // beside the hours. The note keeps it plain that this is visitors, not hours.
        'interactions_label' => 'Visitors to add',
        'interactions_note' => 'Visitors you served outside a scheduled shift — a count of people, not hours.',
        'interactions_on_file' => 'On file: :interactions',
        // Surfaced from the Form Request when a decimal is entered.
        'whole_interactions' => 'Enter a whole number of visitors.',
    ],

    // Recalculating a Group's scheduled hours from its Sign-ups (#410, ADR-0022 §2) — the
    // officer control on a scheduling Group and its closed-year refusal.
    'recalc' => [
        'button' => 'Recalculate scheduled hours',
        // Surfaced from the Form Request when a month outside the current fiscal year is asked.
        'closed_year' => 'Scheduled hours can only be recalculated for the current fiscal year.',
    ],

    // The Member's own record list below the form.
    'records' => [
        'heading' => 'Your hours in this group',
        'empty' => 'You have not recorded any hours in this group yet.',
        'column' => [
            'month' => 'Month',
            'scheduled' => 'Scheduled',
            'extra' => 'Extra',
            'total' => 'Total',
            // Visitors served outside a shift (ADR-0023 §6) — outside the total, a count of people.
            'interactions' => 'Visitors',
            'updated' => 'Last updated',
        ],
    ],

    // The My Hours destination (#409, ADR-0022 §8) — the Member's own hours across every
    // Group, by month across a fiscal year, with a year-to-date total.
    'mine' => [
        // The renewal question this surface answers.
        'lead' => 'Every group you have hours in this fiscal year.',
        // The fiscal-year picker. The label names the year the fiscal year ends in.
        'pick_year' => 'Fiscal year',
        'fiscal_year' => 'Fiscal :year',
        'column' => [
            'month' => 'Month',
            'scheduled' => 'Scheduled',
            'extra' => 'Extra',
            'total' => 'Total',
        ],
        'ytd' => 'Year to date',
        // The Member's own Donations, under each Group that takes donors (#1213, ADR-0038 §16).
        'donations' => [
            'heading' => 'Donations',
            'column_date' => 'Date',
            'column_amount' => 'Amount',
        ],
        'empty' => [
            'heading' => 'No hours recorded yet',
            'body' => 'When you record hours on a group, they will appear here.',
        ],
        // The link every Member reaches Summary Visitor Interactions through (#451, ADR-0023 §6) —
        // the report is open to all, so it hangs here rather than only in the officer report nav.
        'visitor_summary' => 'Summary Visitor Interactions across the DMV',
    ],

    // The print-and-export toolbar shared by every report (#414, ADR-0022 §8) — Print hands the
    // page to the browser's print-to-PDF, Export CSV downloads the report's `.csv` sibling.
    'export' => [
        'print' => 'Print',
        'csv' => 'Export CSV',
    ],

    // The Group fiscal-year report (#411, ADR-0022 §5) — a Member × twelve-month matrix with
    // the Group's own hours and its subtree hours side by side, for a Chair or Statistician.
    'report' => [
        'title' => 'Hours report',
        // The officer-only link from the Group Hours tab to the Group's reports. It opens this one.
        'view' => 'Reports',
        'lead' => 'Every member\'s hours this fiscal year, and how the group totals up.',
        'pick_year' => 'Fiscal year',
        'fiscal_year' => 'Fiscal :year',
        'column' => [
            'member' => 'Member',
            'ytd' => 'Year to date',
        ],
        // The two side-by-side rollups below the matrix.
        'own' => 'This group',
        'subtree' => 'Including sub-groups',
        // A fiscal year in which the group recorded nothing.
        'empty' => 'No hours recorded for this group in this fiscal year.',
    ],

    // The three officer surfaces after the fiscal-year matrix (#412, ADR-0022 §8): a month
    // picker, a Member History, and the two Member × twelve-month summaries.
    'detail' => [
        // The nav that links the sibling officer reports to one another.
        'nav' => [
            'report' => 'Fiscal year',
            'month' => 'By month',
            'member' => 'Member history',
            'extra' => 'Extra hours',
            'meetings' => 'Meeting hours',
            'tour_summary' => 'Tour summary',
            'tour_detail' => 'Tour detail',
        ],
        // The month picker — one month's entries across the group, by Member.
        'month' => [
            'title' => 'Hours by month',
            'lead' => 'One month\'s entries across the group, member by member.',
            'pick' => 'Month',
            'column' => [
                'member' => 'Member',
                'scheduled' => 'Scheduled',
                'extra' => 'Extra',
                'total' => 'Total',
            ],
            'empty' => 'No hours recorded for this group in this month.',
        ],
        // Member History — one person's hours in this group over time.
        'member' => [
            'title' => 'Member history',
            'lead' => 'One member\'s hours in this group over time.',
            'pick' => 'Member',
            'none' => 'Pick a member to see their history.',
            'column' => [
                'month' => 'Month',
                'scheduled' => 'Scheduled',
                'extra' => 'Extra',
                'total' => 'Total',
            ],
            'empty' => 'This member has no hours recorded in this group.',
        ],
        // Member Extra Hours — what people told us they did (rows carrying no meeting).
        'extra' => [
            'title' => 'Member extra hours',
            'lead' => 'Extra hours each member recorded this fiscal year — the work outside a shift.',
        ],
        // Member Meeting Hours — what people showed up to (rows carrying a meeting).
        'meetings' => [
            'title' => 'Member meeting hours',
            'lead' => 'Meeting hours each member attended this fiscal year.',
        ],
        // Shared by both summaries.
        'summary' => [
            'pick_year' => 'Fiscal year',
            'fiscal_year' => 'Fiscal :year',
            'column' => [
                'member' => 'Member',
                'ytd' => 'Year to date',
            ],
            'empty' => 'No hours recorded for this group in this fiscal year.',
        ],
    ],

    // The six DMV-wide fiscal-year reports (#413, ADR-0022 §8) — the fiscal-year statistics the
    // ROM asks the DMV for. Org-wide, gated to the DMV officers, Records, or the super-tier.
    'dmv' => [
        // The nav that links the six reports to one another.
        'nav_label' => 'DMV hours reports',
        'nav' => [
            'summary' => 'Summary',
            'detailed' => 'Detailed',
            'visitors' => 'Visitor interactions',
            'ranked' => 'Ranked hours',
            'zero_hours' => 'Zero hours',
            'zero_shift' => 'Zero shift hours',
            'zero_extra' => 'Zero extra hours',
            'wayfinders' => 'Wayfinders activity',
        ],
        'pick_year' => 'Fiscal year',
        'fiscal_year' => 'Fiscal :year',

        // Summary Committee Statistics — scheduled hours by committee, then org-wide rows.
        'summary' => [
            'title' => 'Summary Committee Statistics',
            'lead' => 'Scheduled hours by committee across the fiscal year, with org-wide totals below.',
            'scheduled' => 'Scheduled hours',
            'meetings' => 'Meeting hours',
            'extra' => 'Extra hours',
            'total' => 'Grand total',
            'column' => [
                'committee' => 'Committee',
                'ytd' => 'Year to date',
            ],
            'empty' => 'No committee runs scheduling yet.',
        ],

        // Detailed Committee Statistics — each committee broken into shifts, meetings, and extra.
        'detailed' => [
            'title' => 'Detailed Committee Statistics',
            'lead' => 'Each committee\'s shifts, meetings, extra hours, and visitor interactions across the fiscal year.',
            'kind' => [
                'shifts' => 'Shifts',
                'meetings' => 'Meetings',
                'extra' => 'Extra',
                'interactions' => 'Visitor interactions',
            ],
            'total' => 'DMV total — including every sub-group',
            'column' => [
                'committee' => 'Committee',
                'kind' => 'Kind',
                'ytd' => 'Year to date',
            ],
            'empty' => 'No hours recorded across the DMV in this fiscal year.',
        ],

        // Summary Visitor Interactions (#451, ADR-0023 §6) — the department's headline visitor
        // number, Groups × twelve months. Open to any signed-in Member, not just the DMV officers.
        'visitors' => [
            'title' => 'Summary Visitor Interactions',
            'lead' => 'The visitor interactions each group recorded across the fiscal year.',
            'column' => [
                'group' => 'Group',
                'ytd' => 'Year to date',
            ],
            // The per-Group marker for figures that are knowingly incomplete (§6).
            'incomplete' => 'Incomplete',
            'incomplete_note' => 'Group bookings are not counted yet, so this figure reads low.',
            'empty' => 'No visitor interactions recorded across the DMV in this fiscal year.',
            // The bold last row: the DMV root's figure over the whole tree (#1254).
            'total' => 'Total',
        ],

        // Active Members Ranked Hours — every active and provisional Member by total, most first.
        'ranked' => [
            'title' => 'Active Members Ranked Hours',
            'lead' => 'Active and provisional members ordered by their total hours this fiscal year.',
            'no_hours' => 'Members with no hours recorded at all',
            'none_missing' => 'Every active and provisional member has hours this fiscal year.',
            'empty' => 'No active or provisional member has hours in this fiscal year.',
            'column' => [
                'member' => 'Member',
                'scheduled' => 'Scheduled',
                'extra' => 'Extra',
                'total' => 'Total',
            ],
        ],

        // The three zero-hours reports — one shared page, the variant naming the list.
        'zero' => [
            'lead' => 'Active and provisional members with none this fiscal year.',
            'empty' => 'No one — every active and provisional member has some this fiscal year.',
            'column' => [
                'member' => 'Member',
            ],
            'hours' => ['title' => 'Members with Zero Hours'],
            'shift' => ['title' => 'Members with Zero Shift Hours'],
            'extra' => ['title' => 'Members with Zero Extra Hours'],
        ],

        // Wayfinders activity (#1152) — Legacy's Project Activity Report: who held a Sign-up on
        // which Visitor Wayfinders Schedule in one month.
        'wayfinders' => [
            'title' => 'Wayfinders activity',
            'lead' => 'Each member beside each Visitor Wayfinders schedule they signed up for in the month.',
            'pick_month' => 'Month',
            'empty' => 'No one signed up for a Visitor Wayfinders schedule this month.',
            'column' => [
                'member' => 'Member',
                'schedule' => 'Schedule',
            ],
        ],
    ],
    // Tour Summary and Tour Detail (#800, ADR-0032 §12): a Group's group tours by booking type
    // (and Tour), then the scheduled tours and exhibition revenue in a grand total.
    'tours' => [
        'summary' => [
            'title' => 'Tour summary',
            'lead' => 'Group tours by type, with scheduled tours and exhibition revenue in the grand total.',
        ],
        'detail' => [
            'title' => 'Tour detail',
            'lead' => 'Group tours by type and tour, with scheduled tours and exhibition revenue in the grand total.',
        ],
        'pick_month' => 'Month',
        'fiscal_to_date' => 'Fiscal :year to date',
        'column' => [
            'type' => 'Type',
            'tour' => 'Tour',
            'tours' => 'Tours',
            'visitors' => 'Visitors',
            'earned' => 'Earned',
        ],
        'row' => [
            'type_total' => 'Total',
            'group_tours' => 'Group tours',
            'scheduled' => 'Scheduled tours',
            'exhibition' => 'Exhibition revenue',
            'grand_total' => 'Grand total',
        ],
        'empty' => 'No group tours in this period.',
        'exhibition' => [
            'field' => 'Exhibition revenue for :month',
            'save' => 'Save',
        ],
    ],
];
