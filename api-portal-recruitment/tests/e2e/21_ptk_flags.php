<?php
// Correcting a PTK's flags: PATCH /talent-requests/{kode}/flags {is_diiklankan?, is_rahasia?} — 400 rules, 404, 403 for anyone but
// the Talent Management Manager (slot 17), the change itself, a row per changed field in trn_talent_request_history, no row when
// nothing changes, 409 for a cancelled PTK and for a posted vacancy. Inserts its own PTKs on slot 77 with SQL (like suites 09 and 16).
// Needs the migration 2026_10_21_000002_create_trn_talent_request_history, fixtures/approval_chain.sql and
// fixtures/talent_management_manager.sql.
// Usage: php tests/e2e/21_ptk_flags.php <login.json>
require __DIR__ . '/bootstrap.php';

function db(): PDO {
	static $pdo;
	if ($pdo) return $pdo;
	$env = [];
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^([A-Z_]+)=(.*)$/', trim($line), $m)) $env[$m[1]] = trim($m[2], "\"'");
	}
	return $pdo = new PDO("mysql:host={$env['DB_HOST']};port=" . ($env['DB_PORT'] ?? 3306) . ';charset=utf8mb4', $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
function prefix(): string {
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) if (preg_match('/^DB_PREFIX=(.*)$/', trim($line), $m)) return trim($m[1], "\"'");
	return '';
}
function dbRows(string $sql, array $args = []): array {
	$s = db()->prepare($sql); $s->execute($args);
	return $s->fetchAll(PDO::FETCH_ASSOC);
}
$t = prefix() . 'talent_recruitment';
/** A PTK on slot 77 with the given flags; $approved = both approvers have approved. */
function newPtk(string $kode, int $diiklankan, int $rahasia, bool $approved = false, ?string $canceled = null): string {
	global $t;
	db()->prepare("INSERT INTO $t.trn_talent_request (kode, id_struktur_organisasi_detail, tanggal_dibutuhkan, kategori_kebutuhan, alasan_permohonan, jumlah_kebutuhan, aktif, is_diiklankan, is_rahasia, canceled_at, created_at, created_by, updated_at, updated_by)
		VALUES (?, 77, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'penambahan', '[E2E] ptk flags suite', 1, 1, ?, ?, ?, NOW(), '2099200001', NOW(), '2099200001')")->execute([$kode, $diiklankan, $rahasia, $canceled]);
	foreach (['2099200002', '2099200003'] as $nik) {
		db()->prepare("INSERT INTO $t.trn_talent_request_approver (kode_talent_request, nik, id_struktur_organisasi_detail, approved_at, created_at, created_by, updated_at, updated_by) VALUES (?, ?, 77, " . ($approved ? 'NOW()' : 'NULL') . ", NOW(), '2099200001', NOW(), '2099200001')")->execute([$kode, $nik]);
	}
	return $kode;
}
$history = fn(string $kode) => dbRows("SELECT kolom, dari, ke, nik FROM $t.trn_talent_request_history WHERE kode_talent_request = ? ORDER BY id", [$kode]);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Rules before the change\n";
$a = newPtk("PTKF{$run}1", 0, 0);
$r = call('PATCH', "/talent-requests/$a/flags", []); check('nothing to change -> 400', $r['code'] === 400, $r);
$r = call('PATCH', "/talent-requests/$a/flags", ['is_diiklankan' => 'maybe']); check('not a boolean -> 400', $r['code'] === 400 && isset($r['json']['data']['is_diiklankan']), $r);
$r = call('PATCH', '/talent-requests/PTK999999990000/flags', ['is_diiklankan' => true]); check('unknown PTK -> 404', $r['code'] === 404, $r);
check('the refused calls wrote no history', $history($a) === []);

// only the Talent Management Manager: end the login's assignment for a moment, then put it back (as suite 09 does)
$tmm = prefix() . 'hr_transaksi_2026.trn_struktur_organisasi';
db()->prepare("UPDATE $tmm SET end_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id_so_detail = 17 AND nik = ?")->execute([$fx['hr']]);
try {
	$r = call('PATCH', "/talent-requests/$a/flags", ['is_diiklankan' => true]); check('not the Talent Management Manager -> 403', $r['code'] === 403, $r);
	$r = call('GET', "/talent-requests/$a"); check('and the flag did not change', ($r['json']['data']['is_diiklankan'] ?? null) === false, $r);
} finally {
	db()->prepare("UPDATE $tmm SET end_date = NULL WHERE id_so_detail = 17 AND nik = ?")->execute([$fx['hr']]);
}
check('the 403 wrote no history', $history($a) === []);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== The correction (a user clicked \"diiklankan = tidak\" by mistake)\n";
$r = call('PATCH', "/talent-requests/$a/flags", ['is_diiklankan' => true]); $d = $r['json']['data'] ?? [];
check('is_diiklankan false -> true, the PTK comes back', $r['code'] === 200 && $d['is_diiklankan'] === true && $d['is_rahasia'] === false && ($d['kode'] ?? '') === $a, $r);
$h = $history($a);
check('one history row: field, before, after, who', count($h) === 1 && $h[0]['kolom'] === 'is_diiklankan' && $h[0]['dari'] === '0' && $h[0]['ke'] === '1' && $h[0]['nik'] !== null, $r);
$by = dbRows("SELECT updated_by FROM $t.trn_talent_request WHERE kode = ?", [$a])[0]['updated_by'];
check('updated_by is the HR login, no longer the requester', $by === $h[0]['nik'] && $by !== '2099200001', $r);
$r = call('PATCH', "/talent-requests/$a/flags", ['is_diiklankan' => true]);
check('sending the current value again -> 200 and no new history row', $r['code'] === 200 && count($history($a)) === 1, $r);
$r = call('PATCH', "/talent-requests/$a/flags", ['is_diiklankan' => true, 'is_rahasia' => true]);
check('two flags, one of them unchanged -> only the changed one is logged', $r['code'] === 200 && $r['json']['data']['is_rahasia'] === true && array_column($history($a), 'kolom') === ['is_diiklankan', 'is_rahasia'], $r);
$r = call('PATCH', "/talent-requests/$a/flags", ['is_diiklankan' => false, 'is_rahasia' => false]);
check('both back at once -> two more rows', $r['code'] === 200 && count($history($a)) === 4, $r);
$r = call('GET', "/talent-requests/$a"); check('the detail agrees', $r['json']['data']['is_diiklankan'] === false && $r['json']['data']['is_rahasia'] === false, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Not once the PTK is cancelled or posted\n";
$c = newPtk("PTKF{$run}2", 0, 0, false, date('Y-m-d H:i:s'));
$r = call('PATCH', "/talent-requests/$c/flags", ['is_diiklankan' => true]); check('a cancelled PTK -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'rejected'), $r);
$p = newPtk("PTKF{$run}3", 1, 0, true);
call('PUT', "/talent-requests/$p/recruiter", ['nik_recruiter' => '2099200002']);
$company = call('GET', "/talent-requests/$p/companies")['json']['data'][0]['kode'] ?? 'B01';
$r = call('POST', "/talent-requests/$p/vacancy", ['kode_perusahaan' => $company, 'tanggal_nonaktif' => date('Y-m-d', strtotime('+30 days'))]);
check('a PTK is posted for the test', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'posted', $r);
$r = call('PATCH', "/talent-requests/$p/flags", ['is_rahasia' => true]); check('a posted vacancy -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'posted'), $r);
$r = call('GET', "/talent-requests/$p"); check('and the flag stayed', $r['json']['data']['is_rahasia'] === false && $history($p) === [], $r);
$q = newPtk("PTKF{$run}4", 1, 0, true);
call('PUT', "/talent-requests/$q/recruiter", ['nik_recruiter' => '2099200002']);
$r = call('PATCH', "/talent-requests/$q/flags", ['is_diiklankan' => false]);
check('approved with a recruiter but not posted -> still allowed', $r['code'] === 200 && $r['json']['data']['is_diiklankan'] === false, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== can_edit_flags, recruiter.assigned_*, GET /talent-requests/{kode}/history (needs the migrations ..._000003 and ..._000004)\n";
$r = call('GET', "/talent-requests/$q"); $d = $r['json']['data'] ?? [];
check('the Talent Management Manager sees can_edit_flags = true on an open PTK', ($d['can_edit_flags'] ?? null) === true, $r);
check('recruiter.assigned_at is set and assigned_by is the HR login', !empty($d['recruiter']['assigned_at']) && ($d['recruiter']['assigned_by']['nik'] ?? '') === $fx['hr'] && !empty($d['recruiter']['assigned_by']['nama']), $r);
$r = call('GET', "/talent-requests/$p"); check('can_edit_flags = false once the vacancy is posted', ($r['json']['data']['can_edit_flags'] ?? null) === false, $r);
$r = call('GET', "/talent-requests/$c"); check('can_edit_flags = false on a cancelled PTK', ($r['json']['data']['can_edit_flags'] ?? null) === false, $r);
$before = $d['recruiter']['assigned_at'] ?? null;
sleep(1);
$r = call('PUT', "/talent-requests/$q/recruiter", ['nik_recruiter' => '2099200002']);
check('assigning again (same recruiter) moves assigned_at forward', $r['code'] === 200 && ($r['json']['data']['recruiter']['assigned_at'] ?? '') > $before, $r);
db()->prepare("UPDATE $tmm SET end_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id_so_detail = 17 AND nik = ?")->execute([$fx['hr']]);
try {
	$r = call('GET', "/talent-requests/$q"); check('another login sees can_edit_flags = false', ($r['json']['data']['can_edit_flags'] ?? null) === false, $r);
} finally {
	db()->prepare("UPDATE $tmm SET end_date = NULL WHERE id_so_detail = 17 AND nik = ?")->execute([$fx['hr']]);
}
$r = call('GET', "/talent-requests/$a/history"); $h = $r['json']['data'] ?? [];
check('history of the PTK corrected four times: 4 rows, newest first', $r['code'] === 200 && count($h) === 4 && $h[0]['created_at'] >= $h[3]['created_at'], $r);
check('a history row has kolom, dari, ke and who (nik, nama)', ($h[0]['kolom'] ?? '') !== '' && array_key_exists('dari', $h[0]) && array_key_exists('ke', $h[0]) && ($h[0]['oleh']['nik'] ?? '') === $fx['hr'] && !empty($h[0]['oleh']['nama']), $r);
$r = call('GET', "/talent-requests/$c/history"); check('a PTK never changed -> empty list', $r['code'] === 200 && ($r['json']['data'] ?? null) === [], $r);
$r = call('GET', '/talent-requests/PTK999999990000/history'); check('unknown PTK -> 404', $r['code'] === 404, $r);


echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
