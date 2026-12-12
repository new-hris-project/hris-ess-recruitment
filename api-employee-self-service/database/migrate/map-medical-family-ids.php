<?php

/*
 * One-off migration tool (12-12-2026, CATATAN-SETTING-PRODUCTION no. 23): moves the family id of old Medical claims and balances
 * to the family id of HRIS full-api. Not app code: the app never reads the old database, this script reads it once, read-only.
 *
 * Old: trn_medical.id_keluarga / trn_saldo_medical.id_keluarga = hr_transaksi_2026.trn_keluarga.id (auto increment).
 * New: employee no x 100 + sequence of the HRIS family row (api-ess HrisLive, HRIS Compat\TrnKeluargaModel).
 * A row is matched by NIK + name + birth date (name compared without case, extra spaces and dots). Exactly one HRIS family member
 * must match; anything else is reported and left as it is. Nothing is deleted.
 *
 * Run from the api-ess folder (its .env gives ess_transaction and the HRIS API v1 key):
 *   LEGACY_DB_DATABASE=hr_transaksi_2026 [LEGACY_DB_HOST= LEGACY_DB_PORT= LEGACY_DB_USERNAME= LEGACY_DB_PASSWORD=] \
 *     php database/migrate/map-medical-family-ids.php [--report=file.csv] [--apply]
 * Without LEGACY_DB_HOST/PORT/USERNAME/PASSWORD the ess_transaction connection's server and account are used.
 * Without --apply nothing is written. With --apply only rows reported "mapped" are updated, in one transaction.
 */

use App\Support\HrisApi;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$args = array_slice($argv, 1);
$apply = in_array('--apply', $args, true);
$reportFile = null;
foreach ($args as $a) {
    if (str_starts_with($a, '--report=')) {
        $reportFile = substr($a, 9);
    }
}
$legacyDb = (string) getenv('LEGACY_DB_DATABASE');
if ($legacyDb === '') {
    fwrite(STDERR, "LEGACY_DB_DATABASE is required (the archived database that holds the old trn_keluarga, e.g. hr_transaksi_2026).\n");
    exit(2);
}

$ess = config('database.connections.ess_transaction');
$account = getenv('LEGACY_DB_USERNAME') ? ['username' => getenv('LEGACY_DB_USERNAME'), 'password' => (string) getenv('LEGACY_DB_PASSWORD')] : [];
config(['database.connections.legacy_family' => array_merge($ess, array_filter([
    'host' => getenv('LEGACY_DB_HOST') ?: null,
    'port' => getenv('LEGACY_DB_PORT') ?: null,
]), $account, ['database' => $legacyDb, 'prefix' => '', 'read' => null, 'write' => null])]);

$norm = fn ($s) => trim(preg_replace('/\s+/', ' ', str_replace('.', ' ', mb_strtolower((string) $s))));
$day = fn ($d) => $d ? substr((string) $d, 0, 10) : '';
$newId = fn (string $nik, int $seq) => (preg_match('/^\d{1,15}$/', $nik) ? (int) $nik : crc32($nik)) * 100 + $seq;

$trn = DB::connection('ess_transaction');
$rows = [];
foreach (['trn_medical', 'trn_saldo_medical'] as $table) {
    foreach ($trn->table($table)->whereNotNull('id_keluarga')->get(['id', 'nik', 'id_keluarga']) as $r) {
        $rows[] = ['table' => $table, 'id' => (string) $r->id, 'nik' => (string) $r->nik, 'old' => (int) $r->id_keluarga];
    }
}

// HRIS family per NIK, from API v1 (active rows only, as HrisLive and Compat read them).
$niks = array_values(array_unique(array_column($rows, 'nik')));
$family = [];
foreach (HrisApi::details($niks, 'family') as $nik => $list) {
    foreach ($list as $f) {
        if (! ($f['active'] ?? true)) {
            continue;
        }
        $at = (array) ($f['attributes'] ?? []);
        $family[$nik][] = ['id' => $newId((string) $nik, (int) $f['sequence']), 'name' => $f['name'] ?? ($at['nama'] ?? ''),
            'birth' => $day($at['tgl'] ?? ($f['date_from'] ?? null))];
    }
}
$newIds = [];
foreach ($family as $nik => $list) {
    foreach ($list as $f) {
        $newIds[$f['id']] = (string) $nik; // a numeric NIK key comes back as int
    }
}

$oldIds = array_values(array_unique(array_column(array_filter($rows, fn ($r) => ! isset($newIds[$r['old']])), 'old')));
$legacy = [];
foreach (array_chunk($oldIds, 500) as $chunk) {
    foreach (DB::connection('legacy_family')->table('trn_keluarga')->whereIn('id', $chunk)->get(['id', 'nik', 'nama_keluarga', 'tanggal_lahir']) as $k) {
        $legacy[(int) $k->id] = $k;
    }
}

$out = [];
foreach ($rows as $r) {
    $res = $r + ['new' => '', 'status' => '', 'note' => ''];
    if (isset($newIds[$r['old']])) {
        $res['status'] = $newIds[$r['old']] === $r['nik'] ? 'already_new' : 'new_id_other_employee';
        $out[] = $res;
        continue;
    }
    $k = $legacy[$r['old']] ?? null;
    if (! $k) {
        $res['status'] = 'legacy_missing';
        $res['note'] = 'old id not in '.$legacyDb.'.trn_keluarga';
    } elseif ((string) $k->nik !== $r['nik']) {
        $res['status'] = 'nik_mismatch';
        $res['note'] = 'old family belongs to '.$k->nik;
    } else {
        $hits = array_values(array_filter($family[$r['nik']] ?? [], fn ($f) => $norm($f['name']) === $norm($k->nama_keluarga)
            && $f['birth'] === $day($k->tanggal_lahir)));
        $res['note'] = $k->nama_keluarga.' / '.$day($k->tanggal_lahir);
        if (count($hits) === 1) {
            $res['status'] = 'mapped';
            $res['new'] = (string) $hits[0]['id'];
        } else {
            $res['status'] = $hits ? 'ambiguous' : 'not_found_in_hris';
        }
    }
    $out[] = $res;
}

// A balance moved onto a new id must not collide with a balance the new id already has (UQ nik, kode_medical, start_date, id_keluarga_key).
foreach ($out as &$res) {
    if ($res['table'] !== 'trn_saldo_medical' || $res['status'] !== 'mapped') {
        continue;
    }
    $me = $trn->table('trn_saldo_medical')->where('id', $res['id'])->first(['kode_medical', 'start_date']);
    $clash = $trn->table('trn_saldo_medical')->where('nik', $res['nik'])->where('kode_medical', $me->kode_medical)
        ->where('start_date', $me->start_date)->where('id_keluarga', (int) $res['new'])->value('id');
    if ($clash) {
        $res['status'] = 'conflict_existing_balance';
        $res['note'] .= ' (balance '.$clash.' already uses '.$res['new'].')';
        $res['new'] = '';
    }
}
unset($res);

$csv = fopen($reportFile ?: 'php://stdout', 'w');
fputcsv($csv, ['table', 'id', 'nik', 'old_id_keluarga', 'new_id_keluarga', 'status', 'note']);
foreach ($out as $res) {
    fputcsv($csv, [$res['table'], $res['id'], $res['nik'], $res['old'], $res['new'], $res['status'], $res['note']]);
}
if ($reportFile) {
    fclose($csv);
}

$count = array_count_values(array_column($out, 'status'));
ksort($count);
fwrite(STDERR, 'Rows with a family id: '.count($out).'; '.implode(', ', array_map(fn ($k, $v) => "$k $v", array_keys($count), $count)).PHP_EOL);

$mapped = array_filter($out, fn ($r) => $r['status'] === 'mapped');
if (! $apply) {
    fwrite(STDERR, 'Report only. Run again with --apply to update the '.count($mapped)." mapped rows.\n");
    exit(0);
}
$trn->transaction(function () use ($trn, $mapped) {
    foreach ($mapped as $r) {
        $trn->table($r['table'])->where('id', $r['id'])->where('id_keluarga', $r['old'])->update(['id_keluarga' => (int) $r['new']]);
    }
});
fwrite(STDERR, 'Updated '.count($mapped)." rows. Rows with another status were left as they are.\n");
