<?php

// Upload folders from .env only (no folder of another project is guessed):
// - FILE_STORAGE_PATH: this API's candidate files, one sub-folder per disk below (empty = storage/ of this app)
// - HRIS_STORAGE_PATH: old layout only (cv / candidate_process / technical test results kept in api-hris's shared storage under
//   their old folder names); used when FILE_STORAGE_PATH is empty
$fileRoot = rtrim((string) env('FILE_STORAGE_PATH', ''), '/');
$oldRoot = rtrim((string) env('HRIS_STORAGE_PATH', ''), '/');
$fileDir = fn (string $own, ?string $old = null): string => $fileRoot !== ''
    ? "$fileRoot/$own"
    : ($old !== null && $oldRoot !== '' ? "$oldRoot/$old" : storage_path($own));

return [

    // root of this API's uploads (App\Http\Controllers\BaseController upload helpers)
    'file_root' => $fileRoot !== '' ? $fileRoot : storage_path(),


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

        // candidates' CVs; private, served only through the bearer-token download endpoints (folder: see $fileDir above)
        'cv' => [
            'driver' => 'local',
            'root' => $fileDir('cv', 'candidate_cv'),
            'throw' => false,
        ],

        // every file the candidate attaches in the web portal (CV, documents, pay slips, signed offering letter, test answers), in
        // candidate_process/<jenis>/<YYYY>/<MM>/<kode>_<time>.<ext>
        // (App\Support\CandidateFiles)
        'candidate_process' => [
            'driver' => 'local',
            'root' => $fileDir('candidate_process', 'candidate_process'),
            'throw' => false,
        ],

        // technical test results uploaded by HR, one folder per candidate (technical_test/{kode_candidate}/...)
        'technical_test_result' => [
            'driver' => 'local',
            'root' => $fileDir('technical_test_result', 'technical_test'),
            'throw' => false,
        ],

        // technical test briefs (PDF/ZIP, from HR) and answers (ZIP, from the candidate); private,
        // served only through the download endpoints
        'technical_test' => [
            'driver' => 'local',
            'root' => $fileDir('technical_test'),
            'throw' => false,
        ],

        // MCU reports (PDF, from the clinic via HR); private, served only through the download endpoint
        'mcu' => [
            'driver' => 'local',
            'root' => $fileDir('mcu'),
            'throw' => false,
        ],

        // candidates' personal documents (KTP, KK, ...; PDF/JPG/PNG); private, served only through the download
        // endpoints
        'document_administration' => [
            'driver' => 'local',
            'root' => $fileDir('document_administration'),
            'throw' => false,
        ],

        // offering: the candidate's pay slips and signed letters, and HR's offer letters; private, served only
        // through the download endpoints
        'offering' => [
            'driver' => 'local',
            'root' => $fileDir('offering'),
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
