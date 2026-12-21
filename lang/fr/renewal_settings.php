<?php

// Paramètres du renouvellement (#937, ADR-0038 §9). Mirrors lang/en/renewal_settings.php.
return [
    'title' => 'Paramètres du renouvellement',
    'counts' => [
        'renewed' => 'Renouvellements pour :year : :count',
        'paid' => 'Cotisations payées jusqu’en :year : :count',
    ],
    'section' => [
        'renewal' => 'Renouvellement',
        'active' => 'Membres actifs',
        'sustaining' => 'Membres de soutien',
        'external' => 'Adresses externes',
    ],
    'field' => [
        'show_renewal' => 'Afficher le renouvellement',
        'renewal_year' => 'Année de renouvellement',
        'send_date' => 'Date d’envoi',
        'send_date_hint' => 'Les rappels partent six et dix semaines plus tard.',
        'opening_message' => 'Message d’ouverture',
        'opening_message_hint' => 'Envoyé à la date d’envoi. Laissez vide pour l’envoyer vous-même.',
        'message_1' => 'Premier rappel',
        'message_2' => 'Deuxième rappel',
        'attachment' => 'Pièce jointe',
        'external_addresses' => 'Adresses, une par ligne',
    ],
];
