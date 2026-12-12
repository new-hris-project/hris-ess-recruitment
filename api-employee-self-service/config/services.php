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

    // api-users-new, owner of the access keys (see docs/access-check.md). No trailing slash.
    // api-portal-recruitment: MSS Candidate Approval is forwarded to its /internal/* routes, and it sends its MSS notifications to
    // POST /internal/notification here; both sides use the same INTERNAL_API_KEY (header X-Internal-Key). Empty = off.
    'portal_recruitment' => [
        'url' => rtrim((string) env('PORTAL_RECRUITMENT_URL'), '/'),
        'internal_key' => (string) env('INTERNAL_API_KEY', ''),
    ],

    // HRIS 3200: exit clearance and exit interview (ExitClearanceController), e.g. http://127.0.0.1:3200/hris-ess. Empty = off.
    // The caller's ess_mobile token is forwarded; HRIS needs HRIS_BRIDGE=on with the api-users-new database and key.
    'hris_ess' => [
        'url' => rtrim((string) env('HRIS_ESS_URL'), '/'),
        // Same value as HRIS_ESS_SERVICE_KEY of HRIS: GET {url}/role-holders, who gets the OM emails (no user logged in needed)
        'service_key' => (string) env('HRIS_ESS_SERVICE_KEY', ''),
    ],

    // full-api, option 2: HRIS API v1 (employees, masters, org), key of api-ess, asked at the time of each request
    // (app/Hris/HrisLive); no copy, no cache; api-ess never reads the old hr_master / hr_transaksi / payroll databases.
    'hris_api_v1' => [
        'url' => rtrim((string) env('HRIS_API_V1_URL'), '/'),
        'key' => (string) env('HRIS_API_V1_KEY', ''),
        // secret of php artisan hris:api-webhook api-ess in HRIS; empty = POST /api/hris/webhook answers 404
        'webhook_secret' => (string) env('HRIS_WEBHOOK_SECRET', ''),
    ],

    // Secret for the /cron routes (header X-Cron-Secret). Empty = the routes answer 404.
    'cron' => [
        'secret' => (string) env('CRON_SECRET', ''),
    ],

    'users_api' => [
        'url' => rtrim((string) env('USERS_API_URL'), '/'),
        // Same value as ACCESS_SERVICE_TOKEN of api-users-new: GET /api/access/holders (who gets the OM emails)
        'service_token' => (string) env('ACCESS_SERVICE_TOKEN', ''),
    ],

];
