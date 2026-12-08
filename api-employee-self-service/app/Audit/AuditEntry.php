<?php

namespace App\Audit;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Throwable;

/**
 * Builds the audit row for one request.
 *
 * Audited: POST/PUT/PATCH/DELETE on a matched route, a GET that returns a file or is an export, and the login
 * routes in config('audit.login'). Not audited: other GETs, OPTIONS/HEAD, unmatched URLs (except
 * config('audit.log_unmatched')) and the routes in config('audit.except').
 */
class AuditEntry
{
    private string $method;
    private string $uri;
    private string $routeName;
    private ?array $login;
    private ?string $accessKey;
    private bool $isExport;

    public function __construct(private Request $request, private AuditResponse $response)
    {
        $this->method = strtoupper($request->getMethod());
        $route = $request->route();
        $uri = $route && is_object($route) ? $route->uri() : $request->path();
        $this->uri = ltrim((string) preg_replace('#^/?api/#', '', '/' . ltrim((string) $uri, '/')), '/');
        $this->routeName = $this->method . ' ' . $this->uri;
        $login = ((array) config('audit.login', []))[$this->routeName] ?? null;
        $this->login = is_array($login) ? $login : null;
        $this->accessKey = AuditLabel::accessKey($this->routeName);
        $this->isExport = $response->isFile() || AuditLabel::looksLikeExport($this->uri, $this->accessKey);
    }

    /** Cheap check, no database: is this request audited at all. */
    public function isAudited(): bool
    {
        if (in_array($this->method, ['OPTIONS', 'HEAD'], true)) return false;
        if (!$this->request->route() && !in_array($this->routeName, (array) config('audit.log_unmatched', []), true)) return false;
        foreach ((array) config('audit.except', []) as $pattern) {
            if (fnmatch($pattern, $this->routeName)) return false;
        }
        if ($this->method === 'GET' && !$this->isExport && !$this->login) return false;

        return true;
    }

    public function build(): ?array
    {
        if (!$this->isAudited()) return null;

        $status = $this->response->status;
        $json = $this->response->json();
        $success = $status < 400 && (!is_array($json) || ($json['success'] ?? true) !== false);
        $message = $this->message($json, $success);

        $input = $this->input();
        $actor = AuditActor::resolve($this->request, $status, $this->login, $input);

        $aksi = $this->login ? 'login'
            : ($this->isExport && $this->method === 'GET' ? 'export' : AuditLabel::aksi($this->method, $this->uri, $this->accessKey));
        $modul = AuditLabel::modul($this->uri, $this->accessKey, (bool) $this->login);
        $total = AuditPayload::bulkTotal($input, $this->uri);
        $record = $this->recordId($input);
        $target = AuditTarget::resolve($this->request, $input);

        return [
            'created_at' => Carbon::now(config('audit.timezone', 'Asia/Jakarta'))->format('Y-m-d H:i:s.v'),
            'api' => self::cut((string) config('audit.api', config('app.name')), 50),
            'app' => self::cut($actor['app'] ?? config('audit.default_app'), 30),
            'actor_type' => $actor['type'],
            'actor_id' => self::cut($actor['id'] ?? null, 150),
            'actor_name' => self::cut($actor['name'] ?? null, 150),
            'method' => $this->method,
            'route' => self::cut($this->routeName, 255),
            'path' => self::cut('/' . ltrim($this->request->path(), '/'), 500),
            'modul' => self::cut($modul, 100),
            'aksi' => self::cut($aksi, 50),
            'access_key' => self::cut($this->accessKey, 150),
            'record_id' => self::cut($record, 255),
            'target_nik' => $target['first'],
            'target_niks' => count($target['all']) > 1 ? json_encode($target['all']) : null,
            'is_bulk' => $total !== null ? 1 : 0,
            'total' => $total,
            'keterangan' => self::cut($this->keterangan($aksi, $total, $record, $success, $message, $actor), 500),
            'http_status' => $status,
            'success' => $success ? 1 : 0,
            'message' => self::cut($message, 500),
            'ip' => self::cut($this->request->ip(), 45),
            'user_agent' => self::cut($this->request->userAgent(), 500),
            'payload' => AuditPayload::encode($input),
            'duration_ms' => $this->durationMs(),
        ];
    }

    private function message(?array $json, bool $success): ?string
    {
        $message = is_array($json) ? ($json['message'] ?? null) : null;
        if (is_array($message)) $message = json_encode($message, JSON_UNESCAPED_UNICODE);
        if (!$success && ($message === null || $message === '')) $message = 'HTTP ' . $this->response->status;

        return $message === null ? null : (string) $message;
    }

    /** Request input with uploaded files, as the controller saw it. */
    private function input(): array
    {
        try {
            $all = $this->request->all();
        } catch (Throwable) {
            $all = [];
        }

        return is_array($all) ? $all : [];
    }

    /** Route parameters (id, kode, nik ...), else the first id-like field of the body. */
    private function recordId(array $input): ?string
    {
        $parts = [];
        $route = $this->request->route();
        if ($route && is_object($route)) {
            foreach ($route->parameters() as $name => $value) {
                if (is_scalar($value)) $parts[] = "$name $value";
            }
        }
        if ($parts) return implode(', ', $parts);

        foreach ((array) config('audit.record_keys', []) as $key) {
            if (isset($input[$key]) && is_scalar($input[$key]) && $input[$key] !== '') return "$key " . $input[$key];
        }

        return null;
    }

    private function keterangan(string $aksi, ?int $total, ?string $record, bool $success, ?string $message, array $actor): string
    {
        $label = AuditLabel::aksiLabel($aksi);

        if ($this->login) {
            if ($success) return 'Login berhasil';
            if (($actor['id'] ?? null) === null) return 'Login gagal: ' . ($this->login['field'] ?? 'user') . ' tidak diisi';

            return 'Login gagal: ' . ($message ?? 'HTTP ' . $this->response->status);
        }
        if ($total !== null) return "$label $total data";
        if ($this->response->isFile()) {
            $name = $this->response->fileName();

            return $name ? "$label $name" : $label;
        }
        $text = $record ? "$label $record" : $label;
        if (!empty($actor['note'])) $text .= ' (' . $actor['note'] . ')';

        return $text;
    }

    private function durationMs(): ?int
    {
        $start = $this->request->attributes->get('audit_started_at') ?? (defined('LARAVEL_START') ? LARAVEL_START : null);

        return is_numeric($start) ? (int) round((microtime(true) - (float) $start) * 1000) : null;
    }

    public static function cut(mixed $value, int $length): ?string
    {
        if ($value === null) return null;
        $value = (string) $value;

        return mb_strlen($value) > $length ? mb_substr($value, 0, $length - 1) . '…' : $value;
    }
}
