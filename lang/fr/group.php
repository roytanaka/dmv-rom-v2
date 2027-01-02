<?php

// Chaînes de la page de groupe (#188, PRD #186) — la coquille de comité commune à
// chaque groupe : une bannière, la barre d'onglets de section et l'onglet Aperçu.
// Chaînes d'interface, traduites comme toute l'interface (ADR-0004); le nom du
// groupe et le contenu rédigé (À propos) restent tels quels. Base traduite en
// français canadien (fr-CA). Reflète lang/en/group.php clé pour clé.
return [
    'tab' => [
        'overview' => 'Aperçu',
        'members' => 'Membres',
        'meetings' => 'Réunions',
        'documents' => 'Documents',
        'scheduling' => 'Horaire',
        'tours' => 'Visites',
        'objects' => 'Objets',
        'hours' => 'Heures',
        'settings' => 'Paramètres',
    ],
    'soon' => 'Bientôt',

    'archived' => 'Archivé',
    'ended' => 'Terminé le :date',

    'about' => 'À propos',
    'about_empty' => 'Aucune description pour le moment.',
    'children' => 'Groupes',
    // La carte des dernières publications de l’aperçu (#987, spec #980).
    'news' => 'Nouvelles',
    'news_empty' => 'Aucune publication pour ce groupe pour le moment.',
    'news_all' => 'Voir toutes les nouvelles',
    'leadership' => 'Direction',
    'leadership_empty' => 'Aucun officier inscrit.',
    'facts' => 'En bref',
    'facts_members' => '{1} :count membre|[2,*] :count membres',
    'facts_meets' => 'Tient des réunions',
    'facts_dates' => ':start – :end',
    'facts_starts' => 'Débute le :date',
    'facts_ends' => 'Se termine le :date',
    'how_to_join' => 'Comment se joindre',
    'how_to_join_empty' => 'Pour vous joindre à ce groupe, communiquez avec son ou sa Président·e.',
    'how_to_join_empty_root' => 'Pour vous joindre au DMV, communiquez avec la Direction générale du DMV.',
    'members_only' => 'Réservé aux membres de ce groupe',

    // Ajouter un·e donateur·rice et le ou la modifier, sur un groupe qui accepte des donateurs (#1210).
    'donor' => [
        'add' => 'Ajouter un·e donateur·rice',
        'add_title' => 'Ajouter un·e donateur·rice',
        'matches' => 'Déjà au dossier',
        'on_roster' => 'Déjà dans la liste',
        'add_existing' => 'Ajouter',
        'create' => 'Créer le ou la donateur·rice',
        'edit' => 'Modifier le ou la donateur·rice',
        'edit_title' => 'Modifier le ou la donateur·rice : :name',
        // Edit donor refuses a changed email or membership number once the Donor has a password.
        'signed_in_locked' => 'Verrouillé dès que le ou la donateur·rice s’est connecté·e. Le bureau des dossiers peut le modifier.',
        'remove' => 'Retirer le ou la donateur·rice',
        'confirm_remove_person' => 'Retirer ce·tte donateur·rice? Sans autre groupe ni heures, son dossier est aussi supprimé, avec ses dons. Cette action est irréversible.',
        'confirm_remove_membership' => 'Retirer ce·tte donateur·rice du groupe? Ses dons ici sont supprimés. Son dossier est conservé, car la personne appartient à un autre groupe, a des heures ou est membre. Cette action est irréversible.',
    ],

    'roster' => [
        'search' => [
            'label' => 'Rechercher par nom',
            'placeholder' => 'Rechercher par nom',
        ],
        'column' => [
            'name' => 'Nom',
            'roles' => 'Rôles',
            'contact' => 'Coordonnées',
            'standing' => 'Statut',
            'dmv_standing' => 'Statut DMV',
            'group_standing' => 'Statut dans le groupe',
            'actions' => 'Actions',
        ],
        'no_contact' => '—',
        'empty' => 'Aucun membre pour le moment.',
        'no_matches' => 'Aucun membre ne correspond à votre recherche.',

        // CRUD du registre par les officiers (#192) — visible uniquement pour un·e
        // secrétaire / président·e / super-palier (contrôlé côté serveur via
        // `can.manageRoster`). Les messages de validation proviennent des Form Requests.
        'role_unavailable' => 'Ce rôle n’est pas disponible pour ce groupe.',
        'cannot_hard_remove' => 'Ce membre a un historique et ne peut être retiré. Faites-le démissionner.',
        'show_past' => 'Afficher les anciens membres',
        'manage' => 'Gérer',
        'add' => 'Ajouter un membre',
        'add_title' => 'Ajouter un membre',
        'add_search' => 'Rechercher parmi tous les membres',
        // Le nombre de membres choisis (#873) : « Ajouter 3 au groupe ».
        'add_submit' => '{0} Ajouter au groupe|[1,*] Ajouter :count au groupe',
        'add_remove_selected' => 'Retirer :name',
        'add_unknown' => 'Un de ces membres est introuvable.',
        'add_already_member' => 'Un de ces membres fait déjà partie de ce groupe.',
        'add_roles_one_member' => 'Les rôles se règlent pour un seul membre à la fois.',
        'no_candidates' => 'Aucun membre ne correspond à votre recherche.',
        'edit_title' => 'Gérer l’adhésion : :name',
        'field' => [
            'standing' => 'Statut',
            'roles' => 'Rôles',
            'position' => 'Poste',
            'loa_start' => 'Début du congé',
            'loa_end' => 'Fin du congé',
        ],
        'resign' => 'Faire démissionner',
        'confirm_resign' => 'Faire démissionner ce membre? Son historique est conservé et il peut être réintégré.',
        'reinstate' => 'Réintégrer le membre',
        'confirm_reinstate' => 'Réintégrer ce membre? Ce membre revient au statut Régulier·ère, sans aucun rôle. Vous pouvez ajouter des rôles sous Gérer.',
        'remove' => 'Retirer (ajouté par erreur)',
        'confirm_remove' => 'Retirer définitivement ce membre? Cette action est irréversible.',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
    ],

    'standing' => [
        'full' => 'Régulier·ère',
        'loa' => 'En congé',
        'trainee' => 'Stagiaire',
        'transitional' => 'En transition',
        'auxiliary' => 'Auxiliaire',
        'projects' => 'Projets',
        'emeritus' => 'Émérite',
        'inactive' => 'Inactif·ve',
        'resigned' => 'Démissionnaire',
        'deceased' => 'Décédé·e',
        'donor' => 'Donateur·rice',
    ],

    'meetings' => [
        'empty' => 'Aucune réunion pour le moment.',
        'upcoming' => 'À venir',
        'past' => 'Passées',
        'video' => 'Joindre l’appel vidéo',
        'link' => [
            'agenda' => 'Ordre du jour',
            'minutes' => 'Procès-verbal',
            'report' => 'Rapport',
        ],
        'draft' => 'Brouillon',
        'new' => 'Nouvelle réunion',
        'edit' => 'Modifier',
        'delete' => 'Supprimer',
        'create_title' => 'Nouvelle réunion',
        'edit_title' => 'Modifier la réunion',
        'confirm_delete' => 'Supprimer cette réunion? Cette action est irréversible.',
        'publish' => 'Publier',
        'unpublish' => 'Remettre en brouillon',
        // Copy a meeting into a new draft (#1197).
        'copy' => 'Copier',
        'copy_title' => 'Copier la réunion',
        'participants' => 'Participant·es',
        'executive_label' => ':group · Direction',
        // The Participant picker (#1194).
        'participant_search' => 'Rechercher des groupes et des personnes',
        'participant_no_matches' => 'Aucun résultat.',
        'participant_remove' => 'Retirer :name',
        'participants_required' => 'Ajoutez au moins une personne participante.',
        'participant_unknown' => 'Choisissez un groupe ou une personne dans la liste.',
        // Fichiers de réunion (#1195, ADR-0044 §4). Les types utilisent `link.*`.
        'files' => 'Fichiers',
        'add_file' => 'Ajouter un fichier',
        'upload' => 'Ajouter le fichier',
        'no_files' => 'Aucun fichier pour le moment',
        'remove_file' => 'Retirer',
        'confirm_remove_file' => 'Retirer ce fichier? Cette action est irréversible.',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
        'field' => [
            'title' => 'Titre',
            'held_at' => 'Date et heure',
            'description' => 'Description',
            'location' => 'Lieu',
            'video_url' => 'Lien vidéo',
            'published' => 'Publiée (visible aux membres)',
            'links' => 'Liens de documents',
            'file_kind' => 'Type',
            'report_name' => 'Nom du rapport',
            'file' => 'Fichier',
        ],
    ],

    'edit' => [
        'about' => 'Modifier',
        'about_title' => 'Modifier la section À propos',
        'about_placeholder' => 'Décrivez ce groupe…',
        'how_to_join' => 'Modifier',
        'how_to_join_placeholder' => 'Expliquez comment se joindre à ce groupe…',
        'banner' => 'Changer la bannière',
        'banner_title' => 'Choisir une bannière',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
    ],

    'banner' => [
        'aria' => 'Bannière du groupe',
        'option' => [
            'rotunda' => 'Rotonde',
            'crystal' => 'Cristal',
            'gallery' => 'Galerie',
            'mural' => 'Murale',
            'stained-glass' => 'Vitrail',
            'totem' => 'Totem',
        ],
    ],

    // L'onglet Paramètres (#604, ADR-0027) quand aucune de ses cartes ne s'applique.
    'settings_empty' => 'Ce groupe n’a aucun paramètre que vous pouvez modifier.',
    // L’onglet Paramètres en un seul formulaire (#1074, spec #1071) : des cartes de section, un
    // index à partir de `lg`, une barre d’enregistrement. Chaque réglage est un contrôle
    // Activé/Désactivé; ses détails ne s’affichent que lorsqu’il est activé.
    'settings_form' => [
        'emails' => 'Courriels aux membres',
        'sign_ups' => 'Inscriptions',
    ],
    // La section Sous-groupes de l’onglet Paramètres (#888, #1078, ADR-0036 §11) : un lien vers les
    // paramètres du DMV, pour la présidence ou le secrétariat du groupe.
    'settings_sub_groups' => [
        'heading' => 'Sous-groupes',
        'link' => 'Gérer les sous-groupes',
    ],
    // La carte Visites de l’onglet Paramètres (#788, ADR-0033 §1, §4) — la liste des visites du
    // groupe et les types de quart où chaque visite se donne.
    'tours' => [
        'heading' => 'Visites',
        'description' => 'Listez les visites que donne ce groupe. Choisissez les types de quart où chaque visite se donne. Une visite ouverte à tous ne demande aucune qualification. Retirez une visite pour l’exclure des nouvelles inscriptions.',
        'empty' => 'Ce groupe n’a pas encore de visites.',
        'add_label' => 'Ajouter une visite',
        'add' => 'Ajouter',
        'rename' => 'Renommer',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
        'retire' => 'Retirer',
        'restore' => 'Réactiver',
        'retired_badge' => 'Retirée',
        'retired_heading' => 'Retirées',
        'name_label' => 'Nom',
        'open_to_all' => 'Ouverte à tous',
        'move_up' => 'Monter',
        'move_down' => 'Descendre',
        'shift_kinds' => 'Types de quart',
        'shift_kinds_title' => 'Types de quart pour :tour',
        'no_kinds' => 'Ce groupe n’a pas encore de types de quart.',
        'delete' => 'Supprimer',
        'delete_title' => 'Supprimer :tour?',
        'delete_body' => 'Cette action est définitive.',
        'cannot_delete' => 'Cette visite a des qualifications, des inscriptions ou des visites de groupe. Retirez-la plutôt.',
        'kind_tours' => 'Visites : :tours',
    ],

    // La carte des règles des visites (#793, ADR-0033 §7) : ce que deviennent les qualifications quand le statut change.
    // La carte Visites de groupe (#794, ADR-0032 §6) : les types de réservation et les réglages.
    'booking_types' => [
        'heading' => 'Visites de groupe',
        'types_heading' => 'Types de réservation',
        'empty' => 'Ce groupe n’a encore aucun type de réservation.',
        'name' => 'Nom',
        'rate_per_visitor' => 'Tarif par visiteur ($)',
        'rate_per_docent_hour' => 'Tarif par heure de guide ($)',
        'rates' => ':visitor par visiteur, :hour par heure de guide',
        'add' => 'Ajouter un type de réservation',
        'add_title' => 'Ajouter un type de réservation',
        'edit' => 'Modifier',
        'edit_title' => 'Modifier :name',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
        'retire' => 'Retirer',
        'restore' => 'Rétablir',
        'retired_badge' => 'Retiré',
        'move_up_named' => 'Monter :name',
        'move_down_named' => 'Descendre :name',
        'delete' => 'Supprimer',
        'delete_title' => 'Supprimer :name ?',
        'delete_body' => 'Cette action est irréversible.',
        'cannot_delete' => 'Des visites de groupe utilisent ce type de réservation. Retirez-le plutôt.',
        'shift_kind_label' => 'Type de quart des visites de groupe',
        'none' => 'Aucun',
        'label_label' => 'Nom de l’horaire des visites de groupe',
        // La liste dans le formulaire des paramètres s’enregistre au fur et à mesure (#1076).
        'saves_as_you_go' => 'Les modifications aux types de réservation s’enregistrent au fur et à mesure.',
        'show_retired' => '{1} Afficher :count type retiré|[2,*] Afficher :count types retirés',
        'hide_retired' => 'Masquer les types retirés',
    ],

    // Bookings (#795, ADR-0032 §1, §4, §5) — on screen always "Visites de groupe", never "Réservations".
    'bookings' => [
        'default_label' => 'Visites de groupe',
        'add' => 'Ajouter une visite de groupe',
        'add_title' => 'Ajouter une visite de groupe',
        'save' => 'Ajouter',
        'cancel' => 'Annuler',
        'badge' => 'Visite de groupe',
        'field' => [
            'date' => 'Date',
            'starts_time' => 'Début',
            'ends_time' => 'Fin',
            'docents_needed' => 'Guides requis',
            'tour' => 'Visite',
            'type' => 'Type de réservation',
            'client' => 'Client',
            'visitors' => 'Visiteurs attendus',
            'leader' => 'Responsable du groupe',
            'order_number' => 'Numéro de commande',
            'order_date' => 'Date de commande',
            'comments' => 'Commentaires',
        ],
        'choose' => 'Choisir…',
        'visitors' => '{1} :count visiteur|[2,*] :count visiteurs',
        'leader' => 'Responsable : :leader',
        'order' => 'Commande :number',
        'ordered_on' => 'commandée le :date',
        'no_shift_kind' => 'Choisissez d’abord le type de quart des visites de groupe dans les paramètres du groupe.',
        'group_tour_schedule_locked' => 'Les quarts d’un horaire de visites de groupe viennent des visites de groupe. Ajoutez plutôt une visite de groupe.',
        'booking_shift_locked' => 'Ce quart appartient à une visite de groupe. Modifiez plutôt la visite de groupe.',
        'group_tour_schedule_published' => 'Un horaire de visites de groupe reste publié.',
        // Changing and deleting (#796).
        'edit' => 'Modifier',
        'delete' => 'Supprimer',
        'edit_title' => 'Modifier la visite de groupe',
        'update' => 'Enregistrer',
        'confirm_delete' => 'Supprimer cette visite de groupe ?',
        'delete_body' => 'Cette action est irréversible.',
        'delete_signups_body' => 'Les inscriptions de :names seront aussi supprimées. Cette action est irréversible.',
        'group_tour_schedule_holds_bookings' => 'Cet horaire contient encore des visites de groupe. Déplacez-les ou supprimez-les d’abord.',
        // Montant gagné et la correction du ou de la statisticien·ne (#797, ADR-0032 §7).
        'earned' => [
            'line' => 'Montant gagné : :amount',
            'worked_out' => 'calculé',
            'corrected' => 'corrigé',
            'correct' => 'Corriger le montant gagné',
            'title' => 'Corriger le montant gagné',
            'field' => 'Montant gagné',
            'save' => 'Enregistrer',
            'clear' => 'Effacer la correction',
            'cancel' => 'Annuler',
        ],
    ],

    // Courriels des visites de groupe (#799, ADR-0032 §9) : les boutons d'une visite de groupe et le
    // champ d'adresse en copie de la carte Visites de groupe.
    'booking_mails' => [
        'send_request' => 'Envoyer la demande',
        'send_confirmation' => 'Envoyer la confirmation',
        'request_sent' => 'Demande mise en file d’envoi.',
        'confirmation_sent' => 'Confirmation mise en file d’envoi.',
        'held' => 'Non envoyé : le courriel est désactivé sur la bêta.',
        'copy_email_label' => 'Copier chaque courriel de visite de groupe à',
    ],

    'tour_rules' => [
        'heading' => 'Règles des visites',
        'trainee_label' => 'Visite des stagiaires',
        'none' => 'Aucune',
        'starter_label' => 'Visites de départ',
        'no_tours' => 'Ce groupe n’a pas encore de visites.',
        'loa_label' => 'Le congé retire les qualifications',
        'trainee_is_starter' => 'La visite des stagiaires ne peut pas aussi être une visite de départ.',
    ],

    // La page Visites (#792, ADR-0033 §5) : qui donne chaque visite active, pour les membres du groupe.
    'tours_page' => [
        'empty' => 'Ce groupe n’a pas encore de visites.',
        'open_to_all' => 'Ouverte à tous',
        'none' => 'Personne pour l’instant.',
        'open_to_all_none' => 'Tout membre peut donner cette visite.',
        'last_vet_date' => 'Dernière vérification',
        'no_date' => 'Aucune date',
        'search_label' => 'Rechercher des visites ou des membres',
        'shown' => '{1} :shown sur :total visite|[2,*] :shown sur :total visites',
        'no_match' => 'Aucune visite ne correspond.',
        'member_count' => '{1} :count membre|[2,*] :count membres',
        'any_member' => 'Tout membre',
        'no_one' => 'Personne pour l’instant',
        'email' => 'Courriel',
        'email_label' => 'Courriel aux membres de :tour',
        'edit' => 'Modifier les qualifications',
    ],

    // L’onglet Objets (#1059, ADR-0039 §3) : les objets du groupe de A à Z, avec une recherche.
    'objects_page' => [
        'empty' => 'Ce groupe n’a pas encore d’objets.',
        'search_label' => 'Rechercher des objets',
        'shown' => '{1} :shown sur :total objet|[2,*] :shown sur :total objets',
        'no_match' => 'Aucun objet ne correspond.',
        'unavailable' => 'Indisponible',
        // Le détail (#1060).
        'select_prompt' => 'Choisissez un objet pour en voir le détail.',
        'back' => 'Retour aux objets',
        'status_line' => [
            'available' => 'Disponible. Les bénévoles peuvent le choisir pour un quart.',
            'unavailable' => 'Indisponible. Les bénévoles ne peuvent pas le choisir pour un quart.',
            'archived' => 'Archivé. Il ne figure plus dans la liste.',
        ],
        'folder' => 'Dossier d’information',
        'past_year' => '12 derniers mois',
        'uses' => '{0} Aucune utilisation|{1} :count utilisation|[2,*] :count utilisations',
        'last_used' => 'Dernière utilisation',
        'never_used' => 'Jamais',
        'coming_up' => 'À venir',
        'nothing_coming_up' => 'Aucune inscription à venir ne prend cet objet.',
        // Gestion par les responsables (#1061).
        'archived' => 'Archivés (:count)',
        'add' => [
            'open' => 'Ajouter un objet',
            'title' => 'Ajouter un objet',
            'name_label' => 'Nom',
            'folder_label' => 'Dossier',
            'no_folder' => 'Aucun dossier',
            'save' => 'Ajouter',
            'archived_clash' => 'Un objet archivé s’appelle :name.',
            'restore' => 'Restaurer :name',
        ],
        'actions' => [
            'rename' => 'Renommer',
            'rename_title' => 'Renommer l’objet',
            'name_label' => 'Nom',
            'edit_comment' => 'Modifier le commentaire',
            'comment_title' => 'Modifier le commentaire',
            'comment_label' => 'Commentaire',
            'change_folder' => 'Changer de dossier',
            'folder_title' => 'Changer de dossier',
            'folder_label' => 'Dossier',
            'no_folder' => 'Aucun dossier',
            'mark_unavailable' => 'Marquer indisponible',
            'make_available' => 'Rendre disponible',
            'archive' => 'Archiver',
            'restore' => 'Restaurer',
            'save' => 'Enregistrer',
            'cancel' => 'Annuler',
            'confirm_unavailable' => 'Marquer :name indisponible?',
            'confirm_archive' => 'Archiver :name?',
            'upcoming' => '{1} 1 inscription à venir prend cet objet. Elle le garde.|[2,*] :count inscriptions à venir prennent cet objet. Elles le gardent.',
        ],
    ],

    // La vue Favoris de l’onglet Objets (#1062, ADR-0039 §3, §8).
    'favourites' => [
        'switch_label' => 'Afficher',
        'objects' => 'Objets',
        'favourites' => 'Favoris (:count)',
        'intro' => 'L’objet préféré de chaque bénévole et pourquoi il l’aime. Aimez ceux avec lesquels vous êtes d’accord.',
        'empty' => 'Aucun favori pour l’instant.',
        'add' => 'Ajouter votre favori',
        'add_title' => 'Ajouter votre favori',
        'change_title' => 'Modifier votre favori',
        'object' => 'Objet',
        'object_placeholder' => 'Choisir un objet',
        'why' => 'Pourquoi je l’aime',
        'posted_by' => 'Publié par',
        'likes' => 'J’aime',
        'like' => 'J’aime · :count',
        'like_label' => 'Aimer le favori de :poster sur :object',
        'like_count' => '{1} :count j’aime|[0,*] :count j’aime',
        'change' => 'Modifier',
        'remove' => 'Retirer',
        'remove_title' => 'Retirer ce favori?',
        'remove_body' => 'La note sur :object et ses j’aime sont retirés.',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
        'error' => [
            'duplicate' => 'Vous avez déjà un favori sur cet objet.',
            'already_liked' => 'Vous aimez déjà ce favori.',
        ],
    ],

    // Les écrans des qualifications (#789, ADR-0033 §3, §4) : par visite et par membre.
    'qualifications' => [
        'back' => 'Retour aux visites',
        'tour_heading' => 'Qui donne :tour',
        'member_heading' => 'Visites que donne :name',
        'active_heading' => 'Qualifiés',
        'inactive_heading' => 'Inactives',
        'none_active' => 'Personne pour l’instant.',
        'none_active_member' => 'Aucune visite pour l’instant.',
        'column_member' => 'Membre',
        'column_tour' => 'Visite',
        'column_last_vet_date' => 'Dernière vérification',
        'no_date' => 'Aucune date',
        'add' => 'Ajouter',
        'add_member_title' => 'Ajouter un membre à :tour',
        'add_tour_title' => 'Ajouter une visite pour :name',
        'member_label' => 'Membre',
        'tour_label' => 'Visite',
        'last_vet_date_label' => 'Dernière vérification',
        'change_date' => 'Changer la date',
        'change_date_title' => 'Changer la date de la dernière vérification',
        'remove' => 'Retirer',
        'remove_title' => 'Retirer cette qualification?',
        'remove_body' => 'Le membre ne pourra plus s’inscrire à cette visite.',
        'retired_tour' => 'Retirée',
        'not_current' => 'N’est plus membre actif',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
        'future_date' => 'La date de la dernière vérification ne peut pas être dans le futur.',
        'roster_link' => 'Visites',
    ],
    // Dons sur la liste d’un groupe des Amis (#1212, ADR-0038 §16) : la colonne Dernier don et
    // la boîte de dialogue des dons d’une adhésion.
    'donations' => [
        'last_donation' => 'Dernier don',
        'sort' => 'Trier par dernier don',
        'roster_link' => 'Dons',
        'title' => 'Dons de :name',
        'empty' => 'Aucun don pour l’instant.',
        'column_date' => 'Date',
        'column_amount' => 'Montant',
        'date_label' => 'Date',
        'amount_label' => 'Montant',
        'add' => 'Ajouter un don',
        'edit' => 'Modifier',
        'delete' => 'Supprimer',
        'confirm_delete' => 'Supprimer ce don?',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
        'future_date' => 'La date du don ne peut pas être dans le futur.',
    ],
    'coming_soon' => 'Cette section arrive bientôt.',

    // Onglet Horaire (#353, ADR-0021 §1) — la surface de lecture des horaires.
    'scheduling_panel' => [
        'empty' => 'Aucun horaire pour l’instant.',
        // La liste des horaires passés, réservée aux officiers (ADR-0037 §4), et le lien de retour.
        'past_link' => 'Horaires passés',
        'current_link' => 'Horaires actuels',
        'past_empty' => 'Aucun horaire passé.',
        'draft_badge' => 'Brouillon',
        'date_range' => 'Du :start au :end',
        'back_to_list' => 'Tous les horaires',
        // Réglages des rappels (#486, ADR-0024 §7) — l'interrupteur marche/arrêt et le nombre de
        // jours d'avance de l'administrateur·rice de l'horaire, affichés dans la vue liste.
        'reminders' => [
            'heading' => 'Rappels de quart',
            'description' => 'Envoyer aux membres un rappel par courriel quelques jours avant chaque quart auquel ils sont inscrits.',
            'lead_days_label' => 'Jours avant le quart',
        ],
        // Réglages de l'alerte de poste vacant (#487, ADR-0024 §7) — l'interrupteur, le délai et
        // les types de quart surveillés, affichés sur la vue en liste.
        'empty_desk' => [
            'heading' => 'Alerte de poste vacant',
            'description' => 'Tous les trois jours du mois, indiquer par courriel aux membres quels quarts surveillés n’ont toujours personne d’inscrit.',
            'days_ahead_label' => 'Nombre de jours à vérifier',
            'watched_label' => 'Types de quart à surveiller',
            'no_kinds' => 'Ce groupe n’a pas encore de types de quart à surveiller.',
        ],
        // La carte « Choisir qui peut s’inscrire » de l’onglet Paramètres (#1012, ADR-0021 §4).
        'chosen_audiences' => [
            'heading' => 'Choisir qui peut s’inscrire',
            'description' => 'Permettre aux planificateurs d’offrir un créneau aux groupes de leur choix, ou à une liste enregistrée de groupes comme MIS.',
            'private_note' => 'Ce groupe est privé. Les membres des autres groupes ne voient pas ses horaires et ne peuvent donc pas s’inscrire.',
        ],
        // Réglages du libre-service (#582, ADR-0026 §1 et §2) — l'interrupteur marche/arrêt du
        // libre-service et la durée d'une unité en minutes, affichés sur la vue en liste.
        'self_serve' => [
            'heading' => 'Quarts en libre-service',
            'description' => 'Permettre aux membres de créer leurs propres quarts sur les horaires publiés de ce groupe. Chaque quart les inscrit du même coup.',
            'unit_minutes_label' => 'Minutes par unité',
            // M’inscrire à un quart (#585, ADR-0026 §1, §2) — la boîte de dialogue créer / modifier /
            // supprimer côté membre et sa validation, sur un horaire publié d'un groupe en libre-service.
            'write' => 'M’inscrire à un quart',
            'create_title' => 'M’inscrire à un quart',
            'edit_title' => 'Modifier mon quart',
            'confirm_delete' => 'Supprimer ce quart ? Cela vous en retire. Cette action est irréversible.',
            'edit' => 'Modifier',
            'delete' => 'Supprimer',
            'save' => 'Enregistrer',
            'cancel' => 'Annuler',
            'field' => [
                'kind' => 'Poste',
                'kind_placeholder' => 'Choisir un poste',
                'date' => 'Date',
                'starts_at' => 'Heure de début',
                'units' => 'Unités',
            ],
            'ends_at_preview' => 'Se termine à :time',
            'units_option' => '{1} :count unité|[2,*] :count unités',
            'start_before_today' => 'Choisissez aujourd’hui ou un jour ultérieur.',
            'kind_required' => 'Choisissez un poste.',
            'tour_kind' => 'Vous ne pouvez pas créer votre propre quart à un poste qui comporte des visites.',
            // L'avertissement de conflit de poste (#588, ADR-0026 §5) — un·e autre interprète est
            // déjà à ce poste à ce moment. Un avertissement, non un blocage : le membre peut passer outre.
            'station_clash' => 'Un·e autre interprète est déjà à ce poste à ce moment.',
            'station_clash_confirm' => 'Un·e autre interprète sera à ce poste à ce moment. Continuer ?',
            'continue' => 'Continuer',
        ],
        // Gestion des types de quart (#567, ADR-0021 §3) — le bloc ajouter / renommer / retirer /
        // réactiver / réordonner de l'administrateur·rice de l'horaire, affiché dans la vue liste. Le
        // nom d'un type est du contenu rédigé par un·e responsable (ADR-0004) ; le reste est de
        // l'habillage traduit.
        'shift_kinds' => [
            'heading' => 'Types de quart',
            'empty' => 'Ce groupe n’a pas encore de types de quart.',
            'add_label' => 'Ajouter un type de quart',
            'name_label' => 'Nom',
            'edit' => 'Modifier',
            'edit_title' => 'Modifier :name',
            'retire' => 'Retirer',
            'reinstate' => 'Réactiver',
            'off_site' => 'Hors site',
            'off_site_note' => 'Hors site : objets retenus la veille et le lendemain',
            'show_retired' => '{1} Afficher :count type retiré|[2,*] Afficher :count types retirés',
            'hide_retired' => 'Masquer les types retirés',
            'move_up_named' => 'Monter :name',
            'move_down_named' => 'Descendre :name',
        ],
        // La visite qu’un·e membre donne à l’inscription (#790, ADR-0033 §2).
        'tour' => [
            'field_label' => 'Visite',
            'placeholder' => 'Choisissez une visite',
            'required' => 'Choisissez la visite que vous donnerez.',
            'not_givable' => 'Vous ne pouvez pas donner cette visite à ce quart.',
            // Un·e responsable de l'horaire choisit une visite que le type n'offre pas (#806).
            'not_offered' => 'Cette visite n’est pas donnée à ce quart.',
            'none_here' => 'Ce quart n’a pas de visites.',
            // Placement par un·e responsable et changement de visite (#791, ADR-0033 §6).
            'none' => 'Aucune visite',
            'change' => 'Changer de visite',
        ],
        // Remplacement sur une visite de groupe (#798, ADR-0032 §8) : on ne peut pas se désinscrire,
        // on cède sa place à un membre qui pourrait la prendre.
        'substitute' => [
            'action' => 'Se faire remplacer',
            'title' => 'Choisir un·e remplaçant·e',
            'field_label' => 'Remplaçant·e',
            'placeholder' => 'Choisissez un membre',
            'none' => 'Personne d’autre ne peut donner cette visite.',
            'submit' => 'Me faire remplacer',
            'not_eligible' => 'Ce membre ne peut pas donner cette visite.',
        ],
        // Maintenance des objets (#584, ADR-0026 §3) — la collection à manipuler qu’un·e
        // interprète de galerie apporte sur le plancher. Même forme que les types de quart.
        'objects' => [
            // À côté d’un objet indisponible dans le sélecteur, qui l’affiche désactivé (ADR-0039 §7).
            'unavailable' => 'Indisponible',
            // À côté d’un objet qu’une autre inscription tient à l’heure choisie, affiché désactivé
            // avant l’enregistrement (#1061, ADR-0039 §7). :when est le début du quart qui le tient.
            'taken' => 'Pris le :when',
            // Le sélecteur d’objets sur les flux créer / prendre / placer (#586, ADR-0026 §3) —
            // un multi-sélecteur avec recherche, affiché seulement si le groupe a des objets listés.
            'field_label' => 'Objets',
            'search' => 'Rechercher un objet',
            'no_matches' => 'Aucun objet ne correspond.',
            // Refusé à l’écriture : l’objet est déjà sorti sur une autre inscription à une heure
            // qui chevauche. Nomme l’objet et la date et l’heure de l’autre quart.
            'clash' => ':object est déjà sorti le :when. Choisissez un autre objet.',
        ],
        // Rédaction (#354) — visible seulement pour un·e responsable horaire /
        // président·e / super-palier (contrôlé côté serveur via `can`). Publier /
        // dépublier sont les deux transitions d’état.
        'new' => 'Nouvel horaire',
        'edit' => 'Modifier',
        'publish' => 'Publier',
        'unpublish' => 'Dépublier',
        'delete' => 'Supprimer',
        'create_title' => 'Nouvel horaire',
        'edit_title' => 'Modifier l’horaire',
        'confirm_delete' => 'Supprimer cet horaire ? Cette action est irréversible.',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
        'field' => [
            'name' => 'Nom',
            'starts_on' => 'Date de début',
            'ends_on' => 'Date de fin',
            'description' => 'Description',
        ],
        // Formulaire de rédaction des créneaux (#356 front end, ADR-0021 §2) — les commandes
        // ajouter / modifier / supprimer de la ou du responsable horaire sur un horaire ouvert,
        // contrôlées par les indices `can` du serveur. « edit » / « delete » ci-dessus sont
        // réutilisés ; ces clés nomment le formulaire et ses champs. Le sélecteur de type puise
        // dans les `shift_kinds` du groupe ; le sélecteur d’audience offre les deux cas ShiftAudience.
        'new_shift' => 'Nouveau créneau',
        'create_shift_title' => 'Nouveau créneau',
        'edit_shift_title' => 'Modifier le créneau',
        'confirm_delete_shift' => 'Supprimer ce créneau ? Cette action est irréversible.',
        'shift_field' => [
            'date' => 'Date',
            'starts_time' => 'Heure de début',
            'ends_time' => 'Heure de fin',
            'capacity' => 'Capacité',
            'kind' => 'Type',
            'kind_none' => 'Aucun type',
            'audience' => 'Audience',
            // Les groupes choisis et le choix d’une liste enregistrée (#1012).
            'audience_groups' => 'Groupes',
            'audience_list' => 'Ajouter une liste enregistrée',
            'audience_list_none' => 'Choisir une liste',
        ],
        'audience' => [
            'group' => 'Membres du groupe',
            'open' => 'Ouvert à tous',
            'chosen' => 'Groupes choisis',
        ],
        // L’auditoire choisi (#1012, ADR-0021 §4) : validation et libellé sur la carte d’un créneau.
        'audience_chosen_off' => 'Ce groupe n’offre pas les groupes choisis. Choisissez Membres du groupe ou Ouvert à tous.',
        'audience_groups_required' => 'Choisissez au moins un groupe.',
        'audience_groups_invalid' => 'Choisissez seulement des groupes actifs.',
        'audience_card_label' => 'Groupes choisis : :groups',
        // Création de créneaux (#356, ADR-0021 §2) — messages de validation affichés par
        // les Form Requests lorsque la plage de dates est appliquée dans les deux sens :
        // un créneau ne peut sortir de son horaire, et un horaire ne peut se resserrer en
        // excluant les créneaux qui s’y trouvent déjà.
        'shift_outside_range' => 'Ce créneau se situe en dehors de la plage de dates de l’horaire.',
        // Un créneau se termine après son début, le même jour (#1003).
        'shift_ends_before_start' => 'L’heure de fin doit être après l’heure de début.',
        // The group-tour kind goes on Shifts only through Bookings (#1003).
        'group_tour_kind_refused' => 'Ce type est réservé aux visites de groupe. Choisissez un autre type.',
        'schedule_range_conflict' => 'Les dates de l’horaire ne peuvent exclure un créneau qui s’y trouve déjà. Déplacez ou supprimez ces créneaux d’abord.',
        // Création / suppression en lot (#362, ADR-0021 §2) — un lot est N écritures
        // simples plus un rapport. Ces messages nomment les lignes ignorées par une
        // exécution : ce sont des résultats utiles, non des erreurs, affichés comme un
        // rapport sur la page plutôt qu’un échec de validation.
        'bulk' => [
            'skipped_outside_range' => 'Ignoré — cette journée se situe en dehors de la plage de dates de l’horaire.',
            'skipped_has_sign_ups' => 'Ignoré — ce créneau compte des membres inscrits. Retirez-les d’abord.',
            // Placement groupé des inscriptions d’un·e membre (#363, ADR-0021 §5) — une
            // exécution respecte la capacité et la règle d’une seule place par rangée,
            // en ignorant et nommant ce qu’elle ne peut inscrire.
            'skipped_full' => 'Ignoré — ce créneau est déjà complet.',
            'skipped_already_signed_up' => 'Ignoré — cette·ce membre a déjà une place sur ce créneau.',
            // Changement de type en lot (#1097, ADR-0021 §5) : un créneau commencé garde son
            // type, pour que son historique reste tel quel.
            'skipped_started' => 'Ignoré — ce créneau a déjà commencé.',
            'same_kind_refused' => 'Choisissez un nouveau type différent du type actuel.',
            // Formulaire de création / suppression en lot des créneaux (#362 front end,
            // ADR-0021 §2) — l’outil qui fait d’un mois une seule exécution. Aucun
            // intervalle : un créneau tombe sur chaque jour de semaine correspondant de la
            // plage. La suppression cible le même filtre et se confirme avant de s’exécuter.
            'open' => 'Créneaux en lot',
            'title' => 'Créer des créneaux en lot',
            'change_title' => 'Changer le type des créneaux',
            'description' => 'Créez un créneau à chaque heure, sur chaque jour de semaine choisi d’une plage de dates. Supprimer ou Changer le type agit sur tous les créneaux correspondants.',
            'create' => 'Créer les créneaux',
            'delete' => 'Supprimer les correspondants',
            'change' => 'Changer le type',
            // Une exécution prend une ou plusieurs paires début / fin (#734).
            'add_time' => 'Ajouter une heure',
            'remove_time' => 'Retirer l’heure',
            'confirm_delete' => 'Supprimer tous les créneaux correspondant à ce filtre ? Les créneaux comptant des membres inscrits sont conservés. Cette action est irréversible.',
            'confirm_change' => 'Changer le type de tous les créneaux correspondant à ce filtre ? Les créneaux comptant des membres inscrits et les créneaux déjà commencés restent tels quels.',
            'field' => [
                'starts_time' => 'Heure de début',
                'ends_time' => 'Heure de fin',
                'capacity' => 'Capacité',
                'kind' => 'Type',
                'kind_none' => 'Aucun type',
                'new_kind' => 'Nouveau type',
                'weekdays' => 'Jours de la semaine',
                'all_days' => 'Tous les jours',
                'from_date' => 'Date de début',
                'to_date' => 'Date de fin',
            ],
            // Le rapport d’exécution (#362 front end) — un résultat utile, non une erreur :
            // le nombre créé ou retiré, et chaque ligne ignorée avec sa raison.
            'report' => [
                'created' => '{0} Aucun créneau créé.|{1} :count créneau créé.|[2,*] :count créneaux créés.',
                'deleted' => '{0} Aucun créneau retiré.|{1} :count créneau retiré.|[2,*] :count créneaux retirés.',
                'changed' => '{0} Aucun créneau modifié.|{1} :count créneau modifié.|[2,*] :count créneaux modifiés.',
                'skipped_heading' => '{1} :count ignoré :|[2,*] :count ignorés :',
                'dismiss' => 'Fermer',
            ],
        ],
        // Placement / retrait groupé des inscriptions d’un·e membre (#363 front end,
        // ADR-0021 §5) — l’outil « membre dans l’horaire » qui retire la quinzaine de la
        // Réception : un·e habitué·e placé·e sur chaque créneau que nomme un filtre, chaque
        // semaine ou aux deux semaines, en une exécution — et défait de la même façon.
        // Volontairement distinct de la création de créneaux en lot (#362) : un autre acteur,
        // un autre moment. L’intervalle et son point d’ancrage vivent uniquement dans le
        // formulaire ; aucun motif n’est stocké.
        'bulk_assign' => [
            'open' => 'Inscriptions en lot',
            'title' => 'Placer en lot les inscriptions d’un·e membre',
            'description' => 'Placez un·e membre sur chaque créneau correspondant à ce filtre d’une plage de dates — chaque semaine ou aux deux semaines. Le retrait libère ce·tte membre de chaque créneau correspondant.',
            'place' => 'Placer le·la membre',
            'remove' => 'Retirer les correspondants',
            'confirm_remove' => 'Retirer ce·tte membre de chaque créneau correspondant à ce filtre ? Cela libère ses places. Cette action est irréversible.',
            'field' => [
                'member' => 'Membre',
                'member_none' => 'Choisir un·e membre…',
                'member_empty' => 'Aucun·e membre plaçable dans ce groupe.',
                'weekdays' => 'Jours de la semaine',
                'all_days' => 'Tous les jours',
                'starts_time' => 'Heure de début',
                'ends_time' => 'Heure de fin',
                'from_date' => 'Date de début',
                'to_date' => 'Date de fin',
                'interval' => 'Intervalle',
                'anchor_date' => 'Date d’ancrage',
                'anchor_hint' => 'Les semaines aux deux semaines sont comptées à partir de cette date.',
            ],
            'interval' => [
                'weekly' => 'Chaque semaine',
                'biweekly' => 'Une semaine sur deux',
            ],
            // Le rapport d’exécution — un résultat utile, non une erreur : les places
            // occupées ou libérées, et chaque ligne ignorée avec sa raison (un créneau
            // complet, ou une place déjà détenue).
            'report' => [
                'placed' => '{0} Aucune place occupée.|{1} :count place occupée.|[2,*] :count places occupées.',
                'removed' => '{0} Aucune place libérée.|{1} :count place libérée.|[2,*] :count places libérées.',
                'skipped_heading' => '{1} :count ignoré :|[2,*] :count ignorés :',
                'dismiss' => 'Fermer',
            ],
        ],
        // Validation des inscriptions (#357, ADR-0021 §Sign-up) — affichée par le Form
        // Request lorsqu’une place ne peut être prise, et par la modification du créneau
        // lorsque la capacité laisserait un·e membre sans place.
        'shift_full' => 'Ce créneau est complet.',
        'already_signed_up' => 'Vous êtes déjà inscrit·e à ce créneau.',
        'capacity_below_signups' => 'La capacité ne peut être inférieure au nombre de membres déjà inscrit·es. Retirez d’abord des membres.',
        // Agenda (#355, #357) — les créneaux de l’horaire ouvert, groupés par jour.
        // « seats » indique les places occupées sur la capacité ; « sign_up » est
        // l’action s’inscrire / se désister.
        'agenda' => [
            'aria_label' => 'Agenda',
            'show_earlier' => 'Afficher les créneaux précédents',
            'empty' => 'Aucun créneau pour cet horaire pour l’instant.',
            'time_range' => 'De :start à :end',
            'seats' => ':taken / :capacity occupées',
            'sign_up' => [
                'take' => 'S’inscrire',
                'drop' => 'Se désister',
                'full' => 'Complet',
                'needed' => '{1} :count place à pourvoir|[2,*] :count places à pourvoir',
                'nobody' => 'Personne inscrit·e pour l’instant',
                'signed_up_label' => 'Inscrit·es',
            ],
            // Affectation et retrait par la ou le responsable (#359) — visible
            // uniquement pour une ou un gestionnaire d’horaire.
            'assign' => [
                'place' => 'Affecter un membre',
                'title' => 'Affecter un membre à ce quart',
                'search' => 'Rechercher des membres…',
                'empty' => 'Aucun membre à affecter.',
                'remove' => 'Retirer du quart',
                'confirm_remove' => 'Retirer ce membre du quart ?',
            ],
            // Fin de quart (#445, PRD #443, ADR-0023 §5) — la ou le titulaire du quart
            // enregistre le nombre de visiteur·euses servi·es, sur son propre quart, à partir
            // de cinq minutes avant la fin. Le bouton reste désactivé tant qu’aucun nombre
            // n’est saisi ; le serveur applique le reste.
            'sign_out' => [
                // La section Rapport après le quart (#652, PRD #651) — une entrée par siège sous
                // les détails du quart. `record` est le bouton du premier enregistrement ;
                // `record_needs_count` explique le bouton désactivé ; `count_help` demande de ne
                // compter que ses propres visiteur·euses, contre le double comptage. `progress` et
                // `recorded` s’accordent avec le nombre (`transChoice`, #668).
                'heading' => 'Rapport après le quart',
                'progress' => ':recorded sur :total enregistré|:recorded sur :total enregistrés',
                'you' => ':name (vous)',
                'no_count' => 'Aucun nombre pour l’instant',
                'count_label' => 'Visiteur·euses servi·es',
                'count_help' => 'Comptez seulement les visiteur·euses que vous avez servi·es.',
                'count_help_correcting' => 'Comptez seulement les visiteur·euses que :name a servi·es.',
                'record' => 'Enregistrer le quart',
                'record_needs_count' => 'Saisissez le nombre de visiteur·euses pour enregistrer le quart.',
                'record_needs_provenance' => 'Saisissez le nombre de visiteur·euses et les cinq provenances pour enregistrer le quart.',
                'change' => 'Modifier',
                'placeholder' => 'Nombre',
                'recorded' => ':count visiteur·euse|:count visiteur·euses',
                'count_required' => 'Saisissez le nombre de visiteur·euses.',
                'whole_number' => 'Saisissez un nombre entier de visiteur·euses.',
                'not_negative' => 'Le nombre de visiteur·euses ne peut pas être négatif.',
                // La correction de l’officier·ère (#450, #653, ADR-0023 §5) — Modifier sur chaque
                // entrée du rapport après le quart, sans échéance. `correcting` nomme le siège
                // ouvert pour ne pas confondre une correction avec son propre siège. `save` et
                // `cancel` ferment tout formulaire rouvert, correction ou Modifier.
                'correcting' => 'Correction des visiteur·euses de :name',
                'save' => 'Enregistrer les modifications',
                'save_needs_count' => 'Saisissez le nombre de visiteur·euses pour enregistrer les modifications.',
                'save_needs_provenance' => 'Saisissez le nombre de visiteur·euses et les cinq provenances pour enregistrer les modifications.',
                'cancel' => 'Annuler',
                // Après un enregistrement (#668) : « Enregistré. » à côté de l’entrée, et l’aide sur
                // le bouton Modifier d’une autre entrée tant que le formulaire ouvert a des
                // modifications non enregistrées.
                'saved' => 'Enregistré.',
                'change_blocked' => 'Enregistrez ou annulez d’abord vos modifications.',
                // Qui a enregistré une entrée en dernier, et quand (#654) — le ou la titulaire du
                // siège, ou la correction d’un·e officier·ère. `:time` suit l’heure de l’organisme.
                'last_edited' => 'Dernière modification par :name · :time',
                // Le commentaire facultatif sur sa propre entrée (#655). Seul·e l’auteur·e et un·e
                // responsable de l’horaire le lisent ; la correction d’un·e officier·ère n’a pas
                // cette case.
                'comment_label' => 'Commentaire (facultatif)',
                'comment_help' => 'Questions des visiteur·euses, déroulement du quart, ou tout ce que vous avez remarqué sur le terrain',
                'comment_max' => 'Le commentaire peut compter au plus 2 000 caractères.',
                'comment_count' => ':count sur :max caractères',
                'comment_officer' => 'Seul·e le ou la bénévole peut écrire un commentaire sur son entrée.',
                // La seconde case des groupes qui mènent des circuits (#447, ADR-0023 §2) —
                // visiteur·euses servi·es en dehors du circuit, facultatif.
                'extra_label' => 'Visiteur·euses servi·es hors du circuit',
                'extra_placeholder' => 'Facultatif',
                'extra_recorded' => ':count hors du circuit',
                'extra_whole_number' => 'Saisissez un nombre entier d’interactions supplémentaires.',
                'extra_not_negative' => 'Le nombre d’interactions supplémentaires ne peut pas être négatif.',
                // Les cinq provenances des visiteur·euses de GDR (#448, ADR-0023 §3) — la ventilation
                // à côté du décompte, GDR seul. Les cinq doivent totaliser le décompte ;
                // `provenance_sum` nomme les deux totaux. Les cinq étiquettes reprennent le libellé
                // que le legacy affiche au sign-out depuis 2020.
                'provenance_heading' => 'Provenance des visiteur·euses',
                'provenance_france_europe' => 'France + Europe Fr',
                'provenance_quebec' => 'Prov Québec',
                'provenance_toronto' => 'Toronto',
                'provenance_rest_of_canada' => 'Reste du Canada',
                'provenance_other_countries' => 'Autres Pays',
                'provenance_sum' => 'Les cinq provenances totalisent :sum, mais le nombre de visiteur·euses est :count.',
                'provenance_required' => 'Saisissez un nombre pour chaque provenance.',
                'provenance_whole_number' => 'Saisissez un nombre entier de visiteur·euses.',
                'provenance_not_negative' => 'Le nombre de visiteur·euses ne peut pas être négatif.',
            ],
        ],
        // Mes inscriptions (#449, PRD #443, ADR-0023 §5) — le panneau des quarts en
        // souffrance : les quarts à venir de la ou du bénévole, plus tout quart passé dans la
        // fenêtre de 28 jours qui attend encore un nombre de visiteur·euses. Il traverse les
        // horaires ; absent, et non vide, quand il n’y a rien à montrer.
        'mine' => [
            'aria_label' => 'Mes inscriptions',
            'heading' => 'Mes inscriptions',
            'toggle' => 'Afficher ou masquer Mes inscriptions',
            'subtitle' => 'Vos quarts à venir, et tout quart récent qui attend encore un nombre de visiteur·euses.',
            // Un groupe qui ne recueille aucun nombre ne liste que les quarts à venir (#865).
            'subtitle_upcoming' => 'Vos quarts à venir.',
        ],
        // Calendrier (#360) — la vue en grille mensuelle et sa fiche du jour.
        'calendar' => [
            'aria_label' => 'Calendrier',
            'previous' => 'Mois précédent',
            'next' => 'Mois suivant',
            'shift_count' => '{1} :count créneau|[2,*] :count créneaux',
        ],
        // Créneaux ouverts inter-groupes (#361, ADR-0021 §Inscription) — les créneaux « open »
        // d'autres groupes que la lectrice découvre, toujours présents mais réduits à une ligne,
        // toujours attribués à leur groupe propriétaire. `summary` coiffe la bande repliée ;
        // `show_all` / `hide_all` est le tout ouvrir / tout fermer ; `chip` est le compte compact
        // dans la case du calendrier.
        'foreign' => [
            'summary' => '{1} :count autre ouvert à vous — :group|[2,*] :count autres ouverts à vous — :group',
            'show_all' => 'Ouverts à moi ailleurs',
            'hide_all' => 'Masquer les créneaux des autres groupes',
            'chip' => '+:count ouvert(s)',
        ],
    ],

    'role' => [
        'chair' => 'Président·e',
        'secretary' => 'Secrétaire',
        'treasurer' => 'Trésorier·ère',
        'scheduler' => 'Responsable horaire',
        'statistician' => 'Statisticien·ne',
        'vetting' => 'Vérification',
        'librarian' => 'Bibliothécaire',
        'booker' => 'Responsable des réservations',
        'executive' => 'Direction générale',
    ],
];
