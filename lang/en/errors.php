<?php

// Error pages (English), #1183. resources/views/errors/403, 404 and 500 print this file and
// lang/fr/errors.php side by side, because a 404 can be raised before the locale is set.
// Mirrors lang/fr/errors.php key for key.
return [
    // Small muted line above the headings, e.g. "Error 403".
    'code' => 'Error :code',
    'forbidden' => [
        'heading' => 'You don’t have access to this page',
        'body' => 'Your DMV account doesn’t include this page. If you think it should, please contact the DMV office.',
    ],
    'not_found' => [
        'heading' => 'We can’t find that page',
        'body' => 'The link may be out of date, or the page may have moved.',
    ],
    'server_error' => [
        'heading' => 'Something went wrong',
        'body' => 'Something went wrong on our end. Please try again in a few minutes. If it keeps happening, please let the DMV office know.',
    ],
    // Button to the site root, which sends a signed-in Member to the Dashboard and a guest to sign-in.
    'dashboard' => 'Go to Dashboard',
    // Button on the 500 page: reloads the page.
    'try_again' => 'Try again',
];
