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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // api-users-new, owner of the access keys (see config/access.php). No trailing slash.
    'users_api' => [
        'url' => rtrim((string) env('USERS_API_URL'), '/'),
    ],

    // full-api: HRIS API v1 (employee names/emails and the masters), key of the portal (php artisan hris:api-client portal)
    'hris_api_v1' => [
        'url' => rtrim((string) env('HRIS_API_V1_URL'), '/'),
        'key' => (string) env('HRIS_API_V1_KEY', ''),
    ],

];
