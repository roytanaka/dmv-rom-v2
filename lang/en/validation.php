<?php

// Only the lines v2 overrides; every other validation message comes from the framework.
return [
    'password' => [
        // A breached password, on Set password, reset or Account settings (ADR-0035 §7).
        'uncompromised' => 'This password has appeared in a data breach. Choose a different one.',
    ],
];
