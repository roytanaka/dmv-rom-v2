<?php

// The Help ledger (#520, ADR-0025 §9), the Site status Help ledger tab (#1169) — super-tier
// only. The page's own wording; article slugs and page route names stay as the ledger reports
// them. Section names come from help.section. Mirrors lang/fr/help_status.php key-for-key.
return [
    'subtitle' => 'What documentation exists, what state it is in, and which pages have none.',
    'counts' => [
        'articles' => 'Articles',
        'published' => 'Published',
        'drafts' => 'Drafts',
        'french_reviewed' => 'French reviewed',
    ],
    'articles' => 'Articles',
    'column' => [
        'article' => 'Article',
        'section' => 'Section',
        'status' => 'Status',
        'french' => 'French',
        'required_role' => 'Required role',
        'page' => 'Page',
        'files' => 'Files',
        'screenshots' => 'Screenshots',
    ],
    'status' => [
        'published' => 'Published',
        'draft' => 'Draft',
    ],
    'fr' => [
        'reviewed' => 'Reviewed',
        'machine' => 'Machine',
    ],
    // The phone layout folds the French column under the article name.
    'fr_badge' => 'FR :state',
    'every_member' => 'Every Member',
    'screenshots_count' => ':present / :referenced screenshots',
    'gaps' => [
        'title' => 'Pages without an article',
        'body' => 'Localized page routes that no article maps yet. This list leaves out auth pages, CSV exports, Coming Soon stubs, and pages with no article by design.',
        'none' => 'Every page has an article.',
    ],
];
