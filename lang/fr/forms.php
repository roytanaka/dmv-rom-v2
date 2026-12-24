<?php

// Les éléments communs des formulaires (spec #1071) : l’index des sections et la barre
// d’enregistrement des longs formulaires de paramètres (Paramètres du groupe, Paramètres du compte
// › Profil, Paramètres du DMV › Groupe), et le contrôle Activé/Désactivé.
// Reflète lang/en/forms.php clé pour clé.
return [
    // L’index des sections (FormSectionIndex) : son étiquette et le point d’une section en erreur.
    'sections' => 'Sections',
    'has_problem' => 'Contient un problème',
    // L’index sur une ligne sous lg : la place de la section courante et le point des autres sections.
    'section_place' => ':place sur :count',
    'problem_in' => 'Contient un problème : :sections',
    // La barre d’enregistrement (FormSaveBar). Courts : les deux boutons tiennent sur une ligne de
    // téléphone.
    'save_changes' => 'Enregistrer',
    'discard' => 'Annuler',
    'saved' => 'Enregistré.',
    'unsaved' => '{1} :count modification non enregistrée|[2,*] :count modifications non enregistrées',
    'problems' => '{1} :count problème à corriger avant d’enregistrer|[2,*] :count problèmes à corriger avant d’enregistrer',
    'last_changed' => 'Dernière modification par :name le :date.',
    // La ligne d’une liste d’un long formulaire qui s’enregistre à chaque changement, hors de la barre.
    'saves_as_you_go' => 'Les changements ici sont enregistrés au fur et à mesure.',
];
