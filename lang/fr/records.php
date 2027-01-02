<?php

// Le dossier de membre (#917, ADR-0038 §3) : la page du bureau des dossiers pour un membre.
// Reflète lang/en/records.php clé pour clé.
return [
    'title' => 'Dossier de membre',
    'members' => 'Membres',
    'save' => 'Enregistrer',
    'none' => 'Aucune',

    // Les listes de membres (#919, ADR-0038 §5).
    'list' => [
        'current' => 'Actuels',
        'resigned' => 'Démissionnaires',
        'past' => 'Anciens',
        'deceased' => 'Décédés',
        'admin' => 'Administration',
        'donors' => 'Donateurs',
        'applicants' => 'Candidats',
    ],
    'column' => [
        'name' => 'Nom',
        'category' => 'Catégorie',
        'email' => 'Courriel',
        'phone' => 'Téléphone',
        'last_update' => 'Dernière mise à jour',
        'actions' => 'Actions',
    ],
    'action' => [
        'edit' => 'Modifier',
        'photo' => 'Photo',
        'reinstate' => 'Réintégrer',
        'delete' => 'Supprimer',
    ],
    'send_email' => 'Envoyer un courriel',
    // L’action Photo (#922, ADR-0038 §3).
    'photo' => [
        'title' => 'Photo de :name',
        'file' => 'Nouvelle photo',
        'public' => 'Montrer cette photo à tous les membres',
        'cancel' => 'Annuler',
    ],
    'search' => 'Rechercher',
    'search_last_name' => 'Rechercher par nom de famille',
    'list_empty' => 'Aucun membre dans cette liste.',
    'list_no_match' => 'Aucun membre ne correspond à ce nom de famille.',
    'previous' => 'Précédent',
    'next' => 'Suivant',
    'page' => 'Page :current de :last',

    'section' => [
        'standing' => 'Statut',
        'identity' => 'Nom et courriel',
        'contact' => 'Téléphones',
        'address' => 'Adresse',
        'rom' => 'Adhésion au ROM',
        'dues' => 'Cotisation',
        'awards' => 'Prix',
        'emergency' => 'Personne à joindre en cas d’urgence',
        'renewal' => 'Renouvellement',
        'background' => 'Parcours',
        'languages' => 'Langues',
        'board' => 'Postes au conseil',
        'notes' => 'Notes',
        'groups' => 'Adhésions et rôles',
    ],

    'field' => [
        'first_name' => 'Prénom',
        'last_name' => 'Nom',
        'email' => 'Courriel',
        'phone' => 'Téléphone principal',
        'alternate_phone' => 'Autre téléphone',
        'business_phone' => 'Téléphone au travail',
        'address_street' => 'Adresse municipale',
        'address_city' => 'Ville',
        'address_province' => 'Province',
        'address_postal_code' => 'Code postal',
        'address_country' => 'Pays',
        'membership_number' => 'Numéro de membre',
        'membership_expiry' => 'Expiration',
        'membership_lifetime' => 'À vie',
        'amount_paid' => 'Montant payé',
        'paid_through_year' => 'Payé jusqu’en',
        'fee_category' => 'Catégorie de cotisation',
        'entry_year' => 'Année d’entrée',
        'service_awards' => 'Prix de service',
        'last_award_year' => 'Année du dernier prix',
        'next_award_year' => 'Année du prochain prix',
        'other_awards' => 'Autres prix',
        'emergency_contact' => 'Personne à joindre',
        'emergency_contact_number' => 'Numéro de la personne à joindre',
        'newsletter_opt_in' => 'Bulletin',
        'code_of_conduct_year' => 'Année du code de conduite',
        'renewal_year' => 'Année de renouvellement',
        'renewal_status' => 'État du renouvellement',
        'renewal_placements' => 'Affectations au renouvellement',
        'renewal_other' => 'Autres affectations au renouvellement',
        'record_form_placements' => 'Affectations du formulaire',
        'record_form_other' => 'Autres affectations du formulaire',
        'mentor_name' => 'Mentor',
        'volunteer_experience' => 'Expérience bénévole',
        'past_experience' => 'Expérience antérieure',
        'education' => 'Formation',
        'new_note' => 'Nouvelle note',
        'category' => 'Catégorie',
        'status_date' => 'Date du statut',
        'last_sign_in_at' => 'Dernière connexion',
        'sign_ins_count' => 'Connexions',
    ],

    'paid_through_add_year' => 'Ajouter une année au paiement',
    'award_years' => ':years ans',
    'no_notes' => 'Aucune note pour l’instant.',

    // Heures du membre (#1151) : les heures du membre dans chaque groupe sur un exercice, en lecture seule.
    'hours' => [
        'title' => 'Heures du membre',
        'fiscal_year' => 'Exercice',
        'year' => 'Exercice :year',
        'empty' => 'Aucune heure pour cet exercice.',
    ],

    // L'historique de catégorie (#920, ADR-0038 §4).
    'history' => [
        'title' => 'Historique de catégorie',
        'category' => 'Catégorie',
        'date' => 'Date',
        'departure_reason' => 'Motif du départ',
        // Le lien à côté de la catégorie en lecture seule (#1188).
        'change' => 'Modifier',
        'add' => 'Ajouter l’entrée',
        'remove' => 'Retirer l’entrée',
        'empty' => 'Aucune entrée pour l’instant.',
        'reinstate' => 'Réintégration',
        'choose' => 'Choisir…',
    ],

    // Les affectations au renouvellement dans la fiche du membre, en lecture seule (#1283).
    'placements' => [
        'read_only' => 'Tirées du formulaire de renouvellement. Le membre les modifie lors de son renouvellement.',
        'none' => 'Aucune affectation au renouvellement enregistrée.',
        'placement' => 'Affectation',
        'position' => 'Poste',
        'confirmed' => 'Confirmée',
        'not_confirmed' => 'Non confirmée',
        'other_none' => 'Aucune autre affectation enregistrée.',
    ],

    'add' => 'Ajouter',
    'remove' => 'Retirer',
    'add_award' => 'Ajouter un prix',
    'remove_award' => 'Retirer :award',
    'no_awards' => 'Aucun prix pour l’instant.',

    'languages' => [
        'add' => 'Ajouter une langue',
        'none' => 'Aucune langue pour l’instant.',
        'language' => 'Langue',
        'other_name' => 'Autre langue',
        'speaks' => 'Parle',
        'reads' => 'Lit',
        'writes' => 'Écrit',
        'remove' => 'Retirer :language',
        'name' => [
            'en' => 'Anglais',
            'fr' => 'Français',
            'asl' => 'American Sign Language',
            'lsq' => 'Langue des signes québécoise',
            'other' => 'Autre',
        ],
    ],

    // Ajouter un membre (#1215, ADR-0038 §5).
    'add' => [
        'button' => 'Ajouter un membre',
        'title' => 'Ajouter un membre',
        'category' => 'Catégorie',
        'matches' => 'Déjà dans les dossiers',
        'open' => 'Ouvrir le dossier',
        'submit' => 'Ajouter le membre',
        'cancel' => 'Annuler',
    ],

    // Supprimer (#921, ADR-0038 §6).
    'delete' => [
        'title' => 'Supprimer :name',
        'confirm_last_name' => 'Tapez le nom de famille pour confirmer',
        'submit' => 'Supprimer',
        'cancel' => 'Annuler',
        'last_name_mismatch' => 'Le nom de famille ne correspond pas.',
        'has_hours' => 'Ce membre a des relevés d’heures et ne peut pas être supprimé. Utilisez plutôt Retirer les données personnelles.',
        'hosts_invitation' => 'Ce membre est l’hôte d’une invitation et ne peut pas être supprimé.',
    ],

    // Retirer les données personnelles (#921, ADR-0038 §6).
    'remove_personal_data' => [
        'title' => 'Retirer les données personnelles',
        'year' => 'Date de statut avant le 1er janvier de',
        'preview' => 'Aperçu',
        'members' => 'Membres démissionnaires ou décédés : :count',
        'applicants' => 'Candidats : :count',
        'total' => 'Total : :count',
        'confirm_count' => 'Tapez le total pour confirmer',
        'submit' => 'Retirer les données personnelles',
        'count_mismatch' => 'Le nombre ne correspond pas.',
    ],

    'board' => [
        'add' => 'Ajouter un poste au conseil',
        'none' => 'Aucun poste au conseil pour l’instant.',
        'position' => 'Poste',
        'years' => 'Années',
        'remove' => 'Retirer :position',
    ],
];
