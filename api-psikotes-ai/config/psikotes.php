<?php

return [
    // the camera photos taken during the tests, per attempt: psikotes_foto/ in api-hris's shared storage (HRIS_STORAGE_PATH, else
    // ../api-hris/storage next to this project), where api-portal-recruitment reads them; storage/psikotes_foto when neither
    // exists (a local machine without api-hris). The folder is made when missing.
    'photo_path' => env('HRIS_STORAGE_PATH')
        ? rtrim(env('HRIS_STORAGE_PATH'), '/') . '/psikotes_foto'
        : (is_dir(base_path('../api-hris/storage')) ? base_path('../api-hris/storage/psikotes_foto') : storage_path('psikotes_foto')),
];
