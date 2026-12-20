<?php

// Only the lines v2 overrides; every other validation message comes from the framework.
return [
    'password' => [
        // A breached password, on Set password, reset or Account settings (ADR-0035 §7).
        'uncompromised' => 'Ce mot de passe figure dans une fuite de données. Choisissez-en un autre.',
    ],
];
