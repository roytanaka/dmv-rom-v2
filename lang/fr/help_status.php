<?php

// Le registre d’aide (#520, ADR-0025 §9), l’onglet Registre d’aide de l’État du site (#1169) —
// français canadien traduit à la machine (ADR-0004), à réviser. Les identifiants d’articles et
// les noms de routes sont des données et ne sont jamais traduits. Reflète
// lang/en/help_status.php clé pour clé.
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
        'body' => 'Routes de pages localisées qu’aucun article ne couvre encore. Cette liste exclut les pages de connexion, les exports CSV, les pages « Bientôt disponible » et les pages sans article par choix.',
        'none' => 'Chaque page a un article.',
    ],
];
