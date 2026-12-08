<?php

namespace App\Audit;

use Illuminate\Http\UploadedFile;

/**
 * Request body for the audit row, and the bulk count.
 * - Secrets (password, token, otp, pin, secret, key ...) become "********"; the value is never stored.
 * - Uploaded files and base64 strings become their name/size; long text is cut; lists keep 50 items + "… N lagi".
 * - The JSON is cut at config('audit.payload_max', 65535) bytes.
 */
class AuditPayload
{
    private const MAX_LIST = 50;
    private const MAX_STRING = 1000;
    private const MAX_DEPTH = 6;

    public static function encode(array $input): ?string
    {
        if ($input === []) return null;
        $json = json_encode(self::clean($input), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if (!is_string($json)) return null;
        $max = (int) config('audit.payload_max', 65535);

        return strlen($json) > $max ? mb_strcut($json, 0, $max - 20) . '… (dipotong)' : $json;
    }

    public static function clean(mixed $value, string $key = '', int $depth = 0): mixed
    {
        if ($key !== '' && self::isSecret($key)) return '********';
        if ($value instanceof UploadedFile) return self::fileLabel($value);
        if (is_array($value)) {
            if ($depth >= self::MAX_DEPTH) return '…';
            $isList = array_is_list($value);
            $out = [];
            $i = 0;
            foreach ($value as $k => $v) {
                if ($isList && $i >= self::MAX_LIST) {
                    $out[] = '… ' . (count($value) - self::MAX_LIST) . ' lagi';
                    break;
                }
                $out[$k] = self::clean($v, is_string($k) ? $k : '', $depth + 1);
                $i++;
            }

            return $out;
        }
        if (is_string($value) && strlen($value) > self::MAX_STRING) {
            if (self::isBase64($value)) return '[file base64 ~' . max(1, (int) round(strlen($value) * 0.75 / 1024)) . ' KB]';

            return mb_substr($value, 0, self::MAX_STRING) . '… (' . mb_strlen($value) . ' karakter)';
        }
        if (is_object($value)) return method_exists($value, '__toString') ? (string) $value : get_class($value);

        return $value;
    }

    /**
     * Number of records of a bulk request, or null for a single-record request:
     * a body that is itself a list, or a list under a bulk key (ids, data, items, rows ...) with 2+ items;
     * on a bulk/import/upload URL any list counts, even with 1 item.
     */
    public static function bulkTotal(array $input, string $uri): ?int
    {
        $counts = [];
        $bulkUri = preg_match('/(^|[_\-\/])(bulk|mass|batch|import)([_\-\/]|$)/i', $uri) === 1;

        if ($input !== [] && array_is_list($input)) $counts[] = count($input);
        foreach ((array) config('audit.bulk_keys', []) as $key) {
            if (isset($input[$key]) && is_array($input[$key]) && array_is_list($input[$key])) $counts[] = count($input[$key]);
        }
        if ($bulkUri) {
            foreach ($input as $value) {
                if (is_array($value) && $value !== [] && array_is_list($value) && !($value[0] instanceof UploadedFile)) $counts[] = count($value);
            }
        }
        if (!$counts) return null;
        $total = max($counts);

        return $total >= 2 || ($bulkUri && $total >= 1) ? $total : null;
    }

    public static function isSecret(string $key): bool
    {
        $key = strtolower($key);
        if (preg_match('/(password|passwd|secret|token|authorization|credential)/', $key)) return true;

        // short words only as a whole snake_case part, so kode_pinjaman or keyword stay visible
        return (bool) preg_match('/(^|_)(pass|pwd|otp|pin|salt|api_key|apikey|key)($|_)/', $key);
    }

    private static function isBase64(string $value): bool
    {
        if (preg_match('#^data:[\w/+.\-]+;base64,#', $value)) return true;

        return preg_match('#^[A-Za-z0-9+/\r\n]+={0,2}$#', substr($value, 0, 4000)) === 1;
    }

    private static function fileLabel(UploadedFile $file): string
    {
        $size = $file->getSize();

        return $file->getClientOriginalName() . ($size ? ' (' . max(1, (int) round($size / 1024)) . ' KB)' : '');
    }
}
