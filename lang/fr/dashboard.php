<?php

// Chaînes du tableau de bord (PRD #814). Éléments d'interface seulement (ADR-0004) : titres,
// lignes vides, boutons. Les noms d'invitations, de groupes et les titres de publications sont
// du contenu et ne passent jamais par ici. Un bloc par panneau, dans l'ordre fixe du tableau
// de bord. Reflète lang/en/dashboard.php. Français canadien.
return [
    // La carte de renouvellement en haut (suite du #939), seulement tant que le membre doit
    // renouveler. :period est renewal.period. « provisional » : un membre de première année qui
    // devient actif.
    'renewal' => [
        'due' => [
            'heading' => 'Renouvelez votre adhésion pour :year',
            'body' => 'Il est temps de renouveler votre adhésion au DMV. Période : :period.',
            'action' => 'Renouveler',
        ],
        'provisional' => [
            'heading' => 'Devenez membre actif pour :year',
            'body' => 'Remplissez votre formulaire de renouvellement pour passer de provisoire à actif. Période : :period.',
            'action' => 'De provisoire à actif',
        ],
        'submitted' => [
            'heading' => 'Merci d’avoir renouvelé pour :year',
            'body' => 'Votre renouvellement reste ouvert jusqu’à ce que les Dossiers DMV reçoivent votre paiement. Vous pouvez encore modifier votre formulaire.',
            'action' => 'Ouvrir votre renouvellement',
        ],
    ],
    'shifts' => [
        'heading' => 'Mes prochains quarts',
        'empty' => 'Aucun quart à venir.',
        'time_range' => 'De :start à :end',
        'see_all' => 'Tout voir dans Mon calendrier',
    ],

    'invitations' => [
        'heading' => 'Invitations en attente de votre réponse',
        'empty' => 'Aucune invitation pour le moment.',
        'host' => 'Organisée par :name',
        'all' => 'Toutes les invitations',
    ],

    'news' => [
        'heading' => 'Nouvelles récentes',
        'empty' => 'Aucune nouvelle pour le moment.',
        'see_all' => 'Voir toutes les nouvelles',
    ],

    'groups' => [
        'heading' => 'Mes groupes',
        'empty' => 'Vous ne faites encore partie d\'aucun groupe.',
    ],
];
