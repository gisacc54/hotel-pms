<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | Channex channel manager (IR-1.x … IR-4.x). Staging until certification; the API key is
    | sent in the `user-api-key` header and must never reach the browser or the logs.
    | hotels.channex_property_id is the property of record; CHANNEX_PROPERTY_ID is only a
    | fallback for the `channex:ping` diagnostic.
    */
    'channex' => [
        'api_url' => env('CHANNEX_API_URL', 'https://staging.channex.io/api/v1'),
        'api_key' => env('CHANNEX_API_KEY'),
        'webhook_secret' => env('CHANNEX_WEBHOOK_SECRET'),
        'property_id' => env('CHANNEX_PROPERTY_ID'),
        'timeout' => (int) env('CHANNEX_TIMEOUT', 15),
        'connect_timeout' => (int) env('CHANNEX_CONNECT_TIMEOUT', 5),
    ],

];
