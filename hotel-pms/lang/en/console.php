<?php

return [

    'channex' => [
        'host' => 'Channex API host',
        'staging' => 'staging',
        'api_key' => 'API key',
        'webhook_secret' => 'Webhook secret',
        'configured' => 'configured',
        'not_set' => 'not set (needed for booking webhooks later)',
        'key_missing' => 'No API key: add CHANNEX_API_KEY=… to .env (create a key in staging.channex.io under Organisation → API Keys), then run php artisan config:clear.',
        'not_staging' => 'This is not the Channex staging API. Use staging until Channex certification is passed.',
        'authenticated' => 'Authenticated. Properties visible to this key: :total',
        'id' => 'ID',
        'title' => 'Title',
        'currency' => 'Currency',
        'timezone' => 'Time zone',
        'property' => 'Property',
        'currency_mismatch' => 'The Channex property uses :channex but the hotel uses :hotel.',
        'timezone_mismatch' => 'The Channex property time zone is :channex but the hotel uses :hotel.',
    ],

];
