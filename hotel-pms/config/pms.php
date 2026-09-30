<?php

return [

    /*
    |--------------------------------------------------------------------------
    | First-run seeding
    |--------------------------------------------------------------------------
    |
    | The hotel and first admin created by `php artisan db:seed`. Everything here is
    | editable afterwards in Hotel settings / Staff users. An empty admin password is
    | generated and printed once by the seeder.
    |
    */

    'default_hotel' => [
        'name' => env('PMS_HOTEL_NAME', 'My Hotel'),
        'timezone' => env('PMS_HOTEL_TIMEZONE', 'Africa/Dar_es_Salaam'),
        'currency' => env('PMS_HOTEL_CURRENCY', 'TZS'),
        'locale' => env('PMS_HOTEL_LOCALE', 'en-GB'),
    ],

    'admin' => [
        'name' => env('PMS_ADMIN_NAME', 'Administrator'),
        'email' => env('PMS_ADMIN_EMAIL'),
        'password' => env('PMS_ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Currencies
    |--------------------------------------------------------------------------
    |
    | ISO 4217 codes a hotel may use as its main currency. Only currencies with at most
    | two minor units are listed, so money columns stay numeric(15,2) (CLAUDE.md rule 3).
    |
    */

    'currencies' => [
        'TZS', 'USD', 'EUR', 'GBP', 'KES', 'UGX', 'RWF', 'BIF', 'ZAR', 'ZMW', 'MWK', 'MZN',
        'ETB', 'NGN', 'GHS', 'EGP', 'MAD', 'AED', 'INR', 'CNY', 'JPY', 'CHF', 'CAD', 'AUD',
    ],

    /*
    |--------------------------------------------------------------------------
    | Formatting locales
    |--------------------------------------------------------------------------
    |
    | BCP 47 locales for formatting dates, numbers and money (NFR-15). The interface
    | language itself stays English in version 1.
    |
    */

    'format_locales' => ['en-GB', 'en-US', 'en-TZ', 'en-KE', 'en-UG', 'en-RW', 'en-ZA'],

    /*
    |--------------------------------------------------------------------------
    | Session timeout (FR-1.6)
    |--------------------------------------------------------------------------
    |
    | Each hotel sets its own idle timeout in minutes. SESSION_LIFETIME is the upper bound.
    |
    */

    'session_timeout' => [
        'default' => 30,
        'min' => 5,
    ],

];
