<?php

// Chrome d'authentification (fr-CA), registre institutionnel du ROM. Les trois
// premières clés sont les messages-cadres de Laravel (échec de connexion, mauvais
// mot de passe, limitation) — elles DOIVENT rester. Le tableau `login` reprend la
// maquette de connexion fractionnée du ROM (#157), miroir clé pour clé de
// lang/en/auth.php. Le nom du département reste en ANGLAIS dans les deux langues,
// conformément à institutional.php (PRD #104).
return [

    // Messages-cadres de Laravel — ne pas retirer ni renommer.
    'failed' => 'Ces identifiants ne correspondent pas à nos dossiers.',
    'password' => 'Le mot de passe fourni est incorrect.',
    'throttle' => 'Trop de tentatives de connexion. Veuillez réessayer dans :seconds secondes.',

    // Écran de connexion fractionné du ROM.
    'login' => [
        'heading' => 'Connexion',
        'welcome' => 'Bon retour au Department of Museum Volunteers.',

        'email' => 'Courriel',
        'password' => 'Mot de passe',
        'forgot' => 'Mot de passe oublié?',
        'remember' => 'Se souvenir de moi',
        'submit' => 'Connexion',

        // Affiché quand une session expirée renvoie le membre à la connexion.
        'session_expired' => 'Votre session a expiré. Reconnectez-vous pour continuer.',

        // Noms accessibles pour la bascule afficher/masquer le mot de passe.
        'show_password' => 'Afficher le mot de passe',
        'hide_password' => 'Masquer le mot de passe',

        // Pied de page de la réception. `help_before` contient le numéro (texte
        // simple, :phone) et précède le lien mailto ; `help_email` est le texte
        // du lien ; le point final est rendu après le lien dans le gabarit.
        'help_before' => 'Nouveau au sein du Department of Museum Volunteers ou vous éprouvez des difficultés à vous connecter? Composez le :phone pour joindre la réception du DMV ou',
        'help_email' => 'écrivez au bureau',

        // Légendes de la photo sur le dégradé.
        'photo_location' => 'Royal Ontario Museum · Toronto',
        'photo_credit' => 'Photo : Narciso Arellano / Unsplash',
    ],

    // L'indication en direct sous un nouveau mot de passe : Définir le mot de passe,
    // réinitialisation et Paramètres (#1277, ADR-0035 §7). :min vient de la règle du serveur.
    'password_length' => [
        'empty' => 'Au moins :min caractères.',
        'count' => ':count caractères sur :min',
        'enough' => 'Assez long',
    ],

    // Définir le mot de passe (#1177, ADR-0035 §7) : la seule page qu'un membre voit après la
    // première connexion, jusqu'à ce qu'il enregistre un mot de passe v2.
    'set_password' => [
        'title' => 'Définir le mot de passe',
        'heading' => 'Bienvenue, :name',
        'intro' => 'Choisissez un nouveau mot de passe. Désormais, vous vous connecterez avec lui au lieu de votre numéro de membre.',
        'password' => 'Nouveau mot de passe',
        'confirm' => 'Confirmez le nouveau mot de passe',
        'submit' => 'Enregistrer le mot de passe',
        'sign_out' => 'Se déconnecter',
        'errors' => [
            'required' => 'Entrez un nouveau mot de passe.',
            'confirmed' => 'Les deux mots de passe ne correspondent pas.',
            'min' => 'Votre mot de passe doit comporter au moins :min caractères.',
        ],
    ],

    // Refus sur Connexion, Mot de passe oublié et Réinitialisation (#1284).
    'errors' => [
        'email_required' => 'Entrez votre adresse courriel.',
        'email_invalid' => 'Entrez une adresse courriel valide.',
        'password_required' => 'Entrez votre mot de passe.',
    ],

    // Mot de passe oublié (#1284).
    'forgot_password' => [
        'title' => 'Mot de passe oublié',
        'description' => 'Entrez votre courriel pour recevoir un lien de réinitialisation du mot de passe',
        'email' => 'Adresse courriel',
        'submit' => 'Envoyer le lien de réinitialisation',
        // « Ou retournez à la » puis le lien vers Connexion.
        'return_before' => 'Ou retournez à la',
        'return_link' => 'connexion',
        // La même réponse que le compte existe ou non : le formulaire ne révèle rien.
        'sent' => 'Un lien de réinitialisation sera envoyé si le compte existe.',
    ],

    // Réinitialiser le mot de passe (#1284) : la page qu'ouvre un lien de réinitialisation.
    'reset_password' => [
        'title' => 'Réinitialiser le mot de passe',
        'description' => 'Veuillez entrer votre nouveau mot de passe ci-dessous',
        'email' => 'Courriel',
        'password' => 'Mot de passe',
        'confirm' => 'Confirmez le mot de passe',
        'submit' => 'Réinitialiser le mot de passe',
    ],
];
