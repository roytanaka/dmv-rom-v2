<?php

// Le registre d’aide (#520, ADR-0025 §9), l’onglet Registre d’aide de l’État du site (#1169).
// Mirrors lang/en/help_status.php key-for-key.
return [
    'subtitle' => 'La documentation qui existe, son état et les pages qui n’en ont pas.',
    'counts' => [
        'articles' => 'Articles',
        'published' => 'Publiés',
        'drafts' => 'Brouillons',
        'french_reviewed' => 'Français révisé',
    ],
    'articles' => 'Articles',
    'column' => [
        'article' => 'Article',
        'section' => 'Section',
        'status' => 'Statut',
        'french' => 'Français',
        'required_role' => 'Rôle requis',
        'page' => 'Page',
        'files' => 'Fichiers',
        'screenshots' => 'Captures d’écran',
    ],
    'status' => [
        'published' => 'Publié',
        'draft' => 'Brouillon',
    ],
    'fr' => [
        'reviewed' => 'Révisé',
        'machine' => 'Automatique',
    ],
    'fr_badge' => 'FR :state',
    'every_member' => 'Tous les membres',
    'screenshots_count' => ':present / :referenced captures d’écran',
    'gaps' => [
        'title' => 'Pages sans article',
        'body' => 'Routes de pages localisées qu’aucun article ne couvre encore. Cette liste exclut les pages de connexion, les exports CSV et les pages « Bientôt disponible ».',
        'none' => 'Chaque page a un article.',
    ],
];
