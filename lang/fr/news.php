<?php

// Chaînes des Nouvelles (ADR-0040) : un fil de publications pour tous les membres ou un
// groupe. Éléments d'interface, traduits comme toute l'interface (ADR-0004); les
// publications elles-mêmes sont du contenu rédigé par les bénévoles, affiché tel quel et ne
// passe jamais par ici. Reflète lang/en/news.php. Français canadien.
return [
    'title' => 'Nouvelles',
    // La signature d’une publication sans auteur : nouvelles importées de l’ancien site sans signature (#1128).
    'dmv_author' => 'DMV',
    'empty' => 'Aucune publication pour le moment.',
    'new_post' => 'Nouvelle publication',
    'edited' => 'modifiée',
    'edit' => 'Modifier',
    'delete' => 'Supprimer',
    'save' => 'Enregistrer',
    'cancel' => 'Annuler',
    'publish' => 'Publier',
    'confirm_delete' => 'Supprimer cette publication ?',
    'edit_post' => 'Modifier la publication',
    'more_actions' => 'Autres actions pour :title',
    'read_more' => 'Lire la suite',
    'show_less' => 'Réduire',
    'confirm_delete_body' => '« :title » sera retirée pour toutes les personnes qui peuvent la voir.',
    'form' => [
        'audience' => 'Destinataires',
        'audience_placeholder' => 'Choisissez qui la voit',
        'title' => 'Titre',
        'body' => 'Contenu',
        'email' => 'L’envoyer aussi par courriel',
    ],
    'error' => [
        'body_empty' => ':attribute doit contenir du texte.',
    ],
    // La ligne sous la copie courriel d’une publication (#983), dans la langue du lecteur.
    'mail' => [
        'link' => 'La lire dans les Nouvelles',
    ],
    'filter' => [
        'label' => 'Filtrer les publications',
        'everything' => 'Tout',
        'empty' => 'Aucune publication pour :audience pour le moment.',
    ],
    'paging' => [
        'label' => 'Pages',
        'newer' => 'Plus récentes',
        'older' => 'Plus anciennes',
    ],
    'pin' => [
        'pin_it' => 'L’épingler',
        'pin' => 'Épingler',
        'unpin' => 'Désépingler',
        'pinned' => 'Épinglée',
    ],
];
