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
        'attachments_hint' => 'Courriel seulement. Jusqu’à 10 Mo.',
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
    'error' => [
        'audience' => 'Choisissez l’un des destinataires proposés.',
        'no_tick' => 'Cochez Publier dans les Nouvelles, Courriel ou les deux.',
        'post_all_members' => 'Publier dans les Nouvelles est réservé à Tous les membres.',
        'attachments_email' => 'Les pièces jointes accompagnent le courriel seulement. Cochez Courriel ou retirez-les.',
        'attachments_size' => 'Les pièces jointes peuvent totaliser 10 Mo au plus.',
    ],
];
