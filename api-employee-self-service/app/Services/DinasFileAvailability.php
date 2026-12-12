<?php

namespace App\Services;

// Where a stored booking / ticket path really is on disk. One rule for the detail (`available`) and the file endpoint, so the
// detail never says a file is there that the endpoint cannot open. ESS only: api-hris has its own storage layout.
class DinasFileAvailability
{
    private const MIME_BY_EXTENSION = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
    ];

    /**
     * Absolute path of a stored file, or null when it is not on disk or lies outside the upload folders of .env
     * (FILE_STORAGE_PATH, HRIS_STORAGE_PATH). Old rows with an absolute path from another machine are found by the part after
     * "/storage/".
     */
    public function resolve(string $file_path): ?string
    {
        // FILE_STORAGE_PATH of this API, then HRIS_STORAGE_PATH (booking / ticket files uploaded in HRIS): App\Support\FileStorage
        return \App\Support\FileStorage::resolve($file_path);
    }

    public function exists(string $file_path): bool
    {
        return $this->resolve($file_path) !== null;
    }

    // Type from the extension only, so the detail does not read every file. The file endpoint still sends the real type.
    public function mime_type(string $name): string
    {
        return self::MIME_BY_EXTENSION[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    }
}
