<?php
// Shared setup and helpers for the end-to-end suites in this folder. They call a running API over HTTP and write
// real rows to the database it points at (the shared dummy server), so every run leaves test data behind.
// Usage: php tests/e2e/<suite>.php <login.json>   (see README.md)
if ($argc < 2) { fwrite(STDERR, "Usage: php {$argv[0]} <login.json>\n"); exit(2); }
$bearer = json_decode(file_get_contents($argv[1]), true)['remember_token'] ?? null;
if (!$bearer) { fwrite(STDERR, "No remember_token in {$argv[1]}\n"); exit(2); }
date_default_timezone_set('Asia/Jakarta'); // same as the app; PHP's CLI default is UTC
define('BASE', rtrim(getenv('E2E_BASE_URL') ?: 'http://127.0.0.1:8123/api', '/'));
define('LOGIN_BASE', rtrim(getenv('E2E_LOGIN_URL') ?: 'http://127.0.0.1:8124/api', '/')); // api-recruitment-login
$run = date('His'); // makes emails and master codes unique per run

// Fixtures on the dummy server: an open talent request, a province, the logged-in HR NIK (also the assessor and
// every offering role while config/recruitment.php is empty) and a second NIK for the user interviewer.
// 'tr' is only a default: pick() files its own PTK per step list (processPtk()).
$fx = [
	'tr' => getenv('E2E_TALENT_REQUEST') ?: 'PTK2026100001',
	'prov' => getenv('E2E_PROVINSI') ?: 'MAKKAH',
	'hr' => getenv('E2E_HR_NIK') ?: '9900000004',
	'user' => getenv('E2E_USER_NIK') ?: '9900000010',
];

// Throwaway upload files, generated so nothing binary lives in the repo.
$dir = sys_get_temp_dir() . '/portal-recruitment-e2e';
@mkdir($dir, 0777, true);
file_put_contents("$dir/cv.pdf", base64_decode('JVBERi0xLjQKMSAwIG9iajw8L1R5cGUvQ2F0YWxvZy9QYWdlcyAyIDAgUj4+ZW5kb2JqCjIgMCBvYmo8PC9UeXBlL1BhZ2VzL0tpZHNbXS9Db3VudCAwPj5lbmRvYmoKdHJhaWxlcjw8L1Jvb3QgMSAwIFI+PgolJUVPRgo='));
file_put_contents("$dir/cv.txt", "not a pdf\n");
file_put_contents("$dir/ktp.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
$pass = 0; $fail = 0;

/** $auth: true = HR's token, false = none, a string = that bearer (a candidate token from portalLogin()). */
function call($method, $path, $body = null, $auth = true, $multipart = false, $base = BASE) {
	global $bearer;
	$given = $body;
	$ch = curl_init($base . $path);
	$h = ['User-Agent: PostmanRuntime/7.0', 'Accept: application/json'];
	if ($auth !== false) $h[] = 'Authorization: Bearer ' . (is_string($auth) ? $auth : $bearer);
	if ($body !== null && !$multipart) { $h[] = 'Content-Type: application/json'; $body = json_encode($body); }
	curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_HEADER => true]);
	if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
	$raw = curl_exec($ch);
	$headers = substr($raw, 0, curl_getinfo($ch, CURLINFO_HEADER_SIZE));
	$content = substr($raw, curl_getinfo($ch, CURLINFO_HEADER_SIZE));
	$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
	// POST /apply allows 30 a minute per IP: a long run waits for the minute to end and tries once more (an hour's wait, the
	// per-email limit, is returned as is)
	if ($code === 429 && preg_match('/^Retry-After:\s*(\d+)/mi', $headers, $m) && (int) $m[1] <= 70 && !isset($GLOBALS['e2eRetrying'])) {
		echo "        (429, waiting {$m[1]} s)\n";
		sleep((int) $m[1] + 1);
		$GLOBALS['e2eRetrying'] = true;
		try { return call($method, $path, $given, $auth, $multipart, $base); } finally { unset($GLOBALS['e2eRetrying']); }
	}
	return ['code' => $code, 'json' => json_decode($content, true), 'raw' => $content, 'headers' => $headers];
}
function check($label, $ok, $r = null) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	$extra = (!$ok && $r) ? '  -> ' . $r['code'] . ' ' . substr($r['raw'], 0, 400) : '';
	echo ($ok ? '  PASS ' : '  FAIL ') . $label . $extra . "\n";
}
/** A call to the candidate login service (api-recruitment-login). */
function loginCall($method, $path, $body = null, $auth = false) {
	return call($method, $path, $body, $auth, false, LOGIN_BASE);
}
/**
 * HR generates the candidate's Portal 2 account, the candidate logs in and replaces the temporary password.
 * Returns the candidate's token for the /portal routes.
 */
function portalLogin($cand) {
	$r = call('POST', "/candidates/$cand/account");
	check("HR generates $cand's portal account", $r['code'] === 200 && !empty($r['json']['data']['password']), $r);
	$email = $r['json']['data']['email'] ?? ''; $temp = $r['json']['data']['password'] ?? '';
	$r = loginCall('POST', '/candidate/login', ['email' => $email, 'password' => $temp]);
	$token = $r['json']['data']['token'] ?? '';
	$r = loginCall('POST', '/candidate/change-password', ['old_password' => $temp, 'new_password' => 'Sim12345', 'new_password_confirmation' => 'Sim12345'], $token);
	check("$cand logs in and changes the password", $r['code'] === 200, $r);
	return $token;
}
function file_of($path, $type) { return new CURLFile($path, $type, basename($path)); }
/** "status / status_rekrutmen | step:progress ..."; steps are every step of the process (onboarding, always last, included). */
function state($cand) {
	$c = call('GET', "/candidates/$cand")['json']['data'] ?? [];
	$p = call('GET', "/candidates/$cand/process")['json']['data'] ?? [];
	$s = [];
	foreach ($p['stages'] ?? [] as $stage) foreach ($stage['steps'] as $step) $s[] = $step;
	$steps = implode('  ', array_map(fn($x) => "{$x['tahapan']}:{$x['progress']}", $s));
	echo "        state: status={$c['status']}  status_rekrutmen={$c['status_rekrutmen']}  tahap=" . ($p['tahap'] ?? '-') . "  confirmed_at=" . ($c['confirmed_at'] ?? '-') . "  | $steps\n";
	return ['status' => $c['status'] ?? null, 'rek' => $c['status_rekrutmen'] ?? null, 'tahap' => $p['tahap'] ?? null, 'steps' => array_column($s, 'progress', 'tahapan')];
}

// Database access for the fixtures the suites set up themselves (this project's .env). A new connection each time: the dummy
// server drops idle ones while a suite waits on HTTP calls.
function e2eDb(): PDO {
	$env = [];
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^([A-Z_]+)=(.*)$/', trim($line), $m)) $env[$m[1]] = trim($m[2], "\"'");
	}
	return new PDO("mysql:host={$env['DB_HOST']};port=" . ($env['DB_PORT'] ?? 3306) . ';charset=utf8mb4', $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
function e2eRun(string $sql, array $args = []): void { e2eDb()->prepare($sql)->execute($args); }
function e2eRows(string $sql, array $args = []): array { $s = e2eDb()->prepare($sql); $s->execute($args); return $s->fetchAll(PDO::FETCH_ASSOC); }
function e2eTr(): string {
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) if (preg_match('/^DB_PREFIX=(.*)$/', trim($line), $m)) return trim($m[1], "\"'") . 'talent_recruitment';
	return 'talent_recruitment';
}
/**
 * Makes sure the HR login holds a slot of the recruitment tree today (a PTK's recruiter must, and Accept / the bulk PKWTT are the
 * recruiter's): when it holds none, a new assignment to the tree's root slot is inserted and deleted again when the suite ends (also on
 * a crash). A row that is already there is never touched. Slot 17 is `recruitment.recruiter_root_so_detail_id` (dummy server).
 */
function e2eEnsureRecruiterSlot(string $nik, int $slot = 17): void {
	$tr = e2eHrTrn() . '.trn_struktur_organisasi';
	$held = e2eRows("SELECT COUNT(*) c FROM $tr WHERE nik = ? AND id_so_detail = ? AND start_date <= CURDATE() AND (end_date IS NULL OR end_date > CURDATE())", [$nik, $slot])[0]['c'];
	if ((int) $held > 0) return;
	e2eRun("INSERT INTO $tr (id_so_detail, nik, start_date, end_date, created_at, updated_at) VALUES (?, ?, CURDATE(), NULL, NOW(), NOW())", [$slot, $nik]);
	$id = (int) e2eRows("SELECT MAX(id) m FROM $tr WHERE nik = ? AND id_so_detail = ? AND end_date IS NULL", [$nik, $slot])[0]['m'];
	register_shutdown_function(fn() => e2eRun("DELETE FROM $tr WHERE id = ?", [$id]));
	echo "(the login held no recruiter slot: assignment $id to slot $slot added for this run)\n";
}

/** A value of this project's .env, or null. */
function e2eEnv(string $key): ?string {
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) if (preg_match('/^' . $key . '=(.*)$/', trim($line), $m)) return trim($m[1], "\"'");
	return null;
}
/** The HR master / transaction schemas, with the DB prefix (the API's resolve('db_prefix') . resolve('db_hr_master')). */
function e2eHrMaster(): string { return (e2eEnv('DB_PREFIX') ?? '') . e2eEnv('DB_HR_MASTER_DATABASE'); }
function e2eHrTrn(): string { return (e2eEnv('DB_PREFIX') ?? '') . e2eEnv('DB_HR_TRANSAKSI_DATABASE'); }

/**
 * Gives an onboarding an accepted offer made with SQL (a passed offering with one proposal carrying the terms and the salary), so
 * its letter has a basic salary: the full offering flow is suite 04's. The terms are the proposal's from then on.
 * `$gaji` null leaves the salary empty. Returns the proposal id.
 */
function e2eSeedOffer(string $cand, int $onboarding, string $tipe, ?string $gaji = '10000000', ?string $tp = '2500000', ?int $months = null): int {
	global $terms, $today;
	$t = e2eTr();
	e2eRun("INSERT INTO $t.trn_offering (kode_candidate, status, closed_at) VALUES (?, 'passed', NOW())", [$cand]);
	$offering = (int) e2eRows("SELECT id FROM $t.trn_offering WHERE kode_candidate = ? ORDER BY id DESC LIMIT 1", [$cand])[0]['id'];
	e2eRun("INSERT INTO $t.trn_offering_proposal (id_offering, versi, status, kode_perusahaan, kode_posisi, kode_tingkat_jabatan, kode_tipe_karyawan,
		durasi_kontrak_bulan, kode_lokasi, nik_atasan, tanggal_bergabung, gaji_pokok, tunjangan_prestasi) VALUES (?, 1, 'accepted', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
		[$offering, $terms['kode_perusahaan'], $terms['kode_posisi'], $terms['kode_tingkat_jabatan'], $tipe, $months, $terms['kode_lokasi'], $terms['nik_atasan'], $today, $gaji, $tp]);
	e2eRun("UPDATE $t.trn_onboarding SET id_offering = ? WHERE id = ?", [$offering, $onboarding]);

	return (int) e2eRows("SELECT id FROM $t.trn_offering_proposal WHERE id_offering = ?", [$offering])[0]['id'];
}

/**
 * The suites' own fixed master rows, so a run adds nothing to HR's dropdowns: found by name / kode and reused (made active again
 * if a master suite left it inactive), created only when missing. Named "[E2E] ..." so HR can tell them apart.
 */
function e2eKriteria(): int {
	$t = e2eTr();
	$row = e2eRows("SELECT id, aktif FROM $t.mst_interview_kriteria WHERE header = '[E2E] Kriteria' ORDER BY id LIMIT 1")[0] ?? null;
	if ($row) {
		if (!(int) $row['aktif']) e2eRun("UPDATE $t.mst_interview_kriteria SET aktif = 1 WHERE id = ?", [$row['id']]);
		return (int) $row['id'];
	}
	return call('POST', '/interview-kriteria', ['header' => '[E2E] Kriteria', 'deskripsi' => 'Test fixture of the e2e suites.'])['json']['data']['id'] ?? 0;
}
/** A fixed reason (kode is the key), created when missing and made active again. */
function e2eAlasan(string $kode, string $nama, string $kategori = 'umum'): string {
	$t = e2eTr();
	if (e2eRows("SELECT kode FROM $t.mst_alasan WHERE kode = ?", [$kode])) {
		e2eRun("UPDATE $t.mst_alasan SET aktif = 1 WHERE kode = ?", [$kode]);
		return $kode;
	}
	$r = call('POST', '/alasan', ['kode' => $kode, 'nama' => $nama, 'kategori' => $kategori]);
	return $r['code'] === 200 ? $kode : '';
}
/** Deactivates master rows a suite created to test the master screens (nothing is deleted: tests may still point at them). */
function e2eDeactivate(string $table, string $key, array $values): void {
	$values = array_values(array_filter($values, fn($v) => $v !== '' && $v !== 0 && $v !== null));
	if (!$values) return;
	$t = e2eTr();
	e2eRun("UPDATE $t.$table SET aktif = 0 WHERE $key IN (" . implode(',', array_fill(0, count($values), '?')) . ')', $values);
}

/**
 * The default form template and its active forms by kind: ['kode' => 'RFT001', 'forms' => ['cnb_form' => 'RFM003', ...]]. A recruitment
 * template picks a form template and puts forms (by kode) on its steps; the suites say the kind (`cnb_form`).
 */
function formTemplate(): array {
	static $found = null;
	if ($found) return $found;
	$list = call('GET', '/recruitment-form-templates/dropdown')['json']['data'] ?? [];
	$default = array_values(array_filter($list, fn($x) => $x['is_default'] ?? false))[0] ?? ($list[0] ?? []);
	$forms = [];
	foreach ($default['forms'] ?? [] as $form) if (!empty($form['jenis_form']) && ($form['aktif'] ?? false)) $forms[$form['jenis_form']] = $form['kode'];
	return $found = ['kode' => $default['kode'] ?? '', 'forms' => $forms];
}

/**
 * An open PTK whose recruitment template has these steps, all in stage 1 (parallel, the old "no order" step list) and onboarding
 * alone in stage 2 (every template ends with it). $forms: [step => [jenis_form, ...]]. `document_administration` in the list is
 * the administration form, put on the first other step (screening when there is none). `$forms['_ptk'] = 'x'` asks for a PTK (and template)
 * of its own for the same steps, e.g. a second candidate that must not share the first one's PTK. Each step list gets its own E2E template
 * and PTK once per run: the template has the logged-in HR as its recruiter (so candidates picked on the PTK get it), the PTK filed on slot 76 (`E2E_PTK_SLOT`) and
 * approved with SQL (so the next one can be filed). Needs fixtures/ptk_approvers.sql and approval_chain.sql.
 */
function processPtk(array $tahapan, array $forms = []): string {
	static $made = [];
	global $run, $fx;
	$steps = array_values(array_diff(array_unique($tahapan), ['onboarding', 'document_administration']));
	if (in_array('document_administration', $tahapan, true)) {
		if (!$steps) $steps = ['screening'];
		$forms[$steps[0]] = array_values(array_unique([...($forms[$steps[0]] ?? []), 'administration_form']));
	}
	$key = json_encode([$steps, $forms]);
	// a candidate gets the template of the PTK's recruiter (since 2026-10-27): the logged-in HR is the recruiter of every E2E PTK, so
	// the template they are on is moved to this step list's each time it is used
	if (isset($made[$key])) {
		call('PUT', "/recruitment-templates/{$made[$key]['template']}", ['recruiters' => [$fx['hr']]]);
		return $made[$key]['ptk'];
	}

	// since the form templates (2026-10-27) a recruitment template picks a form template and puts its forms (kode_form) on steps
	$kodeForms = fn(array $kinds) => array_map(fn($jenis) => formTemplate()['forms'][$jenis] ?? $jenis, $kinds);
	$rows = array_map(fn($step) => ['tahapan' => $step, 'urutan' => 1, 'forms' => $kodeForms($forms[$step] ?? [])], $steps);
	$rows[] = ['tahapan' => 'onboarding', 'urutan' => 2, 'forms' => $kodeForms($forms['onboarding'] ?? [])];
	$r = call('POST', '/recruitment-templates', ['nama' => 'E2E ' . implode('+', $steps) . ($forms['_ptk'] ?? '') . " $run",'kode_form_template' => formTemplate()['kode'], 'recruiters' => [$fx['hr']], 'steps' => $rows]);
	$template = $r['json']['data']['kode'] ?? '';
	if (!$template) { check('fixture: E2E template for [' . implode(', ', $steps) . ']', false, $r); return ''; }

	// the slot the fixture PTKs are filed on: one whose parent has someone eligible above it under the company rule (2026-11-09: 2
	// grade-group letters above the parent, group I never approves). Slot 77 (parent in group G) has nobody; 76 sits under 77.
	$t = e2eTr(); $slot = (int) (getenv('E2E_PTK_SLOT') ?: 76);
	e2eRun("UPDATE $t.trn_talent_request r SET canceled_at = NOW(), canceled_by = '2099200001' WHERE id_struktur_organisasi_detail = ? AND canceled_at IS NULL AND alasan_permohonan <> '[E2E] fixture PTK'
		AND (SELECT COUNT(*) FROM $t.trn_talent_request_approver ap WHERE ap.kode_talent_request = r.kode AND ap.approved_at IS NOT NULL) < 2", [$slot]);
	$r = call('POST', '/talent-requests', [
		'id_struktur_organisasi_detail' => $slot, 'tanggal_dibutuhkan' => date('Y-m-d', strtotime('+30 days')), 'kategori_kebutuhan' => 'penambahan',
		'alasan_kebutuhan' => 'posisi_baru', 'alasan_permohonan' => '[E2E] fixture PTK', 'kode_tipe_karyawan' => 'PMN',
		'is_dianggarkan' => true, 'is_rahasia' => false, 'is_diiklankan' => true, 'pengalaman_minimum_tahun' => 0,
	]);
	$kode = $r['json']['data']['kode'] ?? '';
	if (!$kode) { check("fixture: PTK on slot $slot", false, $r); return ''; }
	e2eRun("UPDATE $t.trn_talent_request_approver SET approved_at = NOW() WHERE kode_talent_request = ?", [$kode]);
	$r = call('PUT', "/talent-requests/$kode/recruiter", ['nik_recruiter' => $fx['hr']]);
	if ($r['code'] !== 200) { check('fixture: the logged-in HR is the recruiter of the PTK', false, $r); return ''; }
	// candidates can only apply to a posted vacancy (needs the logged-in HR to hold the Talent Management Manager slot)
	$r = call('POST', "/talent-requests/$kode/vacancy", ['kode_perusahaan' => 'B01', 'tanggal_nonaktif' => date('Y-m-d', strtotime('+30 days'))]);
	if ($r['code'] !== 200) { check('fixture: the vacancy of the PTK is posted', false, $r); return ''; }

	$made[$key] = ['ptk' => $kode, 'template' => $template];
	return $kode;
}

/**
 * Apply, shortlist and pick into a process with these steps (see processPtk(); onboarding is added at the end); returns the
 * candidate kode. $extra goes into the application; $forms puts forms on steps.
 */
function pick($name, $tahapan, $extra = [], $forms = []) {
	global $fx, $run, $dir;
	$ptk = processPtk($tahapan, $forms);
	$r = call('POST', '/apply', [
		'kode_talent_request' => $ptk, 'kode_sumber_kandidat' => 'FRPORTAL', 'nama_depan' => $name, 'nama_belakang' => 'Sim', 'no_hp' => '0811000000',
		'email' => strtolower($name) . ".sim.$run@example.com", 'kode_domisili' => $fx['prov'], 'tahun_pengalaman' => 2, 'tanggal_lahir' => '1995-01-01', 'pendidikan_terakhir' => 'S1', 'posisi_pengalaman' => 'Staff',
		'cv' => file_of("$dir/cv.pdf", 'application/pdf'),
		...$extra,
	], false, true);
	check("$name applies (POST /apply)", $r['code'] === 200, $r);
	$acand = $r['json']['data']['kode'] ?? '';
	$r = call('PATCH', "/applied-candidates/$acand", ['status' => 'shortlisted']); check("HR shortlists $acand", $r['code'] === 200, $r);
	$r = call('POST', '/candidates', ['kode_applied_candidate' => $acand]);
	check("HR picks $name into [" . implode(', ', $tahapan) . '] + onboarding', $r['code'] === 200 && count($r['json']['data']['stages'] ?? []) === 2, $r);
	return $r['json']['data']['kode'] ?? '';
}
/** The MSS side of a screening approval: /internal/* with the X-Internal-Key header (E2E_INTERNAL_KEY = the server's INTERNAL_API_KEY). */
function internalCall($method, $path, $body = null) {
	$ch = curl_init(BASE . $path);
	$h = ['User-Agent: e2e', 'Accept: application/json', 'X-Internal-Key: ' . (getenv('E2E_INTERNAL_KEY') ?: 'e2e-internal-key')];
	if ($body !== null) { $h[] = 'Content-Type: application/json'; $body = json_encode($body); }
	curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h]);
	if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
	$raw = curl_exec($ch);
	return ['code' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'json' => json_decode($raw, true), 'raw' => (string) $raw];
}
/** NIK of the review's approval 2 (the top PTK approver): its approval passes screening at once (spec 2026-11-21-screening-approval-levels). */
function topReviewer(array $review): string {
	foreach ($review['users'] ?? [] as $u) if (($u['level'] ?? 0) === 2) return $u['nik'];
	return $review['users'][0]['nik'] ?? '';
}
/**
 * HR's Pass on screening, then the top PTK user (approval 2) approves it in MSS (spec 2026-11-04-screening-user-approval): since then
 * Pass only sends the CV to the users. Returns the approve answer's process (GET /steps), like the old Pass answered.
 */
function passScreening($cand, $label = 'screening') {
	$r = call('POST', "/candidates/$cand/steps/screening/result", ['hasil' => 'passed']);
	$review = $r['json']['data']['screening_review'] ?? [];
	check("HR passes $label: sent to the PTK users (pending)", $r['code'] === 200 && ($review['status'] ?? '') === 'pending', $r);
	$nik = topReviewer($review);
	$a = internalCall('POST', '/internal/screening-reviews/' . ($review['id'] ?? 0) . '/approve', ['nik' => $nik]);
	check("a PTK user approves $label in MSS", $a['code'] === 200 && ($a['json']['data']['status'] ?? '') === 'approved', $a);
	$p = call('GET', "/candidates/$cand/steps");
	return $p['json']['data'] ?? [];
}
/** Joint interview where the user says lanjut. */
function passInterview($cand) {
	global $fx, $run;
	$r = call('PATCH', "/candidates/$cand", ['status' => 'waiting_user_review']); check('HR sends the CV to the user (waiting_user_review)', $r['code'] === 200, $r);
	$r = call('POST', '/interviews', ['kode_candidate' => $cand, 'waktu_mulai' => date('Y-m-d H:i:s', strtotime('+1 hour')), 'lokasi' => 'Ruang A']);
	check('HR schedules the interview', $r['code'] === 200, $r);
	$iv = $r['json']['data']['id'] ?? 0;
	call('POST', "/interviews/$iv/interviewers", ['nik' => $fx['hr'], 'peran' => 'hr']);
	call('POST', "/interviews/$iv/interviewers", ['nik' => $fx['user'], 'peran' => 'user']);
	$kr = e2eKriteria();
	state($cand);
	$r = call('PATCH', "/interviews/$iv", ['status' => 'done']); check('interview marked done', $r['code'] === 200, $r);
	$r = call('POST', "/interviews/$iv/scores", ['nik' => $fx['hr'], 'kode_kriteria' => $kr, 'skor' => 4]); check('HR scores 4/5', $r['code'] === 200, $r);
	$r = call('POST', "/interviews/$iv/scores", ['nik' => $fx['user'], 'kode_kriteria' => $kr, 'skor' => 5]); check('user scores 5/5', $r['code'] === 200, $r);
	$r = call('PATCH', "/interviews/$iv/interviewers/{$fx['user']}", ['rekomendasi' => 'lanjut']); check('user recommends lanjut', $r['code'] === 200, $r);
	return $iv;
}

/**
 * The candidate's C&B form (a template form, /portal/cnb) filled in as a fresh graduate (nothing current, no pay slips), submitted,
 * and confirmed by HR with the form review. Needs `cnb_form` on a step of the candidate's process (pick(..., [step => ['cnb_form']])).
 * Returns true when the form ended up confirmed.
 */
function cnbConfirmed($cand, $token): bool {
	$r = call('PUT', '/portal/cnb', ['kode_tipe_ptkp' => 'TK/0', 'thp_diharapkan' => 6000000, 'items' => [['kode_komponen' => 'gaji_pokok', 'sisi' => 'expected', 'basis' => 'gross', 'jumlah' => 6500000]]], $token);
	if ($r['code'] !== 200) return false;
	$r = call('POST', '/portal/cnb/submit', null, $token);
	if ($r['code'] !== 200) return false;
	$r = call('POST', "/candidates/$cand/forms/cnb_form/review", ['keputusan' => 'confirmed', 'submitted_at' => $r['json']['data']['submitted_at'] ?? '']);
	return $r['code'] === 200;
}

/**
 * Give the candidate of an offer version a finished C&B proposal (suite 37 covers the real endpoints): the submit gate (POST .../submit
 * lists `cnb` as missing without it) takes the candidate's latest C&B proposal, which must be calculated and not yet used by a
 * submitted version (409 otherwise). So: keep the latest one when it is calculated and unused, else save the next version.
 * Written with SQL, so it does not depend on the payroll rows or rates, or on the access keys of the login.
 * Call it before every submit of a proposal in the other suites ($proposalId = the offer version's id).
 */
function sheetDone($proposalId): void {
	$t = e2eTr();
	$cand = e2eRows("SELECT o.kode_candidate FROM $t.trn_offering_proposal p JOIN $t.trn_offering o ON o.id = p.id_offering WHERE p.id = ?", [$proposalId])[0]['kode_candidate'] ?? null;
	if (!$cand) return;
	$latest = e2eRows("SELECT c.id, c.dihitung_at, (SELECT COUNT(*) FROM $t.trn_offering_proposal p WHERE p.id_cnb_proposal = c.id) AS used
		FROM $t.trn_cnb_proposal c WHERE c.kode_candidate = ? ORDER BY c.versi DESC LIMIT 1", [$cand])[0] ?? null;
	if ($latest && $latest['dihitung_at'] && !(int) $latest['used']) return;
	$versi = (int) (e2eRows("SELECT MAX(versi) AS m FROM $t.trn_cnb_proposal WHERE kode_candidate = ?", [$cand])[0]['m'] ?? 0) + 1;
	e2eRun("INSERT INTO $t.trn_cnb_proposal (kode_candidate, versi, kode_template_gaji, kode_bpjs_tk, kode_bpjs_kes, kode_tipe_ptkp, tanggal_berlaku, hasil, dihitung_at, created_at)
		VALUES (?, ?, 'TG001', 'ESTATE', 'BK001', 'TK/0', CURDATE(), '{}', NOW(), NOW())", [$cand, $versi]);
}
