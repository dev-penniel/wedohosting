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

    'whm' => [
        // Global fallback for TLS verification. Each server can override this
        // from the admin UI for self-signed WHM certificates.
        'verify_ssl' => env('WHM_VERIFY_SSL', true),
        'timeout' => (int) env('WHM_TIMEOUT', 30),
        'connect_timeout' => (int) env('WHM_CONNECT_TIMEOUT', 10),
    ],

    'domain_registrar' => [
        // Read-only availability checks favour reliability over speed: wait
        // patiently for the registrar and retry temporary failures.
        'availability_timeout' => (int) env('DOMAIN_AVAILABILITY_TIMEOUT', 45),
        'availability_connect_timeout' => (int) env('DOMAIN_AVAILABILITY_CONNECT_TIMEOUT', 15),
        'availability_attempts' => (int) env('DOMAIN_AVAILABILITY_ATTEMPTS', 3),
    ],

];
