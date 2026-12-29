<?php

// Outils des responsables › Communications (#1160, spec #1158, ADR-0043) : le chrome de la page. Ce
// qu'écrit l'expéditeur est du contenu et part tel quel. Reflète lang/en/communications.php clé pour clé.
return [
    'title' => 'Communications',
    'sections' => [
        'post_or_email' => 'Publier ou envoyer un courriel',
        'flash_messages' => 'Messages éclair',
    ],
    // Publier ou envoyer un courriel (ADR-0043 §2).
    'form' => [
        'to' => 'À',
        'send_as' => 'Envoyer comme',
        'post' => 'Publier dans les Nouvelles',
        'email' => 'Courriel',
        'subject' => 'Objet',
        'message' => 'Message',
        'attachments' => 'Pièces jointes',
        'attachments_hint' => 'Courriel seulement. Jusqu’à :size Mo.',
        // Le bouton dit ce qui va se passer.
        'send_post' => 'Publier',
        'send_email' => 'Envoyer le courriel',
        'send_both' => 'Publier et envoyer le courriel',
        'sending' => 'Envoi…',
    ],
    // Ce que la page affiche une fois, après un envoi.
    'sent' => [
        'posted' => 'Publié dans les Nouvelles.',
        'emailed' => 'Courriel en file d’attente pour :count membre.|Courriel en file d’attente pour :count membres.',
        'held' => 'Courriel enregistré, non envoyé : le courriel est désactivé sur la bêta.',
    ],
    // L’expéditeur d’un message éclair sans auteur : importé de l’ancien site (#1136).
    'dmv_sender' => 'DMV',
    // Messages éclair (ADR-0043 §3–§4).
    'flash' => [
        'intro' => 'S’affiche à la première page de chaque visite jusqu’à ce que la personne choisisse Ne plus afficher ou que la date de fin soit passée. Cette liste montre chaque message en cours que vous pouvez modifier.',
        'new' => 'Nouveau message éclair',
        'edit' => 'Modifier le message éclair',
        'empty' => 'Aucun message éclair en cours.',
        'to' => 'À',
        'message' => 'Message',
        'ends_on' => 'Afficher jusqu’au',
        'by' => 'Par',
        'ends' => 'Fin',
        'actions' => 'Actions',
        'signed' => 'Signé : :name',
        'save_new' => 'Afficher le message éclair',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
        'edit_action' => 'Modifier',
        'end_action' => 'Terminer maintenant',
        'end_confirm' => 'Terminer ce message éclair maintenant? Il ne s’affichera plus pour personne.',
        'error' => [
            'body' => 'Écrivez un message.',
            'ends_on' => 'Choisissez le dernier jour d’affichage.',
            'ends_on_past' => 'La date de fin ne peut pas précéder aujourd’hui.',
        ],
    ],
    // La fenêtre à la première page d’une visite (ADR-0043 §5).
    'popup' => [
        'title' => 'Messages éclair',
        'count' => ':count message pour vous|:count messages pour vous',
        'none_left' => 'Aucun de ces messages ne s’affichera de nouveau',
        'to' => 'À : :audience',
        'hide' => 'Ne plus afficher',
        'hidden' => 'Ce message ne s’affichera plus.',
        'undo' => 'Annuler',
        'read_more' => 'Lire la suite',
        'show_less' => 'Réduire',
        'close' => 'Fermer',
    ],
    'error' => [
        'audience' => 'Choisissez l’un des destinataires proposés.',
        'no_tick' => 'Cochez Publier dans les Nouvelles, Courriel ou les deux.',
        'post_all_members' => 'Publier dans les Nouvelles est réservé à Tous les membres.',
        'attachments_email' => 'Les pièces jointes accompagnent le courriel seulement. Cochez Courriel ou retirez-les.',
        'attachments_size' => 'Les pièces jointes peuvent totaliser :size Mo au plus.',
    ],
];
