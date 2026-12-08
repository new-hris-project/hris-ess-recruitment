<?php

namespace App\Audit;

use Illuminate\Http\Request;

/**
 * The employee(s) a request was about (target), as opposed to the actor who sent it.
 * Two sources, merged and de-duplicated, declared ones first:
 * - a controller that knows the employee (it loaded the row by id) calls AuditTarget::add($request, $nik) before it
 *   answers; jsonTrue()/jsonFalse() exit, so the call must come before them;
 * - the body: top-level "nik" / "niks", and "nik" inside the rows of a bulk list (config('audit.bulk_keys')).
 * Never throws: a bad value is skipped, because the audit must not change the API's response.
 */
class AuditTarget
{
    private const ATTRIBUTE = 'audit_target_niks';
    private const MAX = 50;
    private const MAX_LENGTH = 20;

    /** Called by a controller: one NIK or a list of them. */
    public static function add(Request $request, mixed $nik): void
    {
        $found = $request->attributes->get(self::ATTRIBUTE, []);
        foreach (is_array($nik) ? $nik : [$nik] as $value) {
            self::push($found, $value);
        }
        $request->attributes->set(self::ATTRIBUTE, $found);
    }

    /** @return array{first: ?string, all: list<string>} */
    public static function resolve(Request $request, array $input): array
    {
        /** @var array<string, true> $found */
        $found = (array) $request->attributes->get(self::ATTRIBUTE, []);

        self::push($found, $input['nik'] ?? null);
        if (is_array($input['niks'] ?? null)) {
            foreach ($input['niks'] as $value) self::push($found, $value);
        }
        $lists = [$input];
        foreach ((array) config('audit.bulk_keys', []) as $key) {
            if (is_array($input[$key] ?? null)) $lists[] = $input[$key];
        }
        foreach ($lists as $list) {
            if (!array_is_list($list)) continue;
            foreach ($list as $row) {
                if (is_array($row)) self::push($found, $row['nik'] ?? null);
            }
        }

        $all = array_map('strval', array_keys($found));

        return ['first' => $all[0] ?? null, 'all' => $all];
    }

    /** Adds a scalar NIK to the set (keys keep order and remove duplicates), up to MAX. */
    private static function push(array &$found, mixed $value): void
    {
        if (!is_scalar($value) || is_bool($value) || count($found) >= self::MAX) return;
        $nik = trim((string) $value);
        if ($nik === '' || mb_strlen($nik) > self::MAX_LENGTH) return;
        $found[$nik] = true;
    }
}
