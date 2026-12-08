<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    // « Continuer avec Google » (inscription / connexion). Bouton masqué tant
    // que l'identifiant est vide (secrets GitHub GOOGLE_CLIENT_ID / _SECRET).
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('APP_URL', 'https://swapiles.com') . '/auth/google/retour',
    ],

    // « Continuer avec Facebook » (appli Meta, secrets FACEBOOK_CLIENT_ID / _SECRET).
    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('APP_URL', 'https://swapiles.com') . '/auth/facebook/retour',
    ],

    // « Continuer avec Apple » (site). Identifiant de services (ex. com.swapiles.web),
    // équipe, et clé « Sign in with Apple » (.p8 déposée par le déploiement).
    'apple' => [
        'client_id' => env('APPLE_SIGNIN_CLIENT_ID'),
        'team_id' => env('APPLE_SIGNIN_TEAM_ID', env('APNS_TEAM_ID')),
        'key_id' => env('APPLE_SIGNIN_KEY_ID'),
        'key_path' => env('APPLE_SIGNIN_KEY_PATH', storage_path('app/apple/signin-key.p8')),
        'redirect' => env('APP_URL', 'https://swapiles.com') . '/auth/apple/retour',
        // Connexion intégrée à l'iPhone : le jeton est destiné à l'appli elle-même.
        'bundle_id' => env('APPLE_BUNDLE_ID', 'com.swapiles.app'),
    ],

    // Intégration Shopify des vendeurs pros (Admin GraphQL API ; app du Dev
    // Dashboard par boutique, jeton obtenu par « client credentials grant »).
    'shopify' => [
        'api_version' => env('SHOPIFY_API_VERSION', '2026-10'),
        'timeout' => 8,
        // Vérification du stock au moment de l'achat : rapide, et jamais bloquante.
        'timeout_achat' => 2,
        'cache_dispo_secondes' => 30,
        // Pause de base entre deux essais (429 / 5xx / THROTTLED), doublée à chaque essai.
        'pause_ms' => 1000,
        'essais' => 3,
        'produits_par_page' => 5,
        'variantes_par_produit' => 100,
        'photos_max' => 8,
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
