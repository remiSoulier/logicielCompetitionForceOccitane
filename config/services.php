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

    // Address of the server on the local network, for the QR codes of the
    // « Connecter un appareil » page. Set by the launcher (detected address)
    // or fixed in .env (address reserved on the router).
    'reseau_local' => [
        'adresse' => env('ADRESSE_RESEAU'),
    ],

    // Online ranking page (Vercel), fed by this Mac during the competition.
    'classement_en_ligne' => [
        'url' => env('CLASSEMENT_EN_LIGNE_URL'),
        'token' => env('CLASSEMENT_EN_LIGNE_TOKEN'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
