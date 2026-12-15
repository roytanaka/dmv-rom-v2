<?php

// Chaînes du tableau de bord (PRD #814). Éléments d'interface seulement (ADR-0004) : titres,
// lignes vides, boutons. Les noms d'invitations, de groupes et les titres de publications sont
// du contenu et ne passent jamais par ici. Un bloc par panneau, dans l'ordre fixe du tableau
// de bord. Reflète lang/en/dashboard.php. Français canadien.
return [
    'shifts' => [
        'heading' => 'Mes prochains quarts',
        'empty' => 'Aucun quart à venir.',
        'find' => 'Trouvez un quart dans un horaire :',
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
