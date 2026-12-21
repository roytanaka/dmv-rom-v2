<?php

// Dashboard strings (PRD #814). Chrome only (ADR-0004): headings, empty lines, buttons.
// Invitation names, Group names and Post titles are content and never come through here.
// One block per panel, in the Dashboard's fixed order. Mirrors lang/fr/dashboard.php.
return [
    // The Renewal card at the top (#939 follow-up), only while the Member must renew. :period is
    // renewal.period. "provisional" is a first-year Member going Active.
    'renewal' => [
        'due' => [
            'heading' => 'Renew your membership for :year',
            'body' => 'It is time to renew your DMV membership for :period.',
            'action' => 'Renew',
        ],
        'provisional' => [
            'heading' => 'Become an Active Member for :year',
            'body' => 'Fill in your renewal form to go from Provisional to Active for :period.',
            'action' => 'Provisional to Active',
        ],
        'submitted' => [
            'heading' => 'Thank you for renewing for :year',
            'body' => 'Your renewal stays open until Records receives your payment. You can still change your form.',
            'action' => 'Open your renewal',
        ],
    ],
    'shifts' => [
        'heading' => 'My next Shifts',
        'empty' => 'No shifts coming up.',
        'time_range' => ':start – :end',
        'see_all' => 'See all in My Calendar',
    ],

    'invitations' => [
        'heading' => 'Invitations waiting for your reply',
        'empty' => 'No invitations right now.',
        'host' => 'Hosted by :name',
        'all' => 'All invitations',
    ],

    'news' => [
        'heading' => 'Recent News',
        'empty' => 'No news yet.',
        'see_all' => 'See all News',
    ],

    'groups' => [
        'heading' => 'My Groups',
        'empty' => 'You are not in any Group yet.',
    ],
];
