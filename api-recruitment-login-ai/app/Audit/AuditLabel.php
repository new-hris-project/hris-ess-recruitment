<?php

namespace App\Audit;

use Throwable;

/**
 * Module (modul) and action (aksi) of a request, without any per-route setup:
 * 1. the access key of the route in the API's access map (config('audit.access_routes'), e.g. config/access_routes.php):
 *    hris_web.payroll_setup.trn_ptkp_diary.approve -> modul trn_ptkp_diary, aksi approve
 * 2. else the URL: PATCH approve_trn_ptkp_diary_bulk -> modul trn_ptkp_diary, aksi approve;
 *    POST talent-requests/{kode}/od-verify -> modul talent-requests, aksi verify
 * 3. else the HTTP method: POST create, PUT/PATCH update, DELETE delete.
 * config('audit.labels') can name a route by hand: 'POST cron/run' => ['modul' => 'cron', 'aksi' => 'run'].
 */
class AuditLabel
{
    /** URL word => aksi. The first match wins, so longer/more specific words come first. */
    private const VERBS = [
        'unposting' => 'unposting', 'unpost' => 'unposting', 'ungenerate' => 'ungenerate',
        'posting' => 'posting', 'post' => 'posting', 'generate' => 'generate',
        'approved' => 'approve', 'approve' => 'approve', 'rejected' => 'reject', 'reject' => 'reject',
        'cancelled' => 'cancel', 'canceled' => 'cancel', 'cancel' => 'cancel',
        'login' => 'login', 'logout' => 'logout',
        'export' => 'export', 'download' => 'download', 'import' => 'import', 'upload' => 'upload',
        'verify' => 'verify', 'submit' => 'submit', 'revise' => 'revise', 'review' => 'review',
        'reset' => 'reset', 'restore' => 'restore', 'release' => 'release', 'assign' => 'assign',
        'confirm' => 'confirm', 'reschedule' => 'reschedule', 'refund' => 'refund', 'finish' => 'finish',
        'close' => 'close', 'book' => 'book', 'issue' => 'issue', 'send' => 'send', 'process' => 'process',
        'delete' => 'delete', 'destroy' => 'delete', 'remove' => 'delete',
        'update' => 'update', 'edit' => 'update', 'change' => 'update',
        'create' => 'create', 'store' => 'create', 'insert' => 'create', 'add' => 'create', 'new' => 'create',
        'save' => 'save',
    ];

    private const ACTION_ALIASES = ['edit' => 'update', 'store' => 'create', 'destroy' => 'delete', 'approved' => 'approve'];

    private const LABELS = [
        'create' => 'Insert', 'update' => 'Update', 'delete' => 'Delete', 'save' => 'Save', 'approve' => 'Approve',
        'reject' => 'Reject', 'cancel' => 'Cancel', 'posting' => 'Posting', 'unposting' => 'Unposting',
        'generate' => 'Generate', 'ungenerate' => 'Ungenerate', 'login' => 'Login', 'logout' => 'Logout',
        'export' => 'Export', 'download' => 'Download', 'import' => 'Import', 'upload' => 'Upload',
    ];

    /** The route's first access key, or null (no access map, route not in it, null/false entry). */
    public static function accessKey(string $routeName): ?string
    {
        $file = config('audit.access_routes');
        if (!$file) return null;
        try {
            $map = config($file);
        } catch (Throwable) {
            return null;
        }
        if (!is_array($map) || !array_key_exists($routeName, $map)) return null;
        $value = $map[$routeName];
        if (is_array($value)) $value = $value[0] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function looksLikeExport(string $uri, ?string $accessKey): bool
    {
        $action = $accessKey ? self::keyParts($accessKey)['action'] : null;
        if (in_array($action, ['export', 'download'], true)) return true;

        return preg_match('/(^|[_\-\/])(export|download)([_\-\/]|$)/i', $uri) === 1;
    }

    public static function modul(string $uri, ?string $accessKey, bool $login = false): string
    {
        $manual = self::manual($uri, 'modul');
        if ($manual) return $manual;
        if ($login) return 'login';
        if ($accessKey && ($feature = self::keyParts($accessKey)['feature'])) return $feature;

        $segments = array_values(array_filter(explode('/', $uri), fn($s) => $s !== '' && $s[0] !== '{'));
        $first = $segments[0] ?? $uri;
        // drop a leading verb and a trailing _bulk: approve_trn_ptkp_diary_bulk -> trn_ptkp_diary
        $words = preg_split('/[_\-]/', $first);
        if (count($words) > 1 && isset(self::VERBS[strtolower($words[0])])) array_shift($words);
        if (count($words) > 1 && in_array(strtolower(end($words)), ['bulk', 'mass', 'batch'], true)) array_pop($words);
        $sep = str_contains($first, '_') ? '_' : '-';

        return implode($sep, $words) ?: $first;
    }

    public static function aksi(string $method, string $uri, ?string $accessKey): string
    {
        $manual = self::manual($method . ' ' . $uri, 'aksi');
        if ($manual) return $manual;

        if ($accessKey && ($action = self::keyParts($accessKey)['action']) && $action !== 'view') {
            return self::ACTION_ALIASES[$action] ?? $action;
        }

        $segments = array_values(array_filter(explode('/', $uri), fn($s) => $s !== '' && $s[0] !== '{'));
        // the last segment first (talent-requests/{kode}/od-verify), then the first (approve_trn_ptkp_diary_bulk)
        foreach (array_unique([end($segments) ?: '', $segments[0] ?? '']) as $segment) {
            foreach (preg_split('/[_\-]/', strtolower($segment)) as $word) {
                if (isset(self::VERBS[$word])) return self::VERBS[$word];
            }
        }

        return match ($method) {
            'POST' => 'create',
            'PUT', 'PATCH' => 'update',
            'DELETE' => 'delete',
            'GET' => 'export',
            default => strtolower($method),
        };
    }

    public static function aksiLabel(string $aksi): string
    {
        return self::LABELS[$aksi] ?? ucfirst(str_replace(['_', '-'], ' ', $aksi));
    }

    /** hris_web.payroll_setup.trn_ptkp_diary.approve -> feature trn_ptkp_diary, action approve. */
    public static function keyParts(string $key): array
    {
        $parts = explode('.', $key);
        $count = count($parts);

        return [
            'feature' => $count >= 3 ? $parts[$count - 2] : null,
            'action' => $count >= 2 ? $parts[$count - 1] : null,
        ];
    }

    private static function manual(string $routeOrUri, string $field): ?string
    {
        $labels = (array) config('audit.labels', []);
        foreach ($labels as $route => $label) {
            if (!is_array($label) || empty($label[$field])) continue;
            // 'POST cron/run' or just 'cron/run'
            $uri = str_contains($route, ' ') ? substr($route, strpos($route, ' ') + 1) : $route;
            if ($route === $routeOrUri || $uri === $routeOrUri) return (string) $label[$field];
        }

        return null;
    }
}
