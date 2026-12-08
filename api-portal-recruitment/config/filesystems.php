<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been set up for each driver as an example of the required values.
    |
    | Supported Drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
            'throw' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
        ],

        // candidates' CVs; private, served only through the bearer-token download endpoints. Kept in api-hris's shared storage
        // (candidate_cv), like the attachments of api-employee-self-service: HRIS_STORAGE_PATH, else ../api-hris/storage next to
        // this project; storage/cv when neither exists (local machines without api-hris)
        'cv' => [
            'driver' => 'local',
            'root' => env('HRIS_STORAGE_PATH')
                ? rtrim(env('HRIS_STORAGE_PATH'), '/') . '/candidate_cv'
                : (is_dir(base_path('../api-hris/storage')) ? base_path('../api-hris/storage/candidate_cv') : storage_path('cv')),
            'throw' => false,
        ],

        // every file the candidate attaches in the web portal (CV, documents, pay slips, signed offering letter, test answers), in
        // api-hris's storage like api-employee-self-service: candidate_process/<jenis>/<YYYY>/<MM>/<kode>_<time>.<ext>
        // (App\Support\CandidateFiles)
        'candidate_process' => [
            'driver' => 'local',
            'root' => env('HRIS_STORAGE_PATH')
                ? rtrim(env('HRIS_STORAGE_PATH'), '/') . '/candidate_process'
                : (is_dir(base_path('../api-hris/storage')) ? base_path('../api-hris/storage/candidate_process') : storage_path('candidate_process')),
            'throw' => false,
        ],

        // technical test results uploaded by HR, one folder per candidate (technical_test/{kode_candidate}/...): in api-hris's
        // storage like the CVs, so the files sit on the server next to the other HRIS files
        'technical_test_result' => [
            'driver' => 'local',
            'root' => env('HRIS_STORAGE_PATH')
                ? rtrim(env('HRIS_STORAGE_PATH'), '/') . '/technical_test'
                : (is_dir(base_path('../api-hris/storage')) ? base_path('../api-hris/storage/technical_test') : storage_path('technical_test_result')),
            'throw' => false,
        ],

        // technical test briefs (PDF/ZIP, from HR) and answers (ZIP, from the candidate); private,
        // served only through the download endpoints
        'technical_test' => [
            'driver' => 'local',
            'root' => storage_path('technical_test'),
            'throw' => false,
        ],

        // MCU reports (PDF, from the clinic via HR); private, served only through the download endpoint
        'mcu' => [
            'driver' => 'local',
            'root' => storage_path('mcu'),
            'throw' => false,
        ],

        // candidates' personal documents (KTP, KK, ...; PDF/JPG/PNG); private, served only through the download
        // endpoints
        'document_administration' => [
            'driver' => 'local',
            'root' => storage_path('document_administration'),
            'throw' => false,
        ],

        // offering: the candidate's pay slips and signed letters, and HR's offer letters; private, served only
        // through the download endpoints
        'offering' => [
            'driver' => 'local',
            'root' => storage_path('offering'),
            'throw' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
