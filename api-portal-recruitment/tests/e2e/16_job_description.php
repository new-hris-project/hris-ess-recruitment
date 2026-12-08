<?php
// Job description and requirements of the PTK's position (hr_master.mst_posisi_detail): the key on the PTK detail, the
// vacancy list and the post/edit responses, and the vacancy's description filled from the master when posting.
// Like suite 09 it inserts its own PTKs into talent_recruitment with plain SQL (slot 77 = position JD000, three master rows;
// slot 22 for a position that may have none). Needs the migration trn_job_vacancy and tests/e2e/fixtures/approval_chain.sql.
// Usage: php tests/e2e/16_job_description.php <login.json>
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
/** A new approved PTK (two approvers of the dummy chain) for the given slot, filed by dummy employee 2099200001. */
function newApprovedPtk(string $kode, int $slot, array $extra = []): string {
	$t = prefix() . 'talent_recruitment';
	$cols = array_keys($extra);
	db()->prepare("INSERT INTO $t.trn_talent_request (kode, id_struktur_organisasi_detail, tanggal_dibutuhkan, kategori_kebutuhan, alasan_permohonan, jumlah_kebutuhan, aktif, created_at, created_by, updated_at, updated_by" . ($cols ? ", " . implode(", ", $cols) : "") . ")
		VALUES (?, ?, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'penggantian', '[E2E] job description suite', 1, 1, NOW(), '2099200001', NOW(), '2099200001'" . str_repeat(", ?", count($cols)) . ")")->execute([$kode, $slot, ...array_values($extra)]);
	foreach (['2099200002', '2099200003'] as $nik) {
		db()->prepare("INSERT INTO $t.trn_talent_request_approver (kode_talent_request, nik, id_struktur_organisasi_detail, approved_at, created_at, created_by, updated_at, updated_by) VALUES (?, ?, ?, NOW(), NOW(), '2099200001', NOW(), '2099200001')")->execute([$kode, $nik, $slot]);
	}
	return $kode;
}
/** Assigns the recruiter and posts the vacancy with the first company mapped to the PTK's location; returns the post response. */
function post(string $kode, array $extra = []) {
	call('PUT', "/talent-requests/$kode/recruiter", ['nik_recruiter' => '2099200002']);
	$company = call('GET', "/talent-requests/$kode/companies")['json']['data'][0]['kode'] ?? 'B01';
	return call('POST', "/talent-requests/$kode/vacancy", ['kode_perusahaan' => $company, 'tanggal_nonaktif' => date('Y-m-d', strtotime('+30 days')), ...$extra]);
}
$masterKeys = ['id', 'main_desc', 'job_desc', 'job_req_general', 'job_req_core', 'job_req_managerial', 'job_req_teknikal', 'job_req_sertifikasi'];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== The PTK detail (position JD000: three master rows)\n";
$a = newApprovedPtk("PTKJ{$run}1", 77);
$r = call('GET', "/talent-requests/$a"); $u = $r['json']['data']['uraian_pekerjaan'] ?? [];
check('the PTK sits on position JD000', ($r['json']['data']['posisi']['kode'] ?? '') === 'JD000', $r);
check('detail: three rows in id order, each with the master\'s columns', $r['code'] === 200 && count($u) === 3 && array_column($u, 'id') === array_values(array_column($u, 'id')) && $u[0]['id'] < $u[1]['id'] && $u[1]['id'] < $u[2]['id'] && array_filter($u, fn($x) => array_keys($x) !== $masterKeys) === [], $r);
check('the text is the master\'s, numbered lines untouched; a null column stays null', str_contains($u[0]['job_desc'] ?? '', "1. Menginput") && str_contains($u[0]['job_desc'] ?? '', "\n2. ") && array_key_exists('job_req_sertifikasi', $u[1] ?? []) && $u[1]['job_req_sertifikasi'] === null, $r);
$r = call('GET', '/talent-requests?per_page=100&text=' . $a);
check('the PTK list rows do not carry it (kept light)', ($r['json']['data'][0]['kode'] ?? '') === $a && !array_key_exists('uraian_pekerjaan', $r['json']['data'][0] ?? []), $r);
$b = newApprovedPtk("PTKJ{$run}2", 22);
$r = call('GET', "/talent-requests/$b"); $bu = $r['json']['data']['uraian_pekerjaan'] ?? null;
check('another position: a list (empty when the master has none for it)', $r['code'] === 200 && is_array($bu), $r);
echo "        slot 22 position " . ($r['json']['data']['posisi']['kode'] ?? '-') . ': ' . count($bu ?? []) . " master rows\n";

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Recruiter, then posting without a description\n";
$r = call('PUT', "/talent-requests/$a/recruiter", ['nik_recruiter' => '2099200002']);
check('assigning the recruiter returns it too', $r['code'] === 200 && count($r['json']['data']['uraian_pekerjaan'] ?? []) === 3, $r);
$r = post($a); $d = $r['json']['data'] ?? [];
check('posting without deskripsi: filled from the master (main then job description of every row)', $r['code'] === 200 && is_string($d['vacancy']['deskripsi'] ?? null)
	&& str_starts_with($d['vacancy']['deskripsi'], $u[0]['main_desc'] . "\n" . $u[0]['job_desc']) && str_contains($d['vacancy']['deskripsi'], "\n\n" . $u[2]['main_desc'] . "\n" . $u[2]['job_desc']), $r);
check('the requirements are not copied into it', !str_contains($d['vacancy']['deskripsi'] ?? '', $u[0]['job_req_general']), $r);
check('the post response carries uraian_pekerjaan', count($d['uraian_pekerjaan'] ?? []) === 3, $r);
$r = call('GET', "/vacancy?text=$a"); $row = $r['json']['data'][0] ?? [];
check('the vacancy list row has deskripsi and uraian_pekerjaan', ($row['kode_talent_request'] ?? '') === $a && ($row['deskripsi'] ?? '') === $d['vacancy']['deskripsi'] && count($row['uraian_pekerjaan'] ?? []) === 3, $r);
$r = call('PATCH', "/talent-requests/$a/vacancy", ['deskripsi' => 'Teks HR sendiri']);
check('HR changes it; the edit response carries uraian_pekerjaan', $r['code'] === 200 && ($r['json']['data']['vacancy']['deskripsi'] ?? '') === 'Teks HR sendiri' && count($r['json']['data']['uraian_pekerjaan'] ?? []) === 3, $r);
$r = call('PATCH', "/talent-requests/$a/vacancy", ['deskripsi' => null]);
check('clearing it on an edit is a clear, not a refill', $r['code'] === 200 && array_key_exists('deskripsi', $r['json']['data']['vacancy'] ?? []) && $r['json']['data']['vacancy']['deskripsi'] === null, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Posting with a description of HR's own, or only blanks\n";
$c = newApprovedPtk("PTKJ{$run}3", 77);
$r = post($c, ['deskripsi' => 'Deskripsi dari HR']);
check('HR\'s own description is kept', $r['code'] === 200 && ($r['json']['data']['vacancy']['deskripsi'] ?? '') === 'Deskripsi dari HR', $r);
$e = newApprovedPtk("PTKJ{$run}4", 77);
$r = post($e, ['deskripsi' => '   ']);
check('a description of blanks counts as none: filled from the master', $r['code'] === 200 && str_starts_with($r['json']['data']['vacancy']['deskripsi'] ?? '', $u[0]['main_desc']), $r);
if ($bu === []) {
	$r = post($b);
	check('a position without master rows posts with a null description', $r['code'] === 200 && array_key_exists('deskripsi', $r['json']['data']['vacancy'] ?? []) && $r['json']['data']['vacancy']['deskripsi'] === null && ($r['json']['data']['uraian_pekerjaan'] ?? null) === [], $r);
}

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== The PTK's own tasks, and the PTK form's flags\n";
$own = "1. Menyusun anggaran\n2. Membuat laporan bulanan";
$f1 = newApprovedPtk("PTKJ{$run}5", 77, ['deskripsi_pekerjaan' => $own]);
$r = post($f1); $dd = $r['json']['data']['vacancy']['deskripsi'] ?? '';
check('master text, then the PTK\'s own tasks under "Tugas tambahan:"', $r['code'] === 200 && str_starts_with($dd, $u[0]['main_desc']) && str_ends_with($dd, "\n\nTugas tambahan:\n" . $own), $r);
$f2 = newApprovedPtk("PTKJ{$run}6", 22, ['deskripsi_pekerjaan' => $own]);
if ($bu === []) {
	$r = post($f2);
	check('a position without master text (a new position): the PTK\'s tasks alone', $r['code'] === 200 && ($r['json']['data']['vacancy']['deskripsi'] ?? '') === $own, $r);
}
$f3 = newApprovedPtk("PTKJ{$run}7", 77, ['deskripsi_pekerjaan' => '   ']);
$r = post($f3);
check('blank PTK tasks add nothing', $r['code'] === 200 && !str_contains($r['json']['data']['vacancy']['deskripsi'] ?? '', 'Tugas tambahan'), $r);
$f4 = newApprovedPtk("PTKJ{$run}8", 77, ['is_rahasia' => 1]);
$r = call('GET', "/talent-requests/$f4"); check('the detail shows the confidential flag', ($r['json']['data']['is_rahasia'] ?? null) === true && ($r['json']['data']['is_diiklankan'] ?? null) === true, $r);
$r = post($f4); check('a confidential PTK is never posted -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'confidential'), $r);
$f5 = newApprovedPtk("PTKJ{$run}9", 77, ['is_diiklankan' => 0]);
$r = post($f5); check('a PTK not to be advertised is not posted -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'advertised'), $r);
$r = call('GET', "/talent-requests/$f5"); check('and it stays approved, unposted', ($r['json']['data']['status'] ?? '') === 'approved', $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
