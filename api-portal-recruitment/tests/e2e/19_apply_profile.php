<?php
// The public application with the whole Candidate Profile Form (docs/brief/forms/Candidate Profile Form.txt): the domicile
// list (GET /provinsi), the new fields of POST /apply (birth date, last education, position based on experience) and
// their rules, and what is stored in trn_applied_candidate. Every call is public; the token in <login.json> is not used.
// Needs the migration ..._000010_add_profile_fields_to_trn_applied_candidate. Leaves two applicants behind per run.
// Usage: php tests/e2e/19_apply_profile.php <login.json>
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
function stored(string $email): array {
	$q = db()->prepare('SELECT * FROM ' . prefix() . 'talent_recruitment.trn_applied_candidate WHERE email = ? ORDER BY created_at DESC LIMIT 1');
	$q->execute([$email]);
	return $q->fetch(PDO::FETCH_ASSOC) ?: [];
}

$apply = fn(array $fields) => call('POST', '/apply', [...[
	'kode_talent_request' => $fx['tr'], 'nama_depan' => 'Rina', 'nama_belakang' => 'Sim', 'no_hp' => '081234567890',
	'email' => "rina.sim.$run@example.com", 'tanggal_lahir' => '1996-04-12', 'kode_domisili' => 'RIAU', 'is_fresh_graduate' => 0,
	'pendidikan_terakhir' => 'S1', 'tahun_pengalaman' => 3, 'posisi_pengalaman' => 'Staff Rekrutmen', 'kode_sumber_kandidat' => 'LINKEDIN', 'cv' => file_of("$dir/cv.pdf", 'application/pdf'),
], ...$fields], false, true);
// a validation check with its own email: every /apply counts toward 5 an hour per email, refused ones too
$bad = fn(array $fields) => $apply([...$fields, 'email' => 'rina.v' . ($GLOBALS['badN'] = ($GLOBALS['badN'] ?? 0) + 1) . ".$run@example.com"]);
$errors = fn($r) => array_keys($r['json']['data'] ?? []);
$years = fn(int $n) => date('Y-m-d', strtotime("-$n years"));

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== GET /provinsi (the domicile options)\n";
$r = call('GET', '/provinsi', null, false); $rows = $r['json']['data'] ?? [];
check('no token: 200, the provinces of Indonesia as {kode, nama}', $r['code'] === 200 && count($rows) > 30 && array_filter($rows, fn($x) => array_keys($x) !== ['kode', 'nama']) === [], $r);
check('RIAU and DKI are there, a foreign one (AUCK, Auckland) is not', in_array('RIAU', array_column($rows, 'kode'), true) && in_array('DKI', array_column($rows, 'kode'), true) && !in_array('AUCK', array_column($rows, 'kode'), true), $r);
check('sorted by name', array_column($rows, 'nama') === (function ($n) { sort($n, SORT_STRING | SORT_FLAG_CASE); return $n; })(array_column($rows, 'nama')), $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== GET /source-info (the \"how did you hear about us\" options)\n";
$r = call('GET', '/source-info', null, false); $rows = $r['json']['data'] ?? [];
check('no token: 200, {kode, nama} rows', $r['code'] === 200 && $rows && array_filter($rows, fn($x) => array_keys($x) !== ['kode', 'nama']) === [], $r);
check('FR Job Portal, LinkedIn, JobStreet in this order; Glints/Kalibrr/Referral are not offered', array_column($rows, 'kode') === ['FRPORTAL', 'LINKEDIN', 'JOBSTREET'], $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== POST /apply: the new rules\n";
$r = $bad(['kode_sumber_kandidat' => null]); check('the source is required -> 400', $r['code'] === 400 && $errors($r) === ['kode_sumber_kandidat'], $r);
$r = $bad(['kode_sumber_kandidat' => 'NOPE']); check('an unknown source -> 400', $r['code'] === 400 && $errors($r) === ['kode_sumber_kandidat'], $r);
$r = $bad(['kode_sumber_kandidat' => 'GLINTS']); check('a source not offered on the portal (Glints) -> 400', $r['code'] === 400 && $errors($r) === ['kode_sumber_kandidat'], $r);
$r = $bad(['tanggal_lahir' => null, 'pendidikan_terakhir' => null, 'tahun_pengalaman' => null]);
check('birth date, last education and years of experience are required', $r['code'] === 400 && array_intersect(['tanggal_lahir', 'pendidikan_terakhir', 'tahun_pengalaman'], $errors($r)) === ['tanggal_lahir', 'pendidikan_terakhir', 'tahun_pengalaman'], $r);
$r = $bad(['pendidikan_terakhir' => 'S1/D4']); check('a last education outside SMA/SMK, D3, D4, S1, S2, S3 -> 400', $r['code'] === 400 && $errors($r) === ['pendidikan_terakhir'], $r);
$r = $bad(['tahun_pengalaman' => -1]); check('negative years of experience -> 400', $r['code'] === 400 && $errors($r) === ['tahun_pengalaman'], $r);
$r = $bad(['posisi_pengalaman' => null]); check('the position is required unless a fresh graduate -> 400', $r['code'] === 400 && $errors($r) === ['posisi_pengalaman'], $r);
$r = $bad(['posisi_pengalaman' => str_repeat('x', 101)]); check('a position longer than 100 -> 400', $r['code'] === 400 && $errors($r) === ['posisi_pengalaman'], $r);
$r = $bad(['tanggal_lahir' => date('Y-m-d', strtotime('-16 years'))]); check('younger than 17 -> 400', $r['code'] === 400 && $errors($r) === ['tanggal_lahir'], $r);
$r = $bad(['tanggal_lahir' => date('Y-m-d', strtotime('-67 years'))]); check('older than 65 -> 400', $r['code'] === 400 && $errors($r) === ['tanggal_lahir'], $r);
$r = $bad(['tanggal_lahir' => '12-04-1996']); check('a birth date not as Y-m-d -> 400', $r['code'] === 400 && $errors($r) === ['tanggal_lahir'], $r);
$r = $bad(['kode_domisili' => 'NOPE']); check('a domicile that is not a province code -> 400', $r['code'] === 400 && $errors($r) === ['kode_domisili'], $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== POST /apply: stored\n";
$r = $apply([]); $row = stored("rina.sim.$run@example.com");
check('Rina applies: 200', $r['code'] === 200, $r);
check('her birth date, last education, position and the rest are stored', ($row['tanggal_lahir'] ?? '') === '1996-04-12' && ($row['pendidikan_terakhir'] ?? '') === 'S1'
	&& ($row['posisi_pengalaman'] ?? '') === 'Staff Rekrutmen' && ($row['kode_domisili'] ?? '') === 'RIAU' && (float) ($row['tahun_pengalaman'] ?? -1) === 3.0 && (int) ($row['is_fresh_graduate'] ?? 1) === 0
	&& ($row['status'] ?? '') === 'applied' && !empty($row['cv_url']), $row);
check('her source (LinkedIn) is stored', ($row['kode_sumber_kandidat'] ?? '') === 'LINKEDIN', $row);
$r = $apply([]); check('the same email again for the same PTK -> 409', $r['code'] === 409, $r);
$r = $apply(['email' => "fajar.sim.$run@example.com", 'nama_depan' => 'Fajar', 'is_fresh_graduate' => 1, 'tahun_pengalaman' => 0, 'posisi_pengalaman' => '', 'pendidikan_terakhir' => 'SMA/SMK']);
$row = stored("fajar.sim.$run@example.com");
check('a fresh graduate applies with 0 years of experience and no position', $r['code'] === 200 && ($row['posisi_pengalaman'] ?? 'x') === null && (float) ($row['tahun_pengalaman'] ?? -1) === 0.0 && ($row['pendidikan_terakhir'] ?? '') === 'SMA/SMK' && (int) ($row['is_fresh_graduate'] ?? 0) === 1, $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
