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
     * Absolute path of a stored file, or null when it is not on disk or lies outside the allowed storage folders. Absolute paths
     * (mobile uploads) and relative paths (web uploads from api-hris) must end up inside storage/ of this app or inside
     * HRIS_STORAGE_PATH.
     */
    public function resolve(string $file_path): ?string
    {
        $file_path = trim($file_path);
        if ($file_path === '' || str_contains($file_path, "\0")) {
            return null;
        }

        $roots = array_filter([
            realpath(storage_path()),
            realpath((string) env('HRIS_STORAGE_PATH', base_path('../api-hris/storage'))),
        ]);

        $candidates = str_starts_with($file_path, '/')
            ? [$file_path]
            : array_map(fn (string $root): string => $root.'/'.ltrim($file_path, '/'), $roots);

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if (! $real || ! is_file($real)) {
                continue;
            }
            foreach ($roots as $root) {
                if (str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
                    return $real;
                }
            }
        }

        return null;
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
