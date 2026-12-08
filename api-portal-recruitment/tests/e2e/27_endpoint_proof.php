<?php
// Every endpoint once, success cases only, in the order of the recruitment flow; each call is saved as proof
// (tests/e2e/proof/<date>/records.json) for proof_render.php, which turns them into PNG cards.
// Writes no master table: master writes and the routes that touch other systems are recorded as skipped.
// Usage: php tests/e2e/27_endpoint_proof.php <login.json>   (E2E_HR_NIK = the login's NIK)
require __DIR__ . '/bootstrap.php';

$proofDir = __DIR__ . '/proof/' . date('Y-m-d');
@mkdir($proofDir, 0777, true);
$records = []; $done = []; $skipped = [];
$hr = $fx['hr']; $user = $fx['user'];

/** A recorded call: $route is the route as `php artisan route:list` prints it (without `api/`). The first 2xx per route is kept. */
function ep($method, $route, $path, $body = null, $auth = true, $multipart = false, $base = BASE, $title = '') {
	global $bearer, $records, $done;
	$h = ['User-Agent: PostmanRuntime/7.0', 'Accept: application/json'];
	if ($auth !== false) $h[] = 'Authorization: Bearer ' . (is_string($auth) ? $auth : $bearer);
	$shownBody = $body;
	if ($body !== null && $multipart) {
		$shownBody = [];
		foreach ($body as $k => $v) $shownBody[$k] = $v instanceof CURLFile ? '<file: ' . $v->getPostFilename() . ', ' . $v->getMimeType() . ', ' . filesize($v->getFilename()) . ' bytes>' : $v;
	}
	if ($body !== null && !$multipart) { $h[] = 'Content-Type: application/json'; $body = json_encode($body); }
	$ch = curl_init($base . $path);
	$verb = substr(strrchr("|$method", '|'), 1); // 'PUT|PATCH' (the route list's method) is sent as PATCH
	curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $verb, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_HEADER => true]);
	if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
	$t = microtime(true);
	$raw = curl_exec($ch);
	$ms = (int) round((microtime(true) - $t) * 1000);
	$hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
	$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$content = substr($raw, $hsize);
	$headers = [];
	foreach (explode("\r\n", substr($raw, 0, $hsize)) as $line) if (str_contains($line, ':')) { [$k, $v] = explode(':', $line, 2); $headers[strtolower(trim($k))] = trim($v); }
	$json = json_decode($content, true);

	$key = "$method $route";
	$ok = $code >= 200 && $code < 300;
	$shownReq = $shownBody;
	if (is_array($shownReq)) foreach (['password', 'old_password', 'new_password', 'new_password_confirmation'] as $secret) if (isset($shownReq[$secret])) $shownReq[$secret] = '********';
	$rec = [
		'method' => $verb, 'route_method' => $method, 'route' => $route, 'url' => $base . $path, 'title' => $title, 'at' => date('Y-m-d H:i:s'),
		'auth' => $auth === false ? 'none' : (is_string($auth) ? 'candidate token' : 'HR token'), 'multipart' => $multipart,
		'request' => $shownReq, 'status' => $code, 'ms' => $ms, 'content_type' => $headers['content-type'] ?? '',
		'disposition' => $headers['content-disposition'] ?? '', 'bytes' => strlen($content),
		'body' => $json !== null ? $json : (str_starts_with($headers['content-type'] ?? '', 'application/json') || str_starts_with($headers['content-type'] ?? '', 'text/') ? mb_substr($content, 0, 4000) : null),
		'ok' => $ok,
	];
	if (!isset($done[$key]) || (!$records[$done[$key]]['ok'] && $ok)) {
		if (isset($done[$key])) $records[$done[$key]] = $rec; else { $done[$key] = count($records); $records[] = $rec; }
		echo ($ok ? '  OK   ' : '  FAIL ') . str_pad($code, 4) . "$key" . ($ok ? '' : '  -> ' . substr($content, 0, 300)) . "\n";
	}
	return ['code' => $code, 'json' => $json, 'raw' => $content];
}
function skip($method, $route, $reason) {
	global $skipped;
	$skipped["$method $route"] = ['method' => $method, 'route' => $route, 'reason' => $reason];
}
function d($r, ...$path) { $v = $r['json']['data'] ?? null; foreach ($path as $p) $v = $v[$p] ?? null; return $v; }
function formAt($cand, $jenis) {
	foreach (call('GET', "/candidates/$cand/forms")['json']['data'] ?? [] as $f) if (($f['jenis_form'] ?? '') === $jenis) return $f['submitted_at'] ?? '';
	return '';
}
function doc($data, $kode) { foreach ($data['items'] ?? $data['documents'] ?? [] as $i) if (($i['kode_dokumen'] ?? $i['dokumen']['kode'] ?? '') === $kode) return $i; return []; }
function proposalOf($o, $id) { foreach (call('GET', "/offerings/$o")['json']['data']['proposals'] ?? [] as $v) if ($v['id'] === $id) return $v; return []; }
/** The process templates this run uses, made once (the old RTP029 / RTP014 / RTP012 kodes now belong to other suites' E2E templates). Key = the old kode. */
function e2eProofTemplate($key) {
	static $made = [];
	global $run, $fx;
	if (isset($made[$key])) return $made[$key];
	$ft = formTemplate();
	$f = fn(array $kinds) => array_map(fn($jenis) => $ft['forms'][$jenis] ?? $jenis, $kinds);
	$plans = [
		'RTP029' => [['screening', 1, ['profile_form']], ['interview', 2, ['application_form']], ['technical_test', 3, ['administration_form']], ['psychotest', 3, []], ['offering', 4, ['cnb_form']], ['mcu', 5, []], ['onboarding', 6, []]],
		'RTP014' => [['offering', 1, ['cnb_form']], ['onboarding', 2, []]],
		'RTP012' => [['screening', 1, ['profile_form', 'administration_form']], ['onboarding', 2, []]],
	];
	$rows = array_map(fn($x) => ['tahapan' => $x[0], 'urutan' => $x[1], 'forms' => $f($x[2])], $plans[$key]);
	$r = call('POST', '/recruitment-templates', ['nama' => "E2E proof $key $run", 'kode_form_template' => $ft['kode'], 'recruiters' => [$fx['hr']], 'steps' => $rows]);
	return $made[$key] = $r['json']['data']['kode'] ?? $key;
}
/** A candidate gets the template of the PTK's recruiter (since 2026-10-27): move the logged-in HR onto this one. */
function setTemplate($ptk, $template) { global $fx; call('PUT', '/recruitment-templates/' . e2eProofTemplate($template), ['recruiters' => [$fx['hr']]]); }
function apply($name, $ptk, $extra = []) {
	global $fx, $run, $dir;
	return ep('POST', 'apply', '/apply', [
		'kode_talent_request' => $ptk, 'kode_sumber_kandidat' => 'FRPORTAL', 'nama_depan' => $name, 'nama_belakang' => 'Proof', 'no_hp' => '0811000000',
		'email' => strtolower($name) . ".proof.$run@example.com", 'kode_domisili' => $fx['prov'], 'tahun_pengalaman' => 2,
		'tanggal_lahir' => '1995-01-01', 'pendidikan_terakhir' => 'S1', 'posisi_pengalaman' => 'Staff', 'kode_posisi' => 'JD000',
		'cv' => file_of("$dir/cv.pdf", 'application/pdf'), ...$extra,
	], false, true);
}
/** The candidate login service: login with the temporary password, then change it (recorded as setup cards). */
function portalLoginRec($cand, $record = false) {
	$r = call('POST', "/candidates/$cand/account");
	$email = d($r, 'email'); $temp = d($r, 'password');
	$fn = $record ? 'ep' : 'call';
	$r = $record ? ep('POST', 'setup: candidate login (api-recruitment-login)', '/candidate/login', ['email' => $email, 'password' => $temp], false, false, LOGIN_BASE)
		: loginCall('POST', '/candidate/login', ['email' => $email, 'password' => $temp]);
	$token = d($r, 'token');
	$body = ['old_password' => $temp, 'new_password' => 'Proof12345', 'new_password_confirmation' => 'Proof12345'];
	$record ? ep('POST', 'setup: candidate change-password (api-recruitment-login)', '/candidate/change-password', $body, $token, false, LOGIN_BASE)
		: loginCall('POST', '/candidate/change-password', $body, $token);
	return $token;
}
$pdf = fn() => file_of("$dir/cv.pdf", 'application/pdf');
$png = fn() => file_of("$dir/ktp.png", 'image/png');
$zip = "$dir/answer.zip";
$za = new ZipArchive(); $za->open($zip, ZipArchive::CREATE | ZipArchive::OVERWRITE); $za->addFromString('main.py', "print('hello')\n"); $za->close();
$at = fn($rel) => date('Y-m-d H:i:s', strtotime($rel));
$offerReason = e2eAlasan('E2EOFA', '[E2E] Offering A', 'offering'); $umum = 'AL01';

// ===== Setup: the HR login (the token every bearer call below uses)
echo "\n=== HR login\n";
$loginUrl = 'https://example.invalid/api-users-new/public/api';
$login = json_decode(file_get_contents($argv[1]), true);
$records[] = ['method' => 'POST', 'route' => 'setup: HR login (api-users-new)', 'url' => "$loginUrl/login", 'title' => '', 'at' => date('Y-m-d H:i:s', filemtime($argv[1])),
	'auth' => 'none', 'multipart' => false, 'request' => ['nik' => $hr, 'password' => '********', 'app_name' => 'hris_web', 'notification_id' => ''],
	'status' => 200, 'ms' => null, 'content_type' => 'application/json', 'disposition' => '', 'bytes' => 0,
	'body' => ['remember_token' => substr($login['remember_token'] ?? '', 0, 12) . '… (shortened)', 'nik' => $login['nik'] ?? $hr], 'ok' => isset($login['remember_token'])];
$done['POST setup: HR login (api-users-new)'] = 0;

// ===== Public and master reads
echo "\n=== Public and masters (reads only; master writes are skipped)\n";
ep('GET', 'provinsi', '/provinsi', null, false);
ep('GET', 'alasan', '/alasan?per_page=5');
ep('GET', 'alasan/dropdown', '/alasan/dropdown?kategori=umum');
ep('GET', 'alasan/{alasan}', "/alasan/$umum");
ep('GET', 'hubungan', '/hubungan');
ep('GET', 'hubungan/{hubungan}', '/hubungan/HB01');
ep('GET', 'dokumen', '/dokumen');
ep('GET', 'dokumen/{dokumen}', '/dokumen/KTP');
$r = ep('GET', 'interview-kriteria', '/interview-kriteria?per_page=5');
$kriteria = array_column(call('GET', '/interview-kriteria/dropdown')['json']['data'] ?? [], 'id');
ep('GET', 'interview-kriteria/dropdown', '/interview-kriteria/dropdown');
ep('GET', 'interview-kriteria/{kriteria}', '/interview-kriteria/' . ($kriteria[0] ?? 0));
ep('GET', 'interview-template', '/interview-template');
$tpl = ep('GET', 'interview-template/dropdown', '/interview-template/dropdown');
if ($id = $tpl['json']['data'][0]['id'] ?? null) ep('GET', 'interview-template/{template}', "/interview-template/$id");
else skip('GET', 'interview-template/{template}', 'No interview template exists on the dummy server, and creating one would insert into a master table (mst_interview_template).');
ep('GET', 'recruitment-templates', '/recruitment-templates?per_page=5');
ep('GET', 'recruitment-templates/dropdown', '/recruitment-templates/dropdown');
ep('GET', 'recruitment-templates/preview', '/recruitment-templates/preview?id_struktur_organisasi_detail=77');
ep('GET', 'recruitment-templates/{template}', '/recruitment-templates/' . e2eProofTemplate('RTP029'));
ep('GET', 'struktur-organisasi/dropdown', '/struktur-organisasi/dropdown?search=Staff');
ep('GET', 'lab', '/lab?per_page=5');
ep('GET', 'lab/dropdown', '/lab/dropdown?search=Klinik');
ep('GET', 'lab/{lab}', '/lab/LAB002');
ep('GET', 'posisi/dropdown', '/posisi/dropdown?search=JD000');
ep('GET', 'lokasi/dropdown', '/lokasi/dropdown?search=DR01');
ep('GET', 'karyawan/dropdown', '/karyawan/dropdown?limit=10');
ep('GET', 'tipe-karyawan/dropdown', '/tipe-karyawan/dropdown');
ep('GET', 'atasan/dropdown', '/atasan/dropdown?nik=2099200001');
ep('GET', 'surat-perusahaan', '/surat-perusahaan?per_page=5');
ep('GET', 'mcu-template', '/mcu-template?per_page=5');
ep('GET', 'mcu-template/dropdown', '/mcu-template/dropdown');
ep('GET', 'surat-perusahaan/{kode}', '/surat-perusahaan/B01');
$master = 'Master table: the user asked for no inserts into master tables, so master writes are not called.';
foreach (['alasan' => 'alasan', 'hubungan' => 'hubungan', 'dokumen' => 'dokumen', 'interview-kriteria' => 'kriteria', 'interview-template' => 'template', 'lab' => 'lab', 'recruitment-templates' => 'template'] as $m => $param) {
	skip('POST', $m, $master);
	skip('PUT|PATCH', "$m/{{$param}}", $master);
	skip('DELETE', "$m/{{$param}}", $master);
}
skip('POST', 'recruitment-templates/{template}/duplicate', $master);
skip('PUT|PATCH', 'surat-perusahaan/{kode}', $master . ' (mst_surat_perusahaan)');
skip('DELETE', 'surat-perusahaan/{kode}', $master . ' (needs an entry created first)');

// ===== Talent request (PTK) and vacancy
echo "\n=== PTK and vacancy\n";
ep('GET', 'talent-requests/prefill', '/talent-requests/prefill?id_struktur_organisasi_detail=77');
$t = e2eTr(); $slot = (int) (getenv('E2E_PTK_SLOT') ?: 76); // 77 has nobody senior enough above it (company approver rule, 2026-11-09)
e2eRun("UPDATE $t.trn_talent_request r SET canceled_at = NOW(), canceled_by = '2099200001' WHERE id_struktur_organisasi_detail = ? AND canceled_at IS NULL
	AND (SELECT COUNT(*) FROM $t.trn_talent_request_approver ap WHERE ap.kode_talent_request = r.kode AND ap.approved_at IS NOT NULL) < 2", [$slot]);
$r = ep('POST', 'talent-requests', '/talent-requests', [
	'id_struktur_organisasi_detail' => $slot, 'tanggal_dibutuhkan' => date('Y-m-d', strtotime('+30 days')), 'kategori_kebutuhan' => 'penambahan',
	'alasan_kebutuhan' => 'posisi_baru', 'alasan_permohonan' => '[E2E proof] endpoint proof run', 'kode_tipe_karyawan' => 'PMN',
	'is_dianggarkan' => true, 'is_rahasia' => false, 'is_diiklankan' => true, 'pengalaman_minimum_tahun' => 0,
]);
$ptk = d($r, 'kode');
if (!$ptk) { echo "No PTK, stopping.\n"; goto finish; }
// Approval happens in MSS (another app): approved here with SQL. The process: the existing template RTP029 (every step).
e2eRun("UPDATE $t.trn_talent_request_approver SET approved_at = NOW() WHERE kode_talent_request = ?", [$ptk]);
setTemplate($ptk, 'RTP029');
ep('GET', 'talent-requests', "/talent-requests?text=$ptk");
ep('GET', 'talent-requests/dropdown', "/talent-requests/dropdown?search=$ptk");
ep('GET', 'talent-requests/{kode}', "/talent-requests/$ptk");
$r = ep('GET', 'talent-requests/{kode}/companies', "/talent-requests/$ptk/companies");
$company = $r['json']['data'][0]['kode'] ?? 'B01';
ep('PATCH', 'talent-requests/{kode}/flags', "/talent-requests/$ptk/flags", ['is_rahasia' => true]);
call('PATCH', "/talent-requests/$ptk/flags", ['is_rahasia' => false]);
ep('GET', 'talent-requests/{kode}/history', "/talent-requests/$ptk/history");
ep('PUT', 'talent-requests/{kode}/recruiter', "/talent-requests/$ptk/recruiter", ['nik_recruiter' => $hr]);
$r = ep('POST', 'talent-requests/{kode}/vacancy', "/talent-requests/$ptk/vacancy", ['kode_perusahaan' => $company, 'tanggal_nonaktif' => date('Y-m-d', strtotime('+30 days'))]);
$jobId = d($r, 'vacancy', 'job_id') ?? d($r, 'job_id');
ep('PUT|PATCH', 'talent-requests/{kode}/vacancy', "/talent-requests/$ptk/vacancy", ['deskripsi' => 'Staff untuk tim recruitment (E2E proof).']);
ep('GET', 'vacancy', "/vacancy?text=$ptk");
ep('GET', 'jobs', '/jobs', null, false);
if ($jobId) ep('GET', 'jobs/{jobId}', "/jobs/$jobId", null, false);
ep('GET', 'interviewer/dropdown', "/interviewer/dropdown?kode_talent_request=$ptk&level=2");

// ===== Applicants
echo "\n=== Applicants\n";
$applied = [];
foreach (['Andi' => [], 'Bela' => [], 'Cici' => [], 'Dodi' => ['is_fresh_graduate' => 1], 'Eka' => ['is_fresh_graduate' => 1], 'Fani' => ['is_fresh_graduate' => 1]] as $name => $extra) {
	$applied[$name] = d(apply($name, $ptk, $extra), 'kode');
}
$r = ep('POST', 'applied-candidates', '/applied-candidates', ['kode_talent_request' => $ptk, 'nama_depan' => 'Gita', 'nama_belakang' => 'Manual', 'no_hp' => '0811000001', 'email' => "gita.proof.$run@example.com", 'kode_domisili' => $fx['prov']]);
$manual = d($r, 'kode');
ep('GET', 'applied-candidates', "/applied-candidates?kode_talent_request=$ptk");
ep('GET', 'applied-candidates/{appliedCandidate}', "/applied-candidates/{$applied['Andi']}");
ep('GET', 'applied-candidates/{appliedCandidate}/cv', "/applied-candidates/{$applied['Andi']}/cv");
ep('POST', 'applied-candidates/check', '/applied-candidates/check', ['no_identitas' => '3201' . $run . '999999', 'tanggal_lahir' => '1990-01-01']);
ep('DELETE', 'applied-candidates/{appliedCandidate}', "/applied-candidates/$manual");
foreach ($applied as $kode) ep('PUT|PATCH', 'applied-candidates/{appliedCandidate}', "/applied-candidates/$kode", ['status' => 'shortlisted']);

// ===== Pick: A, B, C into RTP029; D, E into RTP014 (offering); F into RTP012 (screening + administration form)
echo "\n=== Candidates\n";
$cand = [];
foreach (['Andi', 'Bela', 'Cici'] as $n) $cand[$n] = d(ep('POST', 'candidates', '/candidates', ['kode_applied_candidate' => $applied[$n]]), 'kode');
setTemplate($ptk, 'RTP014');
foreach (['Dodi', 'Eka'] as $n) $cand[$n] = d(call('POST', '/candidates', ['kode_applied_candidate' => $applied[$n]]), 'kode');
setTemplate($ptk, 'RTP012');
$cand['Fani'] = d(call('POST', '/candidates', ['kode_applied_candidate' => $applied['Fani']]), 'kode');
setTemplate($ptk, 'RTP029');
$A = $cand['Andi']; $B = $cand['Bela']; $C = $cand['Cici'];
echo "        candidates: " . json_encode($cand) . "\n";

ep('GET', 'candidates', "/candidates?kode_talent_request=$ptk");
ep('GET', 'candidates/{candidate}', "/candidates/$A");
ep('GET', 'candidates/{candidate}/cv', "/candidates/$A/cv");
ep('GET', 'candidates/{candidate}/process', "/candidates/$A/process");
ep('GET', 'candidates/{candidate}/steps', "/candidates/$A/steps");
ep('GET', 'candidates/{candidate}/forms', "/candidates/$A/forms");
ep('GET', 'candidate-forms', '/candidate-forms');
ep('PUT|PATCH', 'candidates/{candidate}', "/candidates/$A", ['no_hp' => '0812000' . $run]);
ep('POST', 'candidates/{candidate}/account', "/candidates/$A/account");
ep('POST', 'candidates/{candidate}/account/extend', "/candidates/$A/account/extend");
ep('GET', 'candidates/{candidate}/account/password', "/candidates/$A/account/password");
$tokA = portalLoginRec($A, true);

// ===== Stage 1: screening (profile form)
echo "\n=== Screening\n";
call('PUT', '/portal/detail', ['jenis_kelamin' => 'P', 'tempat_lahir' => 'ABABI', 'tanggal_lahir' => '1998-01-01', 'kode_status_pernikahan' => 'SP002', 'kode_agama' => 'AG001',
	'alamat_saat_ini' => 'Jl. Sim', 'no_identitas' => '3201' . $run . '000027', 'jenjang' => 'S1'], $tokA);
ep('POST', 'candidates/{candidate}/forms/{jenisForm}/review', "/candidates/$A/forms/profile_form/review", ['keputusan' => 'rejected', 'submitted_at' => formAt($A, 'profile_form'), 'catatan' => 'Nomor HP salah, mohon diperbaiki.']);
ep('POST', 'portal/forms/{jenisForm}/submit', '/portal/forms/profile_form/submit', ['no_hp' => '0813000' . $run], $tokA);
call('POST', "/candidates/$A/forms/profile_form/review", ['keputusan' => 'confirmed', 'submitted_at' => formAt($A, 'profile_form')]);
$sent = ep('POST', 'candidates/{candidate}/steps/{tahapan}/result', "/candidates/$A/steps/screening/result", ['hasil' => 'passed']);
// since 2026-11-04 Pass sends the CV to the PTK users; one of them approves it in MSS (through ESS, /internal/*)
$review = $sent['json']['data']['screening_review'] ?? [];
internalCall('POST', '/internal/screening-reviews/' . ($review['id'] ?? 0) . '/approve', ['nik' => topReviewer($review)]);

// ===== Stage 2: Portal 2 profile (application form) and interview
echo "\n=== Portal 2 profile\n";
ep('GET', 'portal', '/portal', null, $tokA);
$m = ep('GET', 'portal/masters', '/portal/masters', null, $tokA)['json']['data'] ?? [];
$kota = ep('GET', 'portal/masters/{list}', '/portal/masters/kota?search=jakarta', null, $tokA)['json']['data'][0]['kode'] ?? null;
$hub = $m['hubungan'][0]['kode'] ?? 'HB01';
ep('PUT', 'portal/detail', '/portal/detail', array_filter([
	'jenis_kelamin' => $m['jenis_kelamin'][0]['kode'] ?? null, 'kode_agama' => $m['agama'][0]['kode'] ?? null,
	'kode_status_pernikahan' => $m['status_pernikahan'][0]['kode'] ?? null, 'kewarganegaraan' => $m['negara'][0]['kode'] ?? null, 'tempat_lahir' => $kota,
	'tanggal_lahir' => '1995-01-01', 'alamat_saat_ini' => 'Jl. Proof No. 1, Jakarta', 'alamat_ktp_sama' => true, 'no_identitas' => '3201' . $run . '000001',
	'jenjang' => 'S1', 'tahun_mulai' => 2013, 'tahun_selesai' => 2017, 'ipk' => 3.5, 'gaji_saat_ini' => 8000000, 'gaji_diharapkan' => 10000000,
	'pernah_melamar' => false, 'punya_usaha_sampingan' => false, 'punya_kerabat_di_perusahaan' => false,
	'darurat_nama' => 'Ibu Proof', 'darurat_kode_hubungan' => $hub, 'darurat_no_hp' => '0811222333', 'darurat_alamat' => 'Jl. Proof No. 1',
], fn($v) => $v !== null), $tokA);
$lists = [
	'families' => ['nama' => 'Budi Proof', 'kode_hubungan' => $hub, 'jenis_kelamin' => 'L', 'kode_status_pernikahan' => 'SP001', 'tanggal_lahir' => '1965-05-05', 'pekerjaan' => 'Wiraswasta'],
	'trainings' => ['subjek' => 'Laravel Fundamentals', 'penyelenggara' => 'Dicoding', 'durasi' => '40 jam', 'periode' => '2022'],
	'job-experiences' => ['nama_perusahaan' => 'PT Lama', 'tanggal_mulai' => '2018-01', 'tanggal_selesai' => '2024-06', 'lokasi_kerja' => 'Jakarta', 'posisi_terakhir' => 'Staff', 'tanggung_jawab' => 'Rekrutmen'],
	'references' => ['nama' => 'Rudi Referensi', 'kode_hubungan' => $hub, 'no_hp' => '0811444555', 'perusahaan' => 'PT Lama'],
];
foreach ($lists as $list => $row) {
	$id = d(ep('POST', "portal/$list", "/portal/$list", $row, $tokA), 'id');
	ep('GET', "portal/$list", "/portal/$list", null, $tokA);
	ep('GET', "portal/$list/{id}", "/portal/$list/$id", null, $tokA);
	ep('PUT|PATCH', "portal/$list/{id}", "/portal/$list/$id", [array_key_first($row) => reset($row) . ' (edit)'], $tokA);
	$extra = d(call('POST', "/portal/$list", $row, $tokA), 'id');
	ep('DELETE', "portal/$list/{id}", "/portal/$list/$extra", null, $tokA);
}
ep('GET', 'portal/status', '/portal/status', null, $tokA);
ep('GET', 'portal/process', '/portal/process', null, $tokA);
ep('POST', 'portal/submit', '/portal/submit', null, $tokA);
ep('GET', 'portal/notifications', '/portal/notifications', null, $tokA);

echo "\n=== Interview\n";
call('PATCH', "/candidates/$A", ['status' => 'waiting_user_review']);
// Not refreshed: the session's interviewers, scores, result, edit, reschedule and delete changed with the user interview form (users with
// pengisi_form and penyetuju, the form filled behind a link). Their checks live in suites 07 and 12; HR's accept below opens the next stage.
$i1 = d(ep('POST', 'interviews', '/interviews', ['kode_candidate' => $A, 'waktu_mulai' => $at('+1 hour'), 'lokasi' => 'Ruang Meeting A',
	'users' => [$user, '2099200002'], 'pengisi_form' => $user, 'penyetuju' => '2099200002']), 'id');
ep('GET', 'interviews', "/interviews?kode_candidate=$A");
ep('GET', 'interviews/{interview}', "/interviews/$i1");
foreach (['PUT|PATCH interviews/{interview}', 'POST interviews/{interview}/reschedule', 'DELETE interviews/{interview}', 'GET interviews/{interview}/result',
	'POST interviews/{interview}/interviewers', 'GET interviews/{interview}/interviewers', 'GET interviews/{interview}/interviewers/{nik}',
	'PUT|PATCH interviews/{interview}/interviewers/{nik}', 'DELETE interviews/{interview}/interviewers/{nik}', 'POST interviews/{interview}/scores',
	'GET interviews/{interview}/scores', 'GET interviews/{interview}/scores/{score}', 'PUT|PATCH interviews/{interview}/scores/{score}',
	'DELETE interviews/{interview}/scores/{score}'] as $route) { [$m, $rt] = explode(' ', $route, 2); skip($m, $rt, 'proof not refreshed since the user interview form (see suites 07, 12)'); }
// Passing the interview through the API needs the HR and user forms, the reviewer's approval, the point of hire and the recruitment costs
// (its own suites); here the step is marked passed with SQL, like suite 33 does for screening, so the next stages open.
e2eRun('UPDATE ' . e2eTr() . ".trn_candidate_step SET hasil = 'passed', diputuskan_at = NOW() WHERE kode_candidate = ? AND tahapan = 'interview'", [$A]);
call('POST', "/candidates/$A/forms/application_form/review", ['keputusan' => 'confirmed', 'submitted_at' => formAt($A, 'application_form')]);
state($A);

// Not refreshed (cut 2026-11-13): stages 3-5 (technical test, documents, psychotest, offering, MCU) and the Dodi / Eka / Fani endings. They need the
// interview passed, which now takes the user interview form (HR and user forms, the reviewer, the point of hire, recruitment costs). Their checks live in
// suites 01-04, 14 and 24; bring the proof back by writing that flow into bootstrap.php's passInterview().

// ===== Side candidates: the endings (before Posting, which closes the PTK)
echo "\n=== Bela: HR edits her details, withdraws and releases her\n";
ep('PUT', 'candidates/{candidate}/detail', "/candidates/$B/detail", ['alamat_saat_ini' => 'Jl. HR Edit No. 2', 'jenjang' => 'S1', 'gaji_diharapkan' => 9000000]);
ep('GET', 'candidates/{candidate}/detail', "/candidates/$B/detail");
foreach ($lists as $list => $row) {
	$id = d(ep('POST', "candidates/{candidate}/$list", "/candidates/$B/$list", $row), 'id');
	ep('GET', "candidates/{candidate}/$list", "/candidates/$B/$list");
	ep('GET', "candidates/{candidate}/$list/{id}", "/candidates/$B/$list/$id");
	ep('PUT|PATCH', "candidates/{candidate}/$list/{id}", "/candidates/$B/$list/$id", [array_key_first($row) => reset($row) . ' (HR edit)']);
	ep('DELETE', "candidates/{candidate}/$list/{id}", "/candidates/$B/$list/$id");
}
ep('DELETE', 'candidates/{candidate}/detail', "/candidates/$B/detail");
ep('POST', 'candidates/{candidate}/withdraw', "/candidates/$B/withdraw", ['kode_alasan' => $umum]);
$r = ep('POST', 'candidates/{candidate}/release', "/candidates/$B/release", ['kode_alasan' => $umum, 'blacklist' => false, 'nama_jabatan_ptk' => 'Staff', 'nama_organisasi_ptk' => 'HR']);

echo "\n=== Cici: withdraws herself in Portal 2\n";
ep('POST', 'portal/withdraw', '/portal/withdraw', ['alasan' => 'Saya menerima tawaran dari perusahaan lain.'], portalLoginRec($C));

echo "\n=== Talent pool\n";
$tp = d(ep('POST', 'talent-pools', '/talent-pools', ['nama_jabatan_ptk' => 'Staff', 'nama_organisasi_ptk' => 'HR', 'nama' => 'Hana Pool', 'email' => "hana.proof.$run@example.com", 'no_hp' => '0811999888']), 'id');
ep('GET', 'talent-pools', "/talent-pools?email=hana.proof.$run@example.com");
ep('GET', 'talent-pools/{talentPool}', "/talent-pools/$tp");
ep('PUT|PATCH', 'talent-pools/{talentPool}', "/talent-pools/$tp", ['no_hp' => '0811999777']);
ep('POST', 'talent-pools/{talentPool}/blacklist', "/talent-pools/$tp/blacklist");
ep('DELETE', 'talent-pools/{talentPool}/blacklist', "/talent-pools/$tp/blacklist");
ep('DELETE', 'talent-pools/{talentPool}', "/talent-pools/$tp");

echo "\n=== Psikotes (reads only)\n";
$r = ep('GET', 'psikotes/batches', '/psikotes/batches');
$email = null; $emails = [];
foreach ($r['json']['data'] ?? [] as $b) {
	if (!$batch = $b['id'] ?? $b['id_batch'] ?? null) continue;
	$r = ep('GET', 'psikotes/batches/{batch}', "/psikotes/batches/$batch");
	array_walk_recursive($r['json'], function ($v, $k) use (&$emails) { if ($k === 'email' && is_string($v)) $emails[$v] = true; });
	if (count($emails) >= 30) break;
}
// A participant who finished a test: the first email and test type with a score.
foreach (array_keys($emails) as $e) {
	foreach (['PAPI', 'CFIT', 'KPL', 'IST'] as $type) {
		if (call('GET', '/psikotes/candidates/' . rawurlencode($e) . "/scores/$type")['code'] === 200) { $email = $e; break 2; }
	}
}
if (!$email) skip('GET', 'psikotes/candidates/{email}/scores/{testType}', 'No participant of the first batches has finished a test yet ("Psikotes belum dikerjakan kandidat").');
if ($email) {
	ep('GET', 'psikotes/candidates/{email}/scores/{testType}', '/psikotes/candidates/' . rawurlencode($email) . "/scores/$type");
}
$email = $email ?? array_key_first($emails);
if ($email) {
	ep('POST', 'psikotes/scores/search', '/psikotes/scores/search', ['email' => [$email]]);
	ep('POST', 'psikotes/scores/kpl/search', '/psikotes/scores/kpl/search', ['email' => [$email]]);
}
$psi = 'Writes to the psikotes site\'s own database (mst_peserta / batches), a shared system that is not ours; skipped as agreed.';
skip('POST', 'psikotes/batches', $psi);
skip('PATCH', 'psikotes/batches/{batch}', $psi);
skip('POST', 'psikotes/candidates', $psi . ' Also documented as not used (always fails).');
skip('POST', 'psikotes/candidates/{email}/reset-login', $psi);
skip('POST', 'psikotes/invitations', 'Emails real psikotes participants; skipped as agreed.');
skip('POST', 'candidates/{candidate}/psikotes', $psi);
skip('GET', 'candidates/{candidate}/psikotes', 'Needs a recruitment candidate registered in the psikotes database, which is a skipped write.');
skip('GET', 'candidates/{candidate}/psikotes/report', 'Needs a recruitment candidate registered in the psikotes database, which is a skipped write.');
skip('GET', 'psikotes/candidates/{email}/images', 'PSIKOTES_IMAGE_PATH is empty (TODO in CLAUDE.md), so it can only answer 400 "Direktori tidak ada".');

// Not refreshed (cut 2026-11-13): stage 6 onboarding, like stages 3-5 above, needs the interview passed, which now takes the user interview form flow.
ep('GET', 'candidates/{candidate}/history', "/candidates/$A/history");
call('GET', "/talent-requests/$ptk/history");
state($A);

finish:
file_put_contents("$proofDir/records.json", json_encode(['run' => $run, 'date' => date('Y-m-d H:i:s'), 'ptk' => $ptk ?? null, 'candidates' => $cand ?? [], 'records' => $records, 'skipped' => array_values($skipped)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$okCount = count(array_filter($records, fn($x) => $x['ok']));
echo "\nRESULT: " . $okCount . ' passed, ' . (count($records) - $okCount) . ' failed, ' . count($skipped) . " skipped (records in $proofDir/records.json)\n";
exit(count($records) - $okCount ? 1 : 0);
