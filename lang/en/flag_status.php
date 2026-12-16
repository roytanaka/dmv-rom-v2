<?php

// The Flag status page chrome (#1086, ADR-0042 §10): the super-tier list of Feature flags.
// Flag names, Member emails and Group names are data and are never translated.
return [
    'title' => 'Feature flags',
    'intro' => 'Every flag, who it is on for, and the issue that removes it.',
    'column' => [
        'flag' => 'Flag',
        'on_for' => 'On for',
        'cleanup_issue' => 'Cleanup issue',
    ],
    'everyone' => 'Everyone',
    // :groups is a comma-separated list of Group names.
    'groups' => 'Groups: :groups',
    'no_one' => 'No one',
    'no_issue' => 'None',
];
