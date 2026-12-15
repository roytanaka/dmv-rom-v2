<?php

return [
    // Le courriel d'annulation d'inscription (#358, PRD #352, ADR-0021 §Sign-up « Notification »)
    // — le premier courriel de l'application. Chrome uniquement : le nom du membre, le nom du
    // groupe et le libellé du type de quart sont du contenu tel que saisi, transmis et affiché
    // tel quel (ADR-0004).
    'cancellation_email' => [
        'subject' => 'Un quart a été annulé',
        'heading' => 'Un quart a été annulé',
        'intro' => ':member a annulé son inscription à un quart de :group :',
        'footer' => 'La place est de nouveau libre. Aucune action n’est requise, à moins que vous ne souhaitiez la combler.',
        'view_schedule' => 'Voir l’horaire',
    ],
    // L'avis de remplacement (#798, ADR-0032 §9) — une place sur une visite de groupe cédée à un
    // autre membre. Aux deux membres et aux responsables des réservations du groupe.
    'substitution_email' => [
        'subject' => 'Une visite de groupe a un·e remplaçant·e',
        'heading' => 'Une visite de groupe a un·e remplaçant·e',
        'intro' => ':new remplace :old pour une visite de groupe de :group :',
        'view_schedule' => 'Voir l’horaire',
    ],
    // Le courriel de rappel (#486, PRD #352, ADR-0024 §7) — l'unique chrome bilingue commun à
    // tous les groupes. Le nom du membre, le nom du groupe, le nom de l'horaire et le libellé du
    // type de quart sont du contenu tel que saisi, transmis et affiché tel quel (ADR-0004) ; la
    // date figure dans l'objet.
    'reminder_email' => [
        'subject' => 'Rappel : votre quart de :group le :date',
        'heading' => 'Vous avez un quart à venir',
        'intro' => 'Bonjour :member — ceci est un rappel de votre prochain quart de :group :',
        'footer' => 'Merci de votre bénévolat. Si vous ne pouvez plus vous présenter, veuillez annuler votre inscription afin que la place puisse être comblée.',
        'view_schedule' => 'Voir l’horaire',
    ],
    // L'erreur de grille des minutes (#639, ADR-0028) — une heure de quart ou de réunion
    // hors de son pas de 5 minutes (ou de 15 minutes en libre-service).
    'time_off_grid' => 'Choisissez une heure par tranches de :minutes minutes.',
    // Les noms accessibles des listes du sélecteur d'heure (#639).
    'time_field' => [
        'hour' => 'Heure',
        'minute' => 'Minute',
    ],
    // La bascule Agenda / Calendrier (#360, ADR-0021 §7), sur l’horaire d’un groupe et dans
    // Mon calendrier (#1047). Le choix vit dans localStorage ; l’Agenda est la vue par défaut.
    'view' => [
        'aria_label' => 'Choisir une vue',
        'agenda' => 'Agenda',
        'calendar' => 'Calendrier',
    ],
    // Les liens sous une ligne « mes quarts » vide (#1026, #1044), dans Mes prochains quarts du
    // tableau de bord et dans Mon calendrier : les horaires des groupes du membre.
    'find' => 'Trouvez un quart dans un horaire :',
];
