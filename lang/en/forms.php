<?php

// Shared form chrome (spec #1071): the section index and the Save bar on the long settings forms
// (Group Settings, Account settings › Profile, DMV Settings › Group), and the On/Off control.
// Mirrors lang/fr/forms.php key-for-key.
return [
    // The section index (FormSectionIndex): its nav label and an errored section's dot.
    'sections' => 'Sections',
    'has_problem' => 'Has a problem',
    // The index as one line below lg: the current section's place, and the dot for problems elsewhere.
    'section_place' => ':place of :count',
    'problem_in' => 'Has a problem: :sections',
    // The Save bar (FormSaveBar).
    'save_changes' => 'Save changes',
    'discard' => 'Discard',
    'saved' => 'Saved.',
    'unsaved' => '{1} :count unsaved change|[2,*] :count unsaved changes',
    'problems' => '{1} :count problem to fix before you save|[2,*] :count problems to fix before you save',
    'last_changed' => 'Last changed by :name on :date.',
    // The line on a list inside a long form that saves on each change, outside the Save bar.
    'saves_as_you_go' => 'Changes here save as you make them.',
];
