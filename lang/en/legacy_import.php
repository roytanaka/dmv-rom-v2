<?php

/*
 * The Legacy import's mail to the Support-operator (spec #1114, ADR-0035 §4), sent when a run
 * failed or has errors. The problems themselves are the import's own English lines.
 */
return [
    'mail' => [
        'subject' => [
            'failed' => 'Legacy import: run :id failed',
            'errors' => 'Legacy import: run :id has errors',
        ],
        'intro' => [
            'failed' => 'Legacy import run :id, started :date, failed and rolled back. v2 keeps the data of the last good run.',
            'errors' => 'Legacy import run :id, started :date, finished with errors. Its changes are saved, but a run with errors does not pass the Beta and Cutover gates.',
        ],
        'problems' => 'Problems',
        'level' => [
            'error' => 'Error',
            'warning' => 'Warning',
        ],
        'changes' => 'What changed',
        'table' => 'Table',
        'inserted' => 'Inserted',
        'updated' => 'Updated',
        'deleted' => 'Deleted',
        'unchanged' => 'Unchanged',
    ],
];
