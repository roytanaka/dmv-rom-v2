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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // The ROM's Akaraisin donation page the Renewal's payment step links to (#941, ADR-0038 §9).
    // The page appends `amt=<fee>`; nothing comes back. The default is the Legacy app's link.
    'akaraisin' => [
        'url' => env('AKARAISIN_URL', 'https://rom.akaraisin.com/ui/dmv2/donations/start?it=1'),
    ],

    // The staging Feedback token (ADR-0041 §6): the seeder recreates it on the seeded
    // Support-operator from this secret, stored only as its hash, signed with `name`
    // (default: the Member's full name). Empty token seeds none.
    'feedback_mcp' => [
        'token' => env('FEEDBACK_MCP_TOKEN'),
        'name' => env('FEEDBACK_MCP_NAME'),
    ],

    // Anonymous page-view analytics (ADR-0045, #1271). Empty key turns PostHog off: no script
    // loads and nothing is sent. The project lives in PostHog's EU region.
    'posthog' => [
        'key' => env('POSTHOG_KEY'),
        'host' => env('POSTHOG_HOST', 'https://eu.i.posthog.com'),
    ],

];
