<?php
// PTK list/detail with the derived status, recruiter assignment, job vacancy (post, edit, list). The PTK is created and
// approved in ESS, which this API never writes; to get PTKs in every state this suite inserts its own rows into
// talent_recruitment with plain SQL (like suite 05 writes to the candidate accounts), as new PTKs every run.
// Needs the migration trn_job_vacancy and tests/e2e/fixtures/approval_chain.sql (dummy employees 2099200001..3).
// Usage: php tests/e2e/09_talent_request_vacancy.php <login.json>
require __DIR__ . '/bootstrap.php';

$items = fn($r) => $r['json']['data'] ?? [];
$today = date('Y-m-d');

/** PDO on the server (no default database: every table is written with its full name). */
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
/**
 * A new PTK in ESS for slot 22 (location OF01-01), filed by dummy employee 2099200001, with its two approvers
 * (2099200002, 2099200003): $approved of them have approved; $canceled marks the PTK cancelled. $tipe is the kind of
 * hire the hiring manager chose on the PTK (needs ESS docs/sql/talent_request_form_fields.sql).
 */
function newTalentRequest(string $kode, int $approved, bool $canceled = false, string $tipe = 'PMN'): string {
	$ess = prefix() . 'talent_recruitment';
	db()->prepare("INSERT INTO $ess.trn_talent_request (kode, id_struktur_organisasi_detail, tanggal_dibutuhkan, kategori_kebutuhan, alasan_permohonan, jumlah_kebutuhan, kode_tipe_karyawan, aktif, canceled_by, canceled_at, created_at, created_by, updated_at, updated_by)
		VALUES (?, 22, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'penggantian', '[E2E] ptk vacancy suite', 1, ?, 1, ?, ?, NOW(), '2099200001', NOW(), '2099200001')")
		->execute([$kode, $tipe, $canceled ? '2099200002' : null, $canceled ? date('Y-m-d H:i:s') : null]);
	foreach (['2099200002', '2099200003'] as $i => $nik) {
		db()->prepare("INSERT INTO $ess.trn_talent_request_approver (kode_talent_request, nik, id_struktur_organisasi_detail, approved_at, created_at, created_by, updated_at, updated_by) VALUES (?, ?, 22, ?, NOW(), '2099200001', NOW(), '2099200001')")
			->execute([$kode, $nik, $i < $approved ? date('Y-m-d H:i:s') : null]);
	}
	return $kode;
}
/** Dummy employee 2099200004 who resigned in 2025: a recruiter must not be someone who left. */
function resignedEmployee(): string {
	$m = prefix() . 'hr_master_2026';
	db()->exec("INSERT INTO $m.mst_biodata (nik, nama, tanggal_lahir, tempat_lahir, tanggal_bergabung, tanggal_resign, jenis_kelamin, kode_status_pernikahan, kode_agama, kode_etnis, kewarganegaraan, no_telp_01, alamat_ktp, alamat_domisili, nomor_npwp, created_at, updated_at, created_by, updated_by)
		SELECT '2099200004', 'DUMMY RECRUITMENT RESIGNED', tanggal_lahir, tempat_lahir, tanggal_bergabung, '2025-01-01', jenis_kelamin, kode_status_pernikahan, kode_agama, kode_etnis, kewarganegaraan, no_telp_01, alamat_ktp, alamat_domisili, nomor_npwp, NOW(), NOW(), 'CLAUDE-E2E', 'CLAUDE-E2E'
		FROM $m.mst_biodata WHERE nik = '2099100003' AND NOT EXISTS (SELECT 1 FROM $m.mst_biodata WHERE nik = '2099200004')");
	return '2099200004';
}
function cancelInEss(string $kode): void {
	db()->prepare('UPDATE ' . prefix() . 'talent_recruitment.trn_talent_request SET canceled_by = ?, canceled_at = NOW() WHERE kode = ?')->execute(['2099200002', $kode]);
}

$rowKeys = ['kode', 'status', 'aktif', 'is_rahasia', 'is_diiklankan', 'requester', 'posisi', 'department', 'lokasi', 'tanggal_dibutuhkan', 'kategori_kebutuhan', 'alasan_permohonan', 'jumlah_kebutuhan', 'approvals', 'approvers', 'canceled_at', 'recruiter', 'tipe_karyawan', 'tanggal_posting', 'vacancy', 'created_at'];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== PTK list and detail (read from ESS)\n";
// one PTK per state, made by this run (the fixed PTK2026100001..5 of the old fixture went with the 2026-10-22 reset)
$s1 = newTalentRequest("PTKS{$run}1", 0);       // nobody approved
$s2 = newTalentRequest("PTKS{$run}2", 1);       // 1 of 2
$s3 = newTalentRequest("PTKS{$run}3", 2);       // 2 of 2
$s4 = newTalentRequest("PTKS{$run}4", 1, true); // cancelled in ESS
$s5 = newTalentRequest("PTKS{$run}5", 2);       // approved, then aktif = 0
db()->prepare('UPDATE ' . prefix() . 'talent_recruitment.trn_talent_request SET aktif = 0 WHERE kode = ?')->execute([$s5]);
$r = call('GET', '/talent-requests', null, false); check('without a token -> 401', $r['code'] === 401, $r);
$r = call('GET', '/talent-requests?per_page=100'); $rows = $items($r); $count = $r['json']['status_count'] ?? [];
check('GET /talent-requests: paged, every row has the expected keys', $r['code'] === 200 && isset($r['json']['meta']['total']) && count($rows) > 0 && array_filter($rows, fn($x) => array_keys($x) !== $rowKeys) === [], $r);
check('status_count has the four statuses, as numbers', array_keys($count) === ['waiting_approval', 'rejected', 'approved', 'posted'] && array_filter($count, fn($n) => !is_int($n)) === [], $r);
check('every row has one of the four statuses', array_diff(array_column($rows, 'status'), ['waiting_approval', 'rejected', 'approved', 'posted']) === []);
$byKode = array_column($rows, null, 'kode');
check('PTK 1: nobody approved -> waiting_approval, 0 of 2', ($byKode[$s1]['status'] ?? '') === 'waiting_approval' && ($byKode[$s1]['approvals'] ?? []) === ['approved' => 0, 'required' => 2]);
check('PTK 2: 1 of 2 approved -> still waiting_approval', ($byKode[$s2]['status'] ?? '') === 'waiting_approval' && ($byKode[$s2]['approvals']['approved'] ?? -1) === 1);
check('PTK 3: 2 of 2 approved -> approved', ($byKode[$s3]['status'] ?? '') === 'approved' && ($byKode[$s3]['approvals']['approved'] ?? -1) === 2);
check('PTK 4: cancelled in ESS -> rejected, even with an approval', ($byKode[$s4]['status'] ?? '') === 'rejected' && ($byKode[$s4]['canceled_at'] ?? null) !== null);
check('PTK 5: approved but aktif = 0 -> status approved, aktif false', ($byKode[$s5]['status'] ?? '') === 'approved' && ($byKode[$s5]['aktif'] ?? null) === false);
$r = call('GET', '/tipe-karyawan/dropdown'); $types = array_column($items($r), 'nama', 'kode');
check('the kinds of hire: MHS shows as Magang, trainee (TRN) does not', ($types['MHS'] ?? '') === 'Magang' && isset($types['TRN']) && $types['TRN'] !== 'Magang' && isset($types['PMN']) && isset($types['CON']), $r);
$mhs = array_values(array_filter($rows, fn($x) => ($x['tipe_karyawan']['kode'] ?? '') === 'MHS'));
check('a PTK of kind MHS reads Magang in its row; the flags of the PTK form are booleans', ($mhs === [] || $mhs[0]['tipe_karyawan']['nama'] === 'Magang') && is_bool($rows[0]['is_rahasia'] ?? null) && is_bool($rows[0]['is_diiklankan'] ?? null), $r);
echo '        PTKs of kind MHS in the list: ' . count($mhs) . "\n";
$p3 = $byKode[$s3] ?? [];
check('a row shows position, department, location, requester and the approvers with names',
	is_string($p3['posisi']['nama'] ?? null) && is_string($p3['department']['nama'] ?? null) && ($p3['lokasi']['kode'] ?? '') === 'OF01-01' && !empty($p3['requester']['nik']) && count($p3['approvers'] ?? []) === 2 && array_keys($p3['approvers'][0] ?? []) === ['nik', 'nama', 'approved_at']);

$r = call('GET', '/talent-requests?status=rejected&per_page=100'); $rej = $items($r);
check('status=rejected lists only rejected PTKs, status_count is not narrowed by it', $r['code'] === 200 && count($rej) > 0 && array_diff(array_column($rej, 'status'), ['rejected']) === [] && ($r['json']['status_count'] ?? null) === $count, $r);
$r = call('GET', '/talent-requests?status=bogus'); check('an unknown status -> 400', $r['code'] === 400, $r);
$r = call('GET', "/talent-requests?text=$s3"); check('text by PTK number', array_column($items($r), 'kode') === [$s3], $r);
$r = call('GET', '/talent-requests?text=' . urlencode($p3['posisi']['nama'] ?? 'x') . '&per_page=100'); check('text by position name', in_array($s3, array_column($items($r), 'kode'), true), $r);
$r = call('GET', '/talent-requests?text=zzz-no-such-ptk'); check('text without a match -> empty list and all counts 0', $r['code'] === 200 && $items($r) === [] && array_sum($r['json']['status_count'] ?? [1]) === 0, $r);
$r = call('GET', "/talent-requests/$s3"); check('GET /talent-requests/{kode} -> the list row keys first, plus uraian_pekerjaan (suite 16) and the form fields', $r['code'] === 200 && array_slice(array_keys($r['json']['data'] ?? []), 0, count($rowKeys)) === $rowKeys && array_key_exists('uraian_pekerjaan', $r['json']['data'] ?? []) &&($r['json']['data']['kode'] ?? '') === $s3, $r);
$r = call('GET', '/talent-requests/PTK0000000000'); check('unknown PTK -> 404', $r['code'] === 404, $r);
$r = call('GET', "/talent-requests/$s3/companies"); $companies = $items($r);
check('companies of the PTK location: B01 is there with its group and business unit', $r['code'] === 200 && count($companies) > 1 && ($c = array_column($companies, null, 'kode')['B01'] ?? null) && array_keys($c) === ['kode', 'nama', 'inisial', 'kode_grup_bisnis', 'nama_grup_bisnis', 'kode_unit_bisnis', 'nama_unit_bisnis'], $r);
$r = call('GET', '/talent-requests/PTK0000000000/companies'); check('companies of an unknown PTK -> 404', $r['code'] === 404, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Recruiter assignment\n";
$trA = newTalentRequest("PTKE{$run}1", 2);          // approved: the one that gets posted
$trB = newTalentRequest("PTKE{$run}2", 2, false, 'TRN'); // approved: no recruiter, for the "missing recruiter" case
$trW = newTalentRequest("PTKE{$run}3", 1);          // waiting for the second approval
$trC = newTalentRequest("PTKE{$run}4", 2, true);    // cancelled in ESS
$resigned = resignedEmployee();
// null is a real answer here: array_key_exists, because `$x ?? 1` turns a null into 1
$isNull = fn($array, $key) => is_array($array) && array_key_exists($key, $array) && $array[$key] === null;
$r = call('GET', "/talent-requests/$trA"); check('the new approved PTK reads as approved with no recruiter and no vacancy', ($r['json']['data']['status'] ?? '') === 'approved' && $isNull($r['json']['data'] ?? null, 'recruiter') && $isNull($r['json']['data'] ?? null, 'vacancy'), $r);
check('no posting date yet, but the kind of hire of the PTK (PMN Permanent) already shows', $isNull($r['json']['data'] ?? null, 'tanggal_posting') && ($r['json']['data']['tipe_karyawan']['kode'] ?? '') === 'PMN' && ($r['json']['data']['tipe_karyawan']['nama'] ?? '') === 'PERMANENT', $r);
$r = call('GET', "/talent-requests/$trW"); check('1 of 2 approvals -> waiting_approval', ($r['json']['data']['status'] ?? '') === 'waiting_approval', $r);
$r = call('GET', "/talent-requests/$trC"); check('cancelled in ESS -> rejected', ($r['json']['data']['status'] ?? '') === 'rejected', $r);

$r = call('PUT', "/talent-requests/$trW/recruiter", ['nik_recruiter' => '2099200002']); check('recruiter on a waiting PTK -> 409', $r['code'] === 409, $r);
$r = call('PUT', "/talent-requests/$trC/recruiter", ['nik_recruiter' => '2099200002']); check('recruiter on a rejected PTK -> 409', $r['code'] === 409, $r);
$r = call('PUT', "/talent-requests/PTK0000000000/recruiter", ['nik_recruiter' => '2099200002']); check('recruiter on an unknown PTK -> 404', $r['code'] === 404, $r);
$r = call('PUT', "/talent-requests/$trA/recruiter", []); check('no nik_recruiter -> 400', $r['code'] === 400 && isset($r['json']['data']['nik_recruiter']), $r);
$r = call('PUT', "/talent-requests/$trA/recruiter", ['nik_recruiter' => '0000000000']); check('an unknown employee -> 400', $r['code'] === 400 && isset($r['json']['data']['nik_recruiter']), $r);
$r = call('PUT', "/talent-requests/$trA/recruiter", ['nik_recruiter' => $resigned]); check('an employee who resigned -> 400', $r['code'] === 400 && isset($r['json']['data']['nik_recruiter']), $r);
$r = call('PUT', "/talent-requests/$trA/recruiter", ['nik_recruiter' => '2099200002']); $d = $r['json']['data'] ?? [];
check('HR assigns 2099200002: still approved, recruiter set, a vacancy that is not posted yet', $r['code'] === 200 && ($d['status'] ?? '') === 'approved' && ($d['recruiter']['nik'] ?? '') === '2099200002' && is_string($d['recruiter']['nama'] ?? null)
	&& $isNull($d['vacancy'] ?? null, 'job_id') && $isNull($d['vacancy'] ?? null, 'posted_at') && ($d['vacancy']['aktif'] ?? null) === false, $r);
$r = call('PUT', "/talent-requests/$trA/recruiter", ['nik_recruiter' => '2099200003']); check('the recruiter can be changed before posting', $r['code'] === 200 && ($r['json']['data']['recruiter']['nik'] ?? '') === '2099200003', $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Posting the vacancy\n";
$future = date('Y-m-d', strtotime('+30 days'));
$r = call('POST', "/talent-requests/$trB/vacancy", ['kode_perusahaan' => 'B01', 'tanggal_nonaktif' => $future]); check('no recruiter assigned -> 422, missing recruiter', $r['code'] === 422 && ($r['json']['data']['missing'] ?? []) === ['recruiter'], $r);
$r = call('POST', "/talent-requests/$trW/vacancy", ['kode_perusahaan' => 'B01', 'tanggal_nonaktif' => $future]); check('posting a waiting PTK -> 409', $r['code'] === 409, $r);
$r = call('POST', "/talent-requests/$trC/vacancy", ['kode_perusahaan' => 'B01', 'tanggal_nonaktif' => $future]); check('posting a rejected PTK -> 409', $r['code'] === 409, $r);
$r = call('POST', '/talent-requests/PTK0000000000/vacancy', ['kode_perusahaan' => 'B01', 'tanggal_nonaktif' => $future]); check('posting an unknown PTK -> 404', $r['code'] === 404, $r);
$r = call('POST', "/talent-requests/$trA/vacancy", ['tanggal_nonaktif' => $future]); check('company missing -> 400', $r['code'] === 400 && isset($r['json']['data']['kode_perusahaan']), $r);
$r = call('POST', "/talent-requests/$trA/vacancy", ['kode_perusahaan' => 'B01']); check('last day missing -> 400', $r['code'] === 400 && isset($r['json']['data']['tanggal_nonaktif']), $r);
$r = call('POST', "/talent-requests/$trA/vacancy", ['kode_perusahaan' => 'B01', 'tanggal_nonaktif' => date('Y-m-d', strtotime('-1 day'))]); check('last day in the past -> 400', $r['code'] === 400 && isset($r['json']['data']['tanggal_nonaktif']), $r);
$r = call('POST', "/talent-requests/$trA/vacancy", ['kode_perusahaan' => 'ZZZ', 'tanggal_nonaktif' => $future]); check('a company that is not mapped to the location -> 400', $r['code'] === 400 && isset($r['json']['data']['kode_perusahaan']), $r);
$r = call('GET', "/talent-requests/$trA"); check('nothing was posted by the failed attempts', ($r['json']['data']['status'] ?? '') === 'approved' && $isNull($r['json']['data']['vacancy'] ?? null, 'job_id'), $r);

// only the Talent Management Manager (slot 17, fixtures/talent_management_manager.sql) may publish: end the login's assignment
// for a moment and the same calls are refused, then put it back
$tmm = prefix() . 'hr_transaksi_2026.trn_struktur_organisasi';
db()->prepare("UPDATE $tmm SET end_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id_so_detail = 17 AND nik = ?")->execute([$fx['hr']]);
try {
	$r = call('POST', "/talent-requests/$trA/vacancy", ['kode_perusahaan' => 'B01', 'tanggal_nonaktif' => $future]); check('posting without being the Talent Management Manager -> 403', $r['code'] === 403, $r);
	$r = call('PATCH', "/talent-requests/$trA/vacancy", ['deskripsi' => 'x']); check('editing a vacancy without being the Talent Management Manager -> 403', $r['code'] === 403, $r);
	$r = call('GET', "/talent-requests/$trA"); check('the refused posting left the PTK unposted', ($r['json']['data']['status'] ?? '') === 'approved', $r);
	$r = call('PUT', "/talent-requests/$trA/recruiter", ['nik_recruiter' => '2099200003']); check('assigning the recruiter is still open to any HR login', $r['code'] === 200, $r);
} finally {
	db()->prepare("UPDATE $tmm SET end_date = NULL WHERE id_so_detail = 17 AND nik = ?")->execute([$fx['hr']]);
}
// a kind of hire sent along is ignored: it belongs to the PTK
$r = call('POST', "/talent-requests/$trA/vacancy", ['kode_tipe_karyawan' => 'MHS', 'kode_perusahaan' => 'B01', 'tanggal_nonaktif' => $future, 'deskripsi' => 'Min. 3 tahun pengalaman']); $d = $r['json']['data'] ?? []; $v = $d['vacancy'] ?? [];
check('HR posts under B01: status posted, a job id, today as the first day, active', $r['code'] === 200 && ($d['status'] ?? '') === 'posted' && preg_match('/^JOB-\d{4,}$/', $v['job_id'] ?? '') && ($v['tanggal_aktif'] ?? '') === $today
	&& ($v['tanggal_nonaktif'] ?? '') === $future && ($v['kode_perusahaan'] ?? '') === 'B01' && ($v['deskripsi'] ?? '') === 'Min. 3 tahun pengalaman' && ($v['aktif'] ?? null) === true && ($d['recruiter']['nik'] ?? '') === '2099200003', $r);
$jobA = $v['job_id'] ?? '';
check('the PTK row now shows the posting date (today); the kind of hire stays the PTK\'s (PMN, not the MHS sent), and the vacancy has none of its own',
	($d['tanggal_posting'] ?? '') === $today && ($d['tipe_karyawan']['kode'] ?? '') === 'PMN' && ($d['tipe_karyawan']['nama'] ?? '') === 'PERMANENT' && !array_key_exists('kode_tipe_karyawan', $v), $r);
$r = call('GET', "/talent-requests?text=$jobA"); check('the list shows the same posting date and kind of hire', ($items($r)[0]['tanggal_posting'] ?? '') === $today && ($items($r)[0]['tipe_karyawan']['kode'] ?? '') === 'PMN', $r);
$r = call('POST', "/talent-requests/$trA/vacancy", ['kode_perusahaan' => 'B01', 'tanggal_nonaktif' => $future]); check('posting twice -> 409', $r['code'] === 409, $r);
$r = call('PUT', "/talent-requests/$trA/recruiter", ['nik_recruiter' => '2099200002']); check('the recruiter can still be changed after posting', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'posted' && ($r['json']['data']['recruiter']['nik'] ?? '') === '2099200002', $r);

// a second vacancy gets the next job id
call('PUT', "/talent-requests/$trB/recruiter", ['nik_recruiter' => '2099200002']);
$r = call('POST', "/talent-requests/$trB/vacancy", ['kode_perusahaan' => 'R01', 'tanggal_nonaktif' => $future]); $jobB = $r['json']['data']['vacancy']['job_id'] ?? '';
check('the next vacancy gets the next job id and shows its PTK\'s kind of hire (TRN)', $r['code'] === 200 && (int) substr($jobB, 4) === (int) substr($jobA, 4) + 1 && ($r['json']['data']['tipe_karyawan']['kode'] ?? '') === 'TRN', $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Editing the vacancy\n";
$later = date('Y-m-d', strtotime('+60 days'));
$r = call('PATCH', "/talent-requests/$trA/vacancy", ['tanggal_nonaktif' => $later, 'deskripsi' => 'Diperbarui']); $v = $r['json']['data']['vacancy'] ?? [];
check('HR edits the last day and the description', $r['code'] === 200 && ($v['tanggal_nonaktif'] ?? '') === $later && ($v['deskripsi'] ?? '') === 'Diperbarui' && ($v['job_id'] ?? '') === $jobA && ($v['kode_perusahaan'] ?? '') === 'B01', $r);
$r = call('PATCH', "/talent-requests/$trA/vacancy", ['kode_tipe_karyawan' => 'MHS']); check('the kind of hire cannot be edited on the vacancy (ignored, stays PMN); the posting date stays', $r['code'] === 200 && ($r['json']['data']['tipe_karyawan']['kode'] ?? '') === 'PMN' && ($r['json']['data']['tanggal_posting'] ?? '') === $today, $r);
$r = call('PUT', "/talent-requests/$trA/vacancy", ['tanggal_nonaktif' => date('Y-m-d', strtotime('-1 day'))]); check('a last day in the past -> 400', $r['code'] === 400 && isset($r['json']['data']['tanggal_nonaktif']), $r);
$r = call('PUT', "/talent-requests/$trA/vacancy", ['kode_perusahaan' => 'R02', 'job_id' => 'JOB-9999']); $v = $r['json']['data']['vacancy'] ?? [];
check('the company and the job id cannot be edited (ignored)', $r['code'] === 200 && ($v['kode_perusahaan'] ?? '') === 'B01' && ($v['job_id'] ?? '') === $jobA, $r);
$r = call('PUT', "/talent-requests/$trW/vacancy", ['deskripsi' => 'x']); check('editing a PTK that is not posted -> 409', $r['code'] === 409, $r);
$r = call('PUT', '/talent-requests/PTK0000000000/vacancy', ['deskripsi' => 'x']); check('editing an unknown PTK -> 404', $r['code'] === 404, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Vacancy list\n";
$r = call('GET', '/vacancy', null, false); check('without a token -> 401', $r['code'] === 401, $r);
$r = call('POST', '/apply', ['kode_talent_request' => $trA, 'kode_sumber_kandidat' => 'FRPORTAL', 'nama_depan' => 'Vera', 'nama_belakang' => 'Sim', 'no_hp' => '0811000000', 'email' => "vera.sim.$run@example.com",
	'kode_domisili' => $fx['prov'], 'tahun_pengalaman' => 2, 'tanggal_lahir' => '1995-01-01', 'pendidikan_terakhir' => 'S1', 'posisi_pengalaman' => 'Staff', 'cv' => file_of("$dir/cv.pdf", 'application/pdf')], false, true);
check('a candidate applies to the new PTK', $r['code'] === 200, $r);
$r = call('GET', "/vacancy?text=$jobA"); $rows = $items($r); $row = $rows[0] ?? [];
check('text by job id finds the vacancy with its details', $r['code'] === 200 && count($rows) === 1 && ($row['kode_talent_request'] ?? '') === $trA && ($row['status'] ?? '') === 'posted' && ($row['aktif'] ?? null) === true
	&& ($row['perusahaan']['kode'] ?? '') === 'B01' && !empty($row['group_company']['kode']) && !empty($row['business_unit']['kode']) && ($row['lokasi']['kode'] ?? '') === 'OF01-01' && !empty($row['lokasi']['grup']['kode'])
	&& ($row['recruiter']['nik'] ?? '') === '2099200002' && ($row['tanggal_aktif'] ?? '') === $today && ($row['tanggal_nonaktif'] ?? '') === $later
	&& ($row['tanggal_posting'] ?? '') === $today && ($row['tipe_karyawan']['kode'] ?? '') === 'PMN', $r);
check('the row shows the applicant count and the in-process count', ($row['applicants'] ?? -1) === 1 && ($row['in_process'] ?? -1) === 0, $r);
check('the list has paging info and only posted vacancies', isset($r['json']['meta']['total']) && array_filter($items(call('GET', '/vacancy?per_page=100')), fn($x) => empty($x['job_id'])) === []);
$r = call('GET', "/vacancy?aktif=1&text=$jobB"); check('aktif=1 lists the open vacancy', array_column($items($r), 'job_id') === [$jobB], $r);
$r = call('GET', "/vacancy?aktif=0&text=$jobB"); check('aktif=0 does not list it', $items($r) === [], $r);

// a PTK cancelled in ESS after posting closes its vacancy
cancelInEss($trB);
$r = call('GET', "/talent-requests/$trB"); check('cancelled in ESS after posting -> the PTK reads rejected, its vacancy not active', ($r['json']['data']['status'] ?? '') === 'rejected' && ($r['json']['data']['vacancy']['aktif'] ?? 1) === false, $r);
$r = call('GET', "/vacancy?aktif=0&text=$jobB"); check('and it moves to aktif=0 (still listed, status rejected)', array_column($items($r), 'job_id') === [$jobB] && ($items($r)[0]['status'] ?? '') === 'rejected', $r);
$r = call('GET', "/vacancy?aktif=1&text=$jobB"); check('and leaves aktif=1', $items($r) === [], $r);
$r = call('PUT', "/talent-requests/$trB/recruiter", ['nik_recruiter' => '2099200003']); check('writes on it are refused: recruiter -> 409', $r['code'] === 409, $r);
$r = call('PUT', "/talent-requests/$trB/vacancy", ['deskripsi' => 'x']); check('writes on it are refused: edit -> 409', $r['code'] === 409, $r);
$r = call('GET', '/talent-requests?per_page=100'); $after = $r['json']['status_count'] ?? [];
check('status_count moved with the new PTKs: posted >= 1, rejected >= 2', ($after['posted'] ?? 0) >= 1 && ($after['rejected'] ?? 0) >= 2, $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
