<?php

// Upload folder from .env only (no folder of another project is guessed):
// - FILE_STORAGE_PATH: this API's files (empty = storage/ of this app)
// - HRIS_STORAGE_PATH: old layout only (photos kept in api-hris's shared storage); used when FILE_STORAGE_PATH is empty
$root = rtrim((string) env('FILE_STORAGE_PATH', ''), '/');
$old = rtrim((string) env('HRIS_STORAGE_PATH', ''), '/');

return [
    // root of this API's uploads (camera photos saved before the attempts: saveImage/)
    'file_root' => $root !== '' ? $root : storage_path(),
    // the camera photos taken during the tests, per attempt: psikotes_foto/{attempt}/{TEST}/. The folder is made when missing.
    'photo_path' => ($root !== '' ? $root : ($old !== '' ? $old : storage_path())) . '/psikotes_foto',
];
