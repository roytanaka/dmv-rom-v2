<?php

/*
 * The Legacy import's mail to the Support-operator (spec #1114, ADR-0035 §4), sent when a run
 * failed or has errors. The problems themselves are the import's own English lines.
 */
return [
    'mail' => [
        'subject' => [
            'failed' => 'Importation de l’ancien site : l’exécution :id a échoué',
            'errors' => 'Importation de l’ancien site : l’exécution :id comporte des erreurs',
        ],
        'intro' => [
            'failed' => 'L’exécution :id de l’importation de l’ancien site, commencée le :date, a échoué et a été annulée. La v2 conserve les données de la dernière exécution réussie.',
            'errors' => 'L’exécution :id de l’importation de l’ancien site, commencée le :date, s’est terminée avec des erreurs. Ses changements sont enregistrés, mais une exécution avec des erreurs ne satisfait pas aux conditions de la bêta et de la bascule.',
        ],
        'problems' => 'Problèmes',
        'level' => [
            'error' => 'Erreur',
            'warning' => 'Avertissement',
        ],
        'changes' => 'Ce qui a changé',
        'table' => 'Table',
        'inserted' => 'Ajoutées',
        'updated' => 'Modifiées',
        'deleted' => 'Supprimées',
        'unchanged' => 'Inchangées',
    ],
];
