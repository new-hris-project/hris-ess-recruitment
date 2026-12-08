<?php

namespace App\Audit;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Who made the request, worked out by the audit itself (nothing to add in a new endpoint or middleware):
 * 1. login routes (config('audit.login')): the NIK / email typed in the request
 * 2. the bearer token, checked like the API's own middleware does, for the token kinds in config('audit.tokens'):
 *    employee  personal_access_token (hr_master), "id|Crypt(token)"   -> karyawan (NIK), app = token name (hris_web, ess_mobile)
 *    candidate trn_candidate_personal_access_token, "id|plain" sha256 -> kandidat (email), app web_career
 *    peserta   psikotes mst_peserta, token equals the whole bearer     -> peserta (email), app psikotes
 * 3. what the API's middleware left on the request (attribute nik / token_app_name / candidate_token, route
 *    parameter portal): covers a token that the request itself deleted
 * 4. no token: sistem (config('audit.system_routes') or an internal-key header), else publik;
 *    a token nobody recognised: token_tidak_valid when the API answered 401, else tidak_diketahui.
 *
 * Returns ['type', 'id', 'name', 'app', 'note'].
 */
class AuditActor
{
    public static function resolve(Request $request, int $status, ?array $login, array $input): array
    {
        if ($login) return self::fromLogin($login, $input);

        $bearer = (string) $request->bearerToken();
        if ($bearer !== '') {
            foreach ((array) config('audit.tokens', []) as $kind => $table) {
                try {
                    $actor = match ($kind) {
                        'employee' => self::employee($bearer, $table),
                        'candidate' => self::candidate($bearer, $table),
                        'peserta' => self::peserta($bearer, $table),
                        default => null,
                    };
                } catch (Throwable) {
                    $actor = null;
                }
                if ($actor) return $actor;
            }
        }

        $fromRequest = self::fromRequest($request);
        if ($fromRequest) return $fromRequest;

        if ($bearer !== '') {
            return ['type' => $status === 401 ? 'token_tidak_valid' : 'tidak_diketahui', 'id' => null, 'name' => null, 'app' => null, 'note' => null];
        }

        return ['type' => self::isSystem($request) ? 'sistem' : 'publik', 'id' => null, 'name' => null, 'app' => null, 'note' => null];
    }

    private static function fromLogin(array $login, array $input): array
    {
        $field = $login['field'] ?? 'nik';
        $value = $input[$field] ?? null;
        $value = is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
        $app = isset($login['app_field'], $input[$login['app_field']]) && is_scalar($input[$login['app_field']])
            ? (string) $input[$login['app_field']]
            : ($login['app'] ?? null);

        return ['type' => $value === null ? 'tidak_diketahui' : ($login['type'] ?? 'karyawan'), 'id' => $value, 'name' => null, 'app' => $app, 'note' => null];
    }

    /** "id|Crypt::encryptString(token)" against personal_access_token, like ValidateBearerToken. */
    private static function employee(string $bearer, string $table): ?array
    {
        [$id, $secret] = array_pad(explode('|', $bearer, 2), 2, null);
        if (!ctype_digit((string) $id) || !$secret) return null;
        $row = AuditWriter::connection()->table($table)->where('id', (int) $id)->first(['token', 'nik', 'name', 'expires_at']);
        if (!$row) return null;
        try {
            $plain = Crypt::decryptString($secret);
        } catch (Throwable) {
            return null;
        }
        if (!is_string($row->token) || !hash_equals($row->token, $plain)) return null;
        $expired = $row->expires_at && $row->name !== 'ess_mobile' && strtotime((string) $row->expires_at) < time();

        return ['type' => 'karyawan', 'id' => (string) $row->nik, 'name' => null, 'app' => $row->name, 'note' => $expired ? 'token kedaluwarsa' : null];
    }

    /** "id|plain" against trn_candidate_personal_access_token (sha256), like TrnCandidatePersonalAccessTokenModel::findValid. */
    private static function candidate(string $bearer, string $table): ?array
    {
        [$id, $secret] = array_pad(explode('|', $bearer, 2), 2, null);
        if (!ctype_digit((string) $id) || !$secret) return null;
        $schema = str_contains($table, '.') ? substr($table, 0, strrpos($table, '.') + 1) : '';
        $row = AuditWriter::connection()->table("$table as t")
            ->leftJoin("{$schema}trn_candidate_account as a", 'a.id', '=', 't.id_candidate_account')
            ->leftJoin("{$schema}trn_candidate as c", 'c.kode', '=', 'a.kode_candidate')
            ->where('t.id', (int) $id)
            ->first(['t.token', 't.expires_at', 'a.email', 'c.nama_depan', 'c.nama_belakang']);
        if (!$row || !is_string($row->token) || !hash_equals($row->token, hash('sha256', $secret))) return null;
        $name = trim(($row->nama_depan ?? '') . ' ' . ($row->nama_belakang ?? ''));
        $expired = $row->expires_at && strtotime((string) $row->expires_at) < time();

        return ['type' => 'kandidat', 'id' => $row->email, 'name' => $name ?: null, 'app' => 'web_career', 'note' => $expired ? 'token kedaluwarsa' : null];
    }

    /** psikotes: the whole bearer equals mst_peserta.token of the row "id|...", like ValidateBearerToken there. */
    private static function peserta(string $bearer, string $table): ?array
    {
        $id = explode('|', $bearer, 2)[0];
        if (!ctype_digit((string) $id)) return null;
        $row = AuditWriter::connection()->table($table)->where('id', (int) $id)->first(['token', 'email', 'nama_lengkap']);
        if (!$row || !is_string($row->token) || !hash_equals($row->token, $bearer)) return null;

        return ['type' => 'peserta', 'id' => $row->email ?: "peserta $id", 'name' => $row->nama_lengkap, 'app' => 'psikotes', 'note' => null];
    }

    /** What the API's own middleware put on the request. */
    private static function fromRequest(Request $request): ?array
    {
        $nik = $request->attributes->get('nik');
        if (is_scalar($nik) && (string) $nik !== '') {
            $app = $request->attributes->get('token_app_name');

            return ['type' => 'karyawan', 'id' => (string) $nik, 'name' => null, 'app' => is_string($app) ? $app : null, 'note' => null];
        }

        $token = $request->attributes->get('candidate_token');
        $account = is_object($token) ? ($token->account ?? null) : null;
        if ($account && !empty($account->email)) {
            return ['type' => 'kandidat', 'id' => (string) $account->email, 'name' => null, 'app' => 'web_career', 'note' => null];
        }

        $route = $request->route();
        $portal = $route && is_object($route) ? $route->parameter('portal') : null;
        if (is_object($portal) && !empty($portal->email)) {
            $name = trim(($portal->nama_depan ?? '') . ' ' . ($portal->nama_belakang ?? ''));

            return ['type' => 'kandidat', 'id' => (string) $portal->email, 'name' => $name ?: null, 'app' => 'web_career', 'note' => null];
        }

        return null;
    }

    private static function isSystem(Request $request): bool
    {
        foreach ((array) config('audit.system_headers', []) as $header) {
            if ($request->headers->has($header)) return true;
        }
        $route = $request->route();
        $uri = ltrim(preg_replace('#^/?api/#', '', '/' . ltrim((string) ($route && is_object($route) ? $route->uri() : $request->path()), '/')), '/');
        foreach ((array) config('audit.system_routes', []) as $pattern) {
            if (fnmatch($pattern, $uri)) return true;
        }

        return false;
    }
}
