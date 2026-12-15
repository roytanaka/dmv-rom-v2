<?php

// Dashboard strings (PRD #814). Chrome only (ADR-0004): headings, empty lines, buttons.
// Invitation names, Group names and Post titles are content and never come through here.
// One block per panel, in the Dashboard's fixed order. Mirrors lang/fr/dashboard.php.
return [
    'shifts' => [
        'heading' => 'My next Shifts',
        'empty' => 'No shifts coming up.',
        'find' => 'Find a shift on a Schedule:',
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
