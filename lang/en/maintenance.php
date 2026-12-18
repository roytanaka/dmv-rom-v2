<?php

// Maintenance page (English), shown during deploys (#1155). resources/views/errors/503.blade.php
// prints this file and lang/fr/maintenance.php side by side, because the page is rendered when
// the app goes down and the visitor's locale isn't known. Mirrors lang/fr/maintenance.php.
return [
    'title' => 'Back shortly',
    'heading' => 'We’ll be back shortly!',
    'body' => 'We’re making improvements for our DMV volunteers. Please try again in a few minutes.',
    // Button: reloads the page.
    'reload' => 'Try again',
];
