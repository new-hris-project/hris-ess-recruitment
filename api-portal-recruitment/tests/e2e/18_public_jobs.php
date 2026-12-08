<?php
// The public job vacancies of the career site (GET /jobs, GET /jobs/{jobId}), no login: what is listed (posted, open today,
// not cancelled, not confidential, may be advertised), the closed one still readable by its job id, plain JSON for any
// browser, and no internal fields. Seeds its own PTKs and vacancies with plain SQL (like suite 09), with job ids that
// follow TrnJobVacancyModel::nextJobId(), so later postings keep counting from there.
// Needs the migrations ..._000007_add_form_fields_to_trn_talent_request and fixtures/approval_chain.sql (dummy employees
// 2099200001..3). The token in <login.json> is not used: every call here is public.
// Usage: php tests/e2e/18_public_jobs.php <login.json>
require __DIR__ . '/bootstrap.php';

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
 * An approved PTK for slot 22 (Recruiter, location OF01-01) with the given form flags, and its vacancy: posted today
 * under B01 until $last (Y-m-d), recruiter 2099200002. Returns the vacancy's job id.
 */
function seedJob(string $kode, array $ptk, string $last, bool $canceled = false): string {
	$t = prefix() . 'talent_recruitment';
	$ptk += ['is_rahasia' => 0, 'is_diiklankan' => 1, 'kode_tipe_karyawan' => 'CON', 'durasi_bulan' => 12, 'pendidikan_minimum' => 'D4/S1', 'jurusan' => 'Psikologi',
		'pengalaman_minimum_tahun' => 2, 'kompetensi_wajib' => "Interview berbasis kompetensi\nKomunikasi yang baik", 'kompetensi_tambahan' => 'Rekrutmen massal'];
	db()->prepare("INSERT INTO $t.trn_talent_request (kode, id_struktur_organisasi_detail, tanggal_dibutuhkan, kategori_kebutuhan, alasan_permohonan, jumlah_kebutuhan,
			kode_tipe_karyawan, durasi_bulan, is_rahasia, is_diiklankan, pendidikan_minimum, jurusan, pengalaman_minimum_tahun, kompetensi_wajib, kompetensi_tambahan,
			aktif, canceled_by, canceled_at, created_at, created_by, updated_at, updated_by)
		VALUES (?, 22, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'penggantian', '[E2E] public jobs suite', 2, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, NOW(), '2099200001', NOW(), '2099200001')")
		->execute([$kode, $ptk['kode_tipe_karyawan'], $ptk['durasi_bulan'], $ptk['is_rahasia'], $ptk['is_diiklankan'], $ptk['pendidikan_minimum'], $ptk['jurusan'],
			$ptk['pengalaman_minimum_tahun'], $ptk['kompetensi_wajib'], $ptk['kompetensi_tambahan'], $canceled ? '2099200002' : null, $canceled ? date('Y-m-d H:i:s') : null]);
	foreach (['2099200002', '2099200003'] as $nik) {
		db()->prepare("INSERT INTO $t.trn_talent_request_approver (kode_talent_request, nik, id_struktur_organisasi_detail, approved_at, created_at, created_by, updated_at, updated_by) VALUES (?, ?, 22, NOW(), NOW(), '2099200001', NOW(), '2099200001')")
			->execute([$kode, $nik]);
	}
	db()->prepare("INSERT INTO $t.trn_talent_request_bahasa (kode_talent_request, bahasa, level_tertulis, level_lisan, created_at, updated_at) VALUES (?, 'English', 'Menengah', 'Dasar', NOW(), NOW())")->execute([$kode]);
	$next = (int) db()->query("SELECT COALESCE(MAX(CAST(SUBSTRING(job_id, 5) AS UNSIGNED)), 0) + 1 FROM $t.trn_job_vacancy WHERE job_id LIKE 'JOB-%'")->fetchColumn();
	$jobId = 'JOB-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
	db()->prepare("INSERT INTO $t.trn_job_vacancy (job_id, kode_talent_request, nik_recruiter, kode_perusahaan, deskripsi, tanggal_aktif, tanggal_nonaktif, posted_at, created_at, created_by, updated_at, updated_by)
		VALUES (?, ?, '2099200002', 'B01', ?, ?, ?, NOW(), NOW(), '2099200001', NOW(), '2099200001')")
		->execute([$jobId, $kode, "Ringkasan lowongan\n- Tugas satu\n- Tugas dua", min(date('Y-m-d'), $last), $last]);
	return $jobId;
}
/** A GET as a browser would send it (no Postman user agent), to see the body is not encrypted for anyone. */
function browserGet(string $path): array {
	$ch = curl_init(BASE . $path);
	curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0', 'Accept: application/json']]);
	$raw = curl_exec($ch);
	return ['code' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'json' => json_decode($raw, true), 'raw' => $raw];
}

$future = date('Y-m-d', strtotime('+30 days'));
$open = seedJob("PTKP{$run}1", [], $future);
$secret = seedJob("PTKP{$run}2", ['is_rahasia' => 1], $future);
$notAd = seedJob("PTKP{$run}3", ['is_diiklankan' => 0], $future);
$closed = seedJob("PTKP{$run}4", [], date('Y-m-d', strtotime('-1 day')));
$canceled = seedJob("PTKP{$run}5", [], $future, true);
$keys = ['job_id', 'kode_talent_request', 'posisi', 'department', 'lokasi', 'perusahaan', 'group_company', 'business_unit', 'tipe_karyawan', 'durasi_bulan',
	'jumlah_kebutuhan', 'tanggal_posting', 'tanggal_nonaktif', 'aktif', 'deskripsi', 'kualifikasi'];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== GET /jobs\n";
$r = browserGet('/jobs'); $rows = $r['json']['data'] ?? []; $ids = array_column($rows, 'job_id');
check('no token, a browser user agent: 200 with plain JSON (not encrypted)', $r['code'] === 200 && ($r['json']['success'] ?? null) === true && is_array($rows), $r);
check('every row has exactly the public keys (no recruiter, requester, approvers or counts)', $rows !== [] && array_filter($rows, fn($x) => array_keys($x) !== $keys) === [], $r);
check('the open vacancy is listed', in_array($open, $ids, true), $r);
check('confidential, not-advertised, closed and cancelled ones are not', array_intersect([$secret, $notAd, $closed, $canceled], $ids) === []);
check('newest first: the open one comes before every older job id', array_search($open, $ids, true) === 0 || array_filter(array_slice($ids, 0, array_search($open, $ids, true)), fn($id) => (int) substr($id, 4) < (int) substr($open, 4)) === []);
check('every listed row is active', array_filter($rows, fn($x) => $x['aktif'] !== true) === []);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== GET /jobs/{jobId}\n";
$r = browserGet("/jobs/$open"); $d = $r['json']['data'] ?? [];
check('the open vacancy by its job id', $r['code'] === 200 && ($d['job_id'] ?? '') === $open && ($d['aktif'] ?? null) === true && array_keys($d) === $keys, $r);
check('position, location with its group, city and province, company, group company and business unit', ($d['posisi']['nama'] ?? '') === 'Recruiter' && ($d['lokasi']['kode'] ?? '') === 'OF01-01'
	&& !empty($d['lokasi']['grup']['kode']) && ($d['lokasi']['kota']['kode'] ?? '') === 'JAKA' && ($d['lokasi']['provinsi']['kode'] ?? '') === 'DKI' && ($d['perusahaan']['kode'] ?? '') === 'B01' && !empty($d['group_company']['kode']) && !empty($d['business_unit']['kode']), $r);
check('kind of hire, duration, head count, dates and the ad text', ($d['tipe_karyawan']['kode'] ?? '') === 'CON' && ($d['durasi_bulan'] ?? null) === 12 && ($d['jumlah_kebutuhan'] ?? null) === 2
	&& ($d['tanggal_posting'] ?? '') === date('Y-m-d') && ($d['tanggal_nonaktif'] ?? '') === $future && ($d['deskripsi'] ?? '') === "Ringkasan lowongan\n- Tugas satu\n- Tugas dua", $r);
$k = $d['kualifikasi'] ?? [];
check('qualifications from the PTK form, with its languages', ($k['pendidikan_minimum'] ?? '') === 'D4/S1' && ($k['jurusan'] ?? '') === 'Psikologi' && ($k['pengalaman_minimum_tahun'] ?? null) == 2
	&& ($k['kompetensi_wajib'] ?? '') === "Interview berbasis kompetensi\nKomunikasi yang baik" && ($k['kompetensi_tambahan'] ?? '') === 'Rekrutmen massal'
	&& ($k['bahasa'] ?? []) === [['bahasa' => 'English', 'level_tertulis' => 'Menengah', 'level_lisan' => 'Dasar']], $r);
$r = browserGet("/jobs/$closed"); check('a closed vacancy is still readable, with aktif false', $r['code'] === 200 && ($r['json']['data']['aktif'] ?? null) === false, $r);
$r = browserGet("/jobs/$canceled"); check('a cancelled PTK\'s vacancy is readable, with aktif false', $r['code'] === 200 && ($r['json']['data']['aktif'] ?? null) === false, $r);
$r = browserGet("/jobs/$secret"); check('a confidential vacancy -> 404', $r['code'] === 404 && ($r['json']['success'] ?? null) === false, $r);
$r = browserGet("/jobs/$notAd"); check('a vacancy not to be advertised -> 404', $r['code'] === 404, $r);
$r = browserGet('/jobs/JOB-99999999'); check('an unknown job id -> 404', $r['code'] === 404, $r);
$r = browserGet('/jobs/PTK2026100001'); check('anything but a job id is not a route -> 404', $r['code'] === 404, $r);

// the open test vacancy would top the career site's list: close it again (yesterday as its last day)
db()->prepare('UPDATE ' . prefix() . 'talent_recruitment.trn_job_vacancy SET tanggal_nonaktif = DATE_SUB(CURDATE(), INTERVAL 1 DAY), tanggal_aktif = LEAST(tanggal_aktif, DATE_SUB(CURDATE(), INTERVAL 1 DAY)) WHERE job_id = ?')->execute([$open]);
$r = browserGet('/jobs'); check('after closing it, the open test vacancy is gone from the list', !in_array($open, array_column($r['json']['data'] ?? [], 'job_id'), true), $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
