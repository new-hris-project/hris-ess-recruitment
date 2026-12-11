<?php

/*
| Audit trail (app/Audit). One row per write request, saved after the response is sent; a failed save never changes
| the response. See docs/audit-trail.md.
|
| AUDIT_TRAIL=off in .env turns it off (default on; run php artisan config:clear when the config is cached).
*/

$auditOn = env('AUDIT_TRAIL', 'on');
$prefix = env('DB_PREFIX', '');

return [

    'enabled' => !($auditOn === false || in_array(strtolower(trim((string) $auditOn)), ['off', 'false', '0', 'no'], true)),

    // Name of this API in the log
    'api' => 'api-psikotes',

    // Application when the token does not tell (publik / sistem requests)
    'default_app' => 'psikotes',

    // Where the rows go: a copy of the default connection pointed at this schema (same server, user and password)
    // full-api: the audit trail lives in the access database (ACCESS_DB_DATABASE, hr_access_api) unless AUDIT_DB_DATABASE says otherwise
    'database' => env('AUDIT_DB_DATABASE', $prefix . env('ACCESS_DB_DATABASE', 'hr_access')),
    'table' => 'trn_audit_trail',
    // Another server for the audit table (default: the API's own DB host)
    'host' => env('AUDIT_DB_HOST'),

    'timezone' => 'Asia/Jakarta',

    // Largest payload JSON kept per row, in bytes
    'payload_max' => 65535,

    // Access map 'METHOD uri' => key, for modul and aksi (config file name, null = none)
    'access_routes' => null,

    // Token kinds this API accepts, checked in this order => fully qualified token table
    'tokens' => [
        // DB_CONNECTION holds the psikotes database name here (DB_DATABASE is the name of the connection)
        'peserta' => $prefix . env('DB_CONNECTION', 'psikotes') . '.mst_peserta',
    ],

    // Login routes: whose login it is comes from the request field
    'login' => [
        'POST login' => ['field' => 'email', 'type' => 'peserta', 'app' => 'psikotes'],
    ],

    // Unmatched URLs that are still logged (e.g. an endpoint the front end calls but the API does not have)
    'log_unmatched' => [],

    // Routes never logged, fnmatch patterns on 'METHOD uri'
    'except' => [],

    // Requests without a token on these uris (fnmatch) or with one of these headers are "sistem", others "publik"
    'system_routes' => [],
    'system_headers' => ['X-Internal-Key', 'X-Service-Token'],

    // Body fields whose list counts as the records of a bulk request
    'bulk_keys' => ['ids', 'id', 'data', 'items', 'rows', 'records', 'list', 'nik', 'niks', 'kode'],

    // Body fields read as the record when the route has no parameter
    'record_keys' => ['id', 'kode', 'nik', 'nomor', 'no'],

    // Names by hand when the URL and access key do not give a good one: 'POST uri' => ['modul' => ..., 'aksi' => ...]
    'labels' => [],
];
