<?php

// URI-segment translation table (Canadian French) for mcamara/laravel-localization.
// Translated segments, not a bare prefix: /dashboard ↔ /fr/tableau-de-bord
// (ADR-0008). Mirrors lang/en/routes.php key-for-key. Only the words change —
// dynamic params ({group}) stay verbatim because group slugs are as-authored
// content, not translated.
return [
    'dashboard' => 'tableau-de-bord',
    'apply' => 'postuler',
    'apply_code' => 'postuler/code',

    // Zone A — personal
    'calendar' => 'calendrier',
    'hours' => 'heures',
    'directory' => 'annuaire',
    // Fiche d'un membre (#172, PRD #167). Le mot anglais « members » se traduit ici
    // par « benevoles » (et non « membres » comme pour officer.members) — voir la
    // note dans lang/en/routes.php sur la collision de segment.
    'members.show' => 'benevoles/{member}',
    // Téléchargement d'un document (#712, ADR-0030 §13). Le {document} est l'identifiant.
    'documents.download' => 'documents/{document}/telecharger',
    // Téléchargement d'un fichier de réunion (#1195, ADR-0044 §4). Le {meetingFile} est l'identifiant.
    'meeting-files.download' => 'fichiers-de-reunion/{meetingFile}/telecharger',
    'news' => 'nouvelles',
    'news.show' => 'nouvelles/{post}',
    // Invitations (#902, ADR-0034) : Mes invitations à la racine, l'onglet Organisation, les
    // pages de création et de modification. Le {invitation} est l'identifiant.
    'invitations' => 'invitations',
    'invitations.hosting' => 'invitations/organisation',
    'invitations.create' => 'invitations/creer',
    'invitations.invitation' => 'invitations/{invitation}',
    'invitations.edit' => 'invitations/{invitation}/modifier',
    // Le passage entre brouillon et ouverte, et la réponse d'un invité (#904).
    'invitations.draft' => 'invitations/{invitation}/brouillon',
    'invitations.reply' => 'invitations/{invitation}/reponse',
    // La liste d'invités (#903) : la page et l'ajout d'une personne, l'ajout en bloc, un invité.
    'invitations.guests' => 'invitations/{invitation}/invites',
    'invitations.guests.audience' => 'invitations/{invitation}/invites/audience',
    'invitations.guest' => 'invitations/{invitation}/invites/{guest}',
    // La page des réponses de l'hôte et la réponse saisie pour un invité (#905).
    'invitations.replies' => 'invitations/{invitation}/reponses',
    'renew' => 'renouveler',
    // Les étapes 2 à 4 du renouvellement (#939, ADR-0038 §9).
    'renew.form' => 'renouveler/formulaire',
    'renew.skills' => 'renouveler/competences',
    'renew.payment' => 'renouveler/paiement',
    'renew.contact' => 'renouveler/contact',
    // Centre d'aide (#517, ADR-0025). L'index à « aide » et un article à
    // « aide/{article} ». Le slug {article} est un identifiant — la MÊME chaîne dans
    // les deux langues — donc seul le mot « aide » change ici.
    'help' => 'aide',
    'help.show' => 'aide/{article}',
    // Rétroaction des testeurs (#676, ADR-0029). Segment provisoire : l'équipe
    // francophone du DMV choisira le mot définitif.
    'feedback' => 'retroaction',
    'feedback.show' => 'retroaction/{feedbackItem}',
    'feedback.status' => 'retroaction/{feedbackItem}/statut',
    'feedback.comments' => 'retroaction/{feedbackItem}/commentaires',
    'feedback.comment' => 'retroaction/{feedbackItem}/commentaires/{feedbackComment}',
    'feedback.screenshot' => 'retroaction/captures/{feedbackScreenshot}',
    'feedback.comment-image' => 'retroaction/images-commentaires/{feedbackCommentImage}',
    // La page d'arrêt des mises à jour d'un abonné (#857, §15) : le lien signé de chaque courriel.
    'feedback.unfollow' => 'retroaction/abonnes/{follower}/arreter',

    // Zone C — officer/admin
    // Les listes de membres (#919, ADR-0038 §5). Une seule route ; chaque mot de liste est
    // inscrit ci-dessous pour figurer dans la table des segments.
    'officer.members.remove-personal-data' => 'officier/membres/retrait-donnees-personnelles',
    'officer.members.renewal' => 'officier/membres/renouvellement',
    'officer.members.renewal.attachment' => 'officier/membres/renouvellement/piece-jointe',
    'officer.members' => 'officier/membres/{list?}',
    'officer.members.list.current' => 'officier/membres/actuels',
    'officer.members.list.resigned' => 'officier/membres/demissionnaires',
    'officer.members.list.past' => 'officier/membres/anciens',
    'officer.members.list.deceased' => 'officier/membres/decedes',
    'officer.members.list.admin' => 'officier/membres/administration',
    'officer.members.list.donors' => 'officier/membres/donateurs',
    'officer.members.emergency' => 'officier/membres/urgence',
    'officer.members.list.applicants' => 'officier/membres/candidats',
    'officer.members.applicants.create' => 'officier/membres/candidats/nouveau',
    'officer.members.applicants.show' => 'officier/membres/candidats/{applicant}',
    'officer.members.applicants.print' => 'officier/membres/candidats/imprimer',
    'officer.members.applicants.print-record' => 'officier/membres/candidats/{applicant}/imprimer',
    'officer.members.record' => 'officier/membres/dossiers/{member}',
    // Les requêtes enregistrées (#923, ADR-0038 §7) : la liste, une nouvelle requête, le formulaire et l'exécution.
    'officer.members.queries' => 'officier/membres/requetes',
    'officer.members.queries.create' => 'officier/membres/requetes/creer',
    'officer.members.queries.edit' => 'officier/membres/requetes/{savedQuery}/modifier',
    'officer.members.queries.run' => 'officier/membres/requetes/{savedQuery}',
    // Les sorties d'une exécution (#924) : le CSV et la page d'étiquettes Avery 5160.
    'officer.members.queries.csv' => 'officier/membres/requetes/{savedQuery}/export.csv',
    'officer.members.queries.labels' => 'officier/membres/requetes/{savedQuery}/etiquettes',
    'officer.communications' => 'officier/communications',
    'officer.reports' => 'officier/rapports',
    'officer.settings' => 'officier/parametres',
    // Paramètres du DMV (#841, ADR-0036 §3) : la section Intendances et le formulaire de structure d'un groupe.
    'officer.settings.stewardships' => 'officier/parametres/intendances',
    'officer.settings.group' => 'officier/parametres/groupes/{group}',
    'officer.settings.group-lists' => 'officier/parametres/listes-de-groupes',
    // État du site (#1167) : une route par onglet ; l'adresse nue est l'onglet Courriel.
    'officer.site-status' => 'officier/etat-du-site',
    'officer.site-status.help' => 'officier/etat-du-site/aide',
    // L'onglet Journal des téléchargements (#754, #1170, ADR-0030) : super-tier seulement.
    'officer.site-status.downloads' => 'officier/etat-du-site/telechargements',
    'officer.site-status.flags' => 'officier/etat-du-site/indicateurs',

    // Dynamic group route. The {group} slug echoes back as-authored even under
    // /fr/ (/fr/groupes/docents) — no per-record slug translation (ADR-0008).
    'groups.show' => 'groupes/{group}/{section?}',

    // Permalien d'un horaire (#353, ADR-0021 §1). « scheduling » → « horaire »
    // (comme l'onglet group.tab.scheduling) ; {group} et {schedule} restent verbatim.
    'groups.scheduling.show' => 'groupes/{group}/horaire/{schedule}',
    // Un dossier de la bibliothèque de documents d'un groupe (#714, ADR-0030 §3). « folders » →
    // « dossiers » ; {group} et {folder} restent verbatim.
    'groups.documents.folder' => 'groupes/{group}/documents/dossiers/{folder}',
    // Les écrans des qualifications d'un groupe (#789, ADR-0033 §4) : par visite et par membre.
    // « tours » → « visites », « members » → « membres » ; {tour} et {membership} restent verbatim.
    'groups.tours.show' => 'groupes/{group}/visites/{tour}',
    'groups.tours.member' => 'groupes/{group}/visites/membres/{membership}',
    // L'onglet Objets (#1059, ADR-0039 §3). Pas de route propre — il passe par groups.show ; la
    // clé est inscrite pour que « objects » → « objets » figure dans la table des segments.
    'groups.objects' => 'groupes/{group}/objets',

    // Rapport annuel des heures d'un groupe (#411, ADR-0022 §5). « hours/report » →
    // « heures/rapport » ; {group} reste verbatim.
    'groups.hours.report' => 'groupes/{group}/heures/rapport',
    // L'export CSV en pendant de chaque rapport (#414, ADR-0022 §8). Un suffixe « .csv » sur le
    // chemin du rapport ; l'extension est universelle et reste verbatim.
    'groups.hours.report.csv' => 'groupes/{group}/heures/rapport.csv',

    // Les trois surfaces d'officier après la matrice annuelle (#412, ADR-0022 §8) : un
    // sélecteur de mois, un historique par membre, et les deux sommaires Membre × douze
    // mois. « month/member/extra/meetings » → « mois/membre/supplementaires/reunions » ;
    // {group} reste verbatim.
    'groups.hours.month' => 'groupes/{group}/heures/mois',
    'groups.hours.member' => 'groupes/{group}/heures/membre',
    'groups.hours.extra' => 'groupes/{group}/heures/supplementaires',
    'groups.hours.meetings' => 'groupes/{group}/heures/reunions',
    // Les exports CSV en pendant de chaque rapport (#414) — un suffixe « .csv » verbatim.
    'groups.hours.month.csv' => 'groupes/{group}/heures/mois.csv',
    'groups.hours.member.csv' => 'groupes/{group}/heures/membre.csv',
    'groups.hours.extra.csv' => 'groupes/{group}/heures/supplementaires.csv',
    'groups.hours.meetings.csv' => 'groupes/{group}/heures/reunions.csv',
    // Sommaire et détail des visites (#800, ADR-0032 §12), avec leurs CSV.
    'groups.hours.tour-summary' => 'groupes/{group}/heures/sommaire-visites',
    'groups.hours.tour-detail' => 'groupes/{group}/heures/detail-visites',
    'groups.hours.tour-summary.csv' => 'groupes/{group}/heures/sommaire-visites.csv',
    'groups.hours.tour-detail.csv' => 'groupes/{group}/heures/detail-visites.csv',

    // Les six rapports annuels à l'échelle du DMV (#413, ADR-0022 §8). À l'échelle de
    // l'organisation, sans {group} — toujours enracinés au groupe racine DMV. Les mots sont
    // traduits. Ils vivent sous Outils d'officier › Rapports (#1150) mais gardent leurs noms
    // hours.* ; les anciens chemins heures/<segment> redirigent ici (routes/web.php).
    'hours.committee-summary' => 'officier/rapports/statistiques-sommaire',
    'hours.committee-detailed' => 'officier/rapports/statistiques-detaillees',
    // Sommaire des interactions avec les visiteurs (#451, ADR-0023 §6). À l'échelle de
    // l'organisation, mais ouvert à tout membre connecté plutôt que réservé aux officiers.
    'hours.visitor-summary' => 'officier/rapports/interactions-visiteurs',
    'hours.ranked' => 'officier/rapports/classement',
    'hours.zero-hours' => 'officier/rapports/zero-heure',
    'hours.zero-shift-hours' => 'officier/rapports/zero-heure-quart',
    'hours.zero-extra-hours' => 'officier/rapports/zero-heure-supplementaire',
    // Les exports CSV en pendant de chaque rapport (#414) — un suffixe « .csv » verbatim.
    'hours.committee-summary.csv' => 'officier/rapports/statistiques-sommaire.csv',
    'hours.committee-detailed.csv' => 'officier/rapports/statistiques-detaillees.csv',
    'hours.visitor-summary.csv' => 'officier/rapports/interactions-visiteurs.csv',
    'hours.ranked.csv' => 'officier/rapports/classement.csv',
    'hours.zero-hours.csv' => 'officier/rapports/zero-heure.csv',
    'hours.zero-shift-hours.csv' => 'officier/rapports/zero-heure-quart.csv',
    'hours.zero-extra-hours.csv' => 'officier/rapports/zero-heure-supplementaire.csv',
    // Activité Wayfinders (#1152) — le Project Activity Report de Legacy, un mois à la fois.
    'hours.wayfinders-activity' => 'officier/rapports/activite-wayfinders',
    'hours.wayfinders-activity.csv' => 'officier/rapports/activite-wayfinders.csv',

    // Paramètres → Profil / Mot de passe (#229, PRD #228). « settings » →
    // « parametres » (sans accent dans l'URL, comme officer.settings).
    'settings' => 'parametres',
    'settings.profile' => 'parametres/profil',
    'settings.profile.photo' => 'parametres/profil/photo',
    'settings.password' => 'parametres/mot-de-passe',
    'settings.skills' => 'parametres/competences',

    // Set password (#1177, ADR-0035 §7): the First sign-in's one page.
    'set-password' => 'definir-mot-de-passe',

    // Connexion, Mot de passe oublié et Réinitialisation (ADR-0008 §5, #1284). Clés au nom de la
    // route, pour que le lien de langue trouve le pendant de chaque page.
    'login' => 'connexion',
    'password.request' => 'mot-de-passe-oublie',
    'password.reset' => 'reinitialiser-mot-de-passe/{token}',
    'password.store' => 'reinitialiser-mot-de-passe',
];
