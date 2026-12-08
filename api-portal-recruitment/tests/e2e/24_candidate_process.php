<?php
// A candidate's process from the PTK's recruitment template (spec 2026-10-22-recruitment-process-template-design.md, phase 2):
// the pick copies the template, the stage gate (409 {missing}) on every step, forms reviewed by HR (stale guard, reject -> the
// candidate submits again, confirm), screening and psychotest decided by HR, the administration form through the document review,
// the C&B form confirmed before a proposal, tahap / current_steps, Portal 2's view of the process, a failed screening, and the PTK
// closing when its candidate's onboarding is posted. Files two PTKs on slot 77 (needs fixtures/ptk_approvers.sql and
// approval_chain.sql) and the candidate login service on 8124. At the end it cancels its PTKs and removes its slot links with SQL.
// Usage: php tests/e2e/24_candidate_process.php <login.json>
require __DIR__ . '/bootstrap.php';

// a new connection each time: the dummy server drops idle ones while the suite waits on HTTP calls
function db(): PDO {
	$env = [];
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^([A-Z_]+)=(.*)$/', trim($line), $m)) $env[$m[1]] = trim($m[2], "\"'");
	}
	return new PDO("mysql:host={$env['DB_HOST']};port=" . ($env['DB_PORT'] ?? 3306) . ';charset=utf8mb4', $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
function prefix(): string {
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) if (preg_match('/^DB_PREFIX=(.*)$/', trim($line), $m)) return trim($m[1], "\"'");
	return '';
}
function dbRows(string $sql, array $args = []): array { $s = db()->prepare($sql); $s->execute($args); return $s->fetchAll(PDO::FETCH_ASSOC); }
function dbRun(string $sql, array $args = []): void { db()->prepare($sql)->execute($args); }
/** The candidate's forms by jenis_form. */
function forms(string $cand): array { $out = []; foreach (call('GET', "/candidates/$cand/forms")['json']['data'] ?? [] as $f) $out[$f['jenis_form']] = $f; return $out; }
function process(string $cand): array { return call('GET', "/candidates/$cand/process")['json']['data'] ?? []; }
function review(string $cand, string $form, string $keputusan, ?string $catatan = null, ?string $at = null): array {
	$at ??= forms($cand)[$form]['submitted_at'] ?? '';
	return call('POST', "/candidates/$cand/forms/$form/review", array_filter(['keputusan' => $keputusan, 'submitted_at' => $at, 'catatan' => $catatan]));
}
function apply(string $ptk, string $name, array $extra = []): string {
	global $fx, $run, $dir;
	$r = call('POST', '/apply', [
		'kode_talent_request' => $ptk, 'kode_sumber_kandidat' => 'FRPORTAL', 'nama_depan' => $name, 'nama_belakang' => 'Sim', 'no_hp' => '0811000000',
		'email' => strtolower($name) . ".proc.$run@example.com", 'kode_domisili' => $fx['prov'], 'tahun_pengalaman' => 0, 'tanggal_lahir' => '1998-01-01',
		'pendidikan_terakhir' => 'S1', 'is_fresh_graduate' => 1, 'cv' => file_of("$dir/cv.pdf", 'application/pdf'), ...$extra,
	], false, true);
	check("$name applies to $ptk", $r['code'] === 200, $r);
	$acand = $r['json']['data']['kode'] ?? '';
	$r = call('PATCH', "/applied-candidates/$acand", ['status' => 'shortlisted']); check("HR shortlists $acand", $r['code'] === 200, $r);
	return $acand;
}
$t = prefix() . 'talent_recruitment';
$today = date('Y-m-d');
$slot = 77;
$links = []; $ptks = [];
$fileForm = fn() => [
	'id_struktur_organisasi_detail' => $slot, 'tanggal_dibutuhkan' => date('Y-m-d', strtotime('+30 days')), 'kategori_kebutuhan' => 'penambahan',
	'alasan_kebutuhan' => 'posisi_baru', 'alasan_permohonan' => '[E2E] candidate process suite', 'kode_tipe_karyawan' => 'PMN',
	'is_dianggarkan' => true, 'is_rahasia' => false, 'is_diiklankan' => true, 'pengalaman_minimum_tahun' => 0,
];
/** Links the template to slot 77 from today (any earlier link of today removed first), then files a PTK and approves it with SQL. */
$filePtk = function (string $template) use ($t, $slot, $today, $fileForm, &$links, &$ptks) {
	dbRun("DELETE FROM $t.mst_recruitment_template_so_detail WHERE id_struktur_organisasi_detail = ? AND tanggal_efektif = ?", [$slot, $today]);
	dbRun("UPDATE $t.trn_talent_request r SET canceled_at = NOW(), canceled_by = '2099200001' WHERE id_struktur_organisasi_detail = ? AND canceled_at IS NULL
		AND (SELECT COUNT(*) FROM $t.trn_talent_request_approver ap WHERE ap.kode_talent_request = r.kode AND ap.approved_at IS NOT NULL) < 2", [$slot]);
	$r = call('POST', "/recruitment-templates/$template/slots", ['id_struktur_organisasi_detail' => [$slot], 'tanggal_efektif' => $today]);
	foreach ($r['json']['data'] ?? [] as $link) if ($link['tanggal_efektif'] === $today) $links[] = $link['kode'];
	$r = call('POST', '/talent-requests', $fileForm()); $kode = $r['json']['data']['kode'] ?? '';
	check("PTK $kode filed with template $template", $r['code'] === 200 && ($r['json']['data']['recruitment_process']['kode'] ?? '') === $template, $r);
	// approved, so the next PTK of the slot can be filed
	dbRun("UPDATE $t.trn_talent_request_approver SET approved_at = NOW() WHERE kode_talent_request = ?", [$kode]);
	$ptks[] = $kode;
	return $kode;
};

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Setup: two templates, two PTKs\n";
$r = call('POST', '/recruitment-templates', ['nama' => "E2E bad C&B $run", 'steps' => [['tahapan' => 'interview', 'urutan' => 1, 'forms' => ['cnb_form']], ['tahapan' => 'offering', 'urutan' => 2], ['tahapan' => 'onboarding', 'urutan' => 3]]]);
check('the C&B form may sit on any step (here interview) -> 200', $r['code'] === 200, $r);
if (!empty($r['json']['data']['kode'])) call('DELETE', '/recruitment-templates/' . $r['json']['data']['kode']);
$r = call('POST', '/recruitment-templates', ['nama' => "E2E Full $run", 'steps' => [
	['tahapan' => 'screening', 'urutan' => 1, 'forms' => ['profile_form']],
	['tahapan' => 'interview', 'urutan' => 2, 'forms' => ['application_form']],
	['tahapan' => 'psychotest', 'urutan' => 2, 'forms' => ['administration_form']],
	['tahapan' => 'offering', 'urutan' => 3, 'forms' => ['cnb_form']],
	['tahapan' => 'onboarding', 'urutan' => 4],
]]); $full = $r['json']['data']['kode'] ?? '';
check('template Full: screening | interview + psychotest | offering | onboarding, with forms', $r['code'] === 200 && $full !== '', $r);
$r = call('POST', '/recruitment-templates', ['nama' => "E2E Short $run", 'steps' => [['tahapan' => 'screening', 'urutan' => 1], ['tahapan' => 'onboarding', 'urutan' => 2]]]); $short = $r['json']['data']['kode'] ?? '';
check('template Short: screening | onboarding, no forms', $r['code'] === 200 && $short !== '', $r);
$ptkFull = $filePtk($full);
$ptkShort = $filePtk($short);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== The pick copies the template\n";
$aA = apply($ptkFull, 'Pita');
$r = call('POST', '/candidates', ['kode_applied_candidate' => $aA, 'tahapan' => ['interview']]); check('sending tahapan -> 400 (the steps come from the template)', $r['code'] === 400 && isset($r['json']['data']['tahapan']), $r);
$r = call('POST', '/candidates', ['kode_applied_candidate' => $aA]); $A = $r['json']['data']['kode'] ?? '';
check('HR picks Pita', $r['code'] === 200 && $A !== '', $r);
$st = $r['json']['data']['stages'] ?? [];
check('four stages copied, stage 2 = interview + psychotest', array_column($st, 'urutan') === [1, 2, 3, 4] && array_column($st[1]['steps'] ?? [], 'tahapan') === ['interview', 'psychotest'], $r);
check('only stage 1 is open', array_column($st, 'open') === [true, false, false, false], $r);
$p = process($A);
check('tahap screening, current_steps [screening]', ($p['tahap'] ?? '') === 'screening' && ($p['current_steps'] ?? []) === ['screening'], ['code' => 0, 'raw' => json_encode($p)]);
$f = forms($A);
check('the profile form is confirmed from the start (no review); the others not started; no candidate data form',
	($f['profile_form']['status'] ?? '') === 'confirmed' && !isset($f['candidate_data']) && !empty($f['profile_form']['submitted_at'])
	&& ($f['application_form']['status'] ?? '') === 'not_started' && ($f['administration_form']['status'] ?? '') === 'not_started' && ($f['cnb_form']['status'] ?? '') === 'not_started', ['code' => 0, 'raw' => json_encode($f)]);
$r = call('GET', '/candidate-forms?per_page=100'); $mine = array_values(array_filter($r['json']['data'] ?? [], fn($x) => ($x['candidate']['kode'] ?? '') === $A));
check("HR's queue has no profile form of Pita's", $r['code'] === 200 && count($mine) === 0, $r);
$r = call('GET', '/candidate-forms?jenis_form=administration_form'); check('the queue has no administration form filter -> 400', $r['code'] === 400, $r);
$r = call('GET', '/candidate-forms?jenis_form=profile_form'); check('the queue has no profile form filter -> 400', $r['code'] === 400, $r);

echo "\n=== The stage gate\n";
$r = call('POST', '/interviews', ['kode_candidate' => $A, 'waktu_mulai' => date('Y-m-d H:i:s', strtotime('+1 hour')), 'lokasi' => 'Ruang A']);
check('an interview before screening passed -> 409 {missing: [screening]}', $r['code'] === 409 && ($r['json']['data']['missing'] ?? []) === ['screening'], $r);
$r = call('POST', "/candidates/$A/steps/psychotest/result", ['hasil' => 'passed']); check('psychotest result before its stage opened -> 409', $r['code'] === 409 && ($r['json']['data']['missing'] ?? []) === ['screening'], $r);
$r = call('POST', "/candidates/$A/document-administrations", ['kode_dokumen' => ['KTP']]); check('a document request before its stage opened -> 409', $r['code'] === 409, $r);
$r = call('POST', "/candidates/$A/offerings"); check('an offering -> 409 listing screening, interview and psychotest', $r['code'] === 409 && ($r['json']['data']['missing'] ?? []) === ['screening', 'interview', 'psychotest'], $r);
$r = call('POST', "/candidates/$A/onboarding", []); check('an onboarding -> 409', $r['code'] === 409, $r);
$r = call('POST', "/candidates/$A/mcus", ['tanggal' => date('Y-m-d 09:00:00', strtotime('+3 days')), 'kode_lab' => 'LAB001']); check('an MCU, not in the process -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'not in this candidate'), $r);
$r = call('POST', "/candidates/$A/steps/interview/result", ['hasil' => 'passed']); check('a result for the interview (it has its own records) -> 404', $r['code'] === 404, $r);

echo "\n=== Screening: forms reviewed by HR, then the decision\n";
$r = review($A, 'profile_form', 'confirmed'); check('reviewing the profile form -> 409 (it needs no review)', $r['code'] === 409, $r);
$r = review($A, 'profile_form', 'rejected', 'Nomor HP salah'); check('rejecting the profile form -> 409', $r['code'] === 409, $r);
$r = call('PATCH', "/candidates/$A", ['no_hp' => '0812999' . $run]); check('HR edits the profile form directly', $r['code'] === 200 && ($r['json']['data']['no_hp'] ?? '') === '0812999' . $run, $r);
$r = review($A, 'administration_form', 'confirmed', null, $today . ' 00:00:00'); check('the administration form through the generic review -> 409', $r['code'] === 409, $r);
$r = review($A, 'mcu_form', 'confirmed', null, $today . ' 00:00:00'); check('a form not in the process -> 404', $r['code'] === 404, $r);

$token = portalLogin($A);
$r = call('PUT', '/portal/detail', ['jenis_kelamin' => 'P', 'tempat_lahir' => 'ABABI', 'tanggal_lahir' => '1998-01-01', 'kode_status_pernikahan' => 'SP002', 'kode_agama' => 'AG001',
	'alamat_saat_ini' => 'Jl. Sim', 'no_identitas' => '3201' . $run . '000024', 'jenjang' => 'S1'], $token);
check('portal: Pita fills in her details', $r['code'] === 200, $r);
$r = call('GET', '/portal/process', null, $token); $pp = $r['json']['data']['stages'] ?? [];
$pf = array_values(array_filter($pp[0]['steps'][0]['forms'] ?? [], fn($x) => $x['jenis_form'] === 'profile_form'))[0] ?? [];
check('portal: stage 1 shows the profile form confirmed, not editable', $r['code'] === 200 && ($pf['status'] ?? '') === 'confirmed' && ($pf['editable'] ?? false) === false, $r);
check('portal: the forms of later stages are hidden', ($pp[1]['steps'][0]['forms'] ?? null) === [] && ($pp[1]['open'] ?? true) === false, $r);
$r = call('POST', '/portal/forms/application_form/submit', [], $token); check('portal: other forms are not submitted here -> 404', $r['code'] === 404, $r);
$r = call('POST', '/portal/forms/candidate_data/submit', [], $token); check('portal: the candidate data form is gone -> 404', $r['code'] === 404, $r);
$r = call('POST', '/portal/forms/profile_form/submit', ['no_hp' => '0812000' . $run], $token); check('portal: the profile form cannot be submitted again -> 409, reason not_returned', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'not_returned', $r);
$r = call('POST', '/portal/submit', null, $token); check('portal: the application form before its stage opened -> 409, reason not_open', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'not_open', $r);
check('the phone number changed on the candidate', (call('GET', "/candidates/$A")['json']['data']['no_hp'] ?? '') === '0812999' . $run);
$r = call('POST', "/candidates/$A/steps/screening/result", ['hasil' => 'maybe']); check('a bad hasil -> 400', $r['code'] === 400, $r);
$p = passScreening($A); $r = ['code' => $p ? 200 : 0, 'raw' => json_encode($p)];
check('HR passes screening: stage 2 opens, tahap interview, current_steps [interview, psychotest]', $r['code'] === 200 && ($p['tahap'] ?? '') === 'interview' && ($p['current_steps'] ?? []) === ['interview', 'psychotest'] && ($p['stages'][1]['open'] ?? false) === true, $r);
$r = call('POST', "/candidates/$A/steps/screening/result", ['hasil' => 'failed']); check('deciding screening again -> 409', $r['code'] === 409, $r);

echo "\n=== Stage 2 in parallel: interview + application form, psychotest + administration form\n";
$r = call('POST', '/portal/submit', null, $token); check('portal: the application form without the detail -> 422', $r['code'] === 422, $r);
call('PUT', '/portal/detail', ['jenis_kelamin' => 'P', 'alamat_saat_ini' => 'Jl. Sim', 'alamat_ktp_sama' => true], $token);
$r = call('POST', '/portal/submit', null, $token); check('portal: Pita submits the application form', $r['code'] === 200, $r);
$r = call('PUT', '/portal/detail', ['alamat_saat_ini' => 'Jl. Baru'], $token); check('portal: locked after the submit -> 409, reason submitted', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'submitted', $r);
$r = call('POST', '/portal/submit', null, $token); check('portal: submitting twice -> 409, reason submitted', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'submitted', $r);
$r = review($A, 'application_form', 'rejected', 'Alamat belum lengkap'); check('HR rejects the application form', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'rejected', $r);
$r = call('PUT', '/portal/detail', ['alamat_saat_ini' => 'Jl. Baru No. 1'], $token); check('portal: unlocked again, Pita edits', $r['code'] === 200, $r);
$r = call('POST', '/portal/submit', null, $token); check('portal: and submits again', $r['code'] === 200, $r);
check('the form is submitted again (a new submission)', (forms($A)['application_form']['status'] ?? '') === 'submitted');
$r = review($A, 'application_form', 'confirmed'); check('HR confirms it', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'confirmed', $r);

passInterview($A);
$p = process($A); $iv = $p['stages'][1]['steps'][0] ?? [];
check('interview passed (its own result and its form confirmed)', ($iv['tahapan'] ?? '') === 'interview' && ($iv['progress'] ?? '') === 'passed', ['code' => 0, 'raw' => json_encode($iv)]);
check('tahap psychotest, current_steps [psychotest]', ($p['tahap'] ?? '') === 'psychotest' && ($p['current_steps'] ?? []) === ['psychotest'], ['code' => 0, 'raw' => json_encode($p)]);

$r = call('POST', "/candidates/$A/steps/psychotest/result", ['hasil' => 'passed']); check('psychotest before the administration form is confirmed -> 422', $r['code'] === 422 && ($r['json']['data']['missing'] ?? []) === ['administration_form'], $r);
$r = call('POST', "/candidates/$A/document-administrations", ['kode_dokumen' => ['KTP']]); $da = $r['json']['data']['id'] ?? 0;
check('HR asks for the KTP (the administration form)', $r['code'] === 200 && $da, $r);
$item = $r['json']['data']['items'][0]['id'] ?? 0;
$r = call('POST', "/portal/document-administrations/$da/documents/$item/upload", ['file' => file_of("$dir/ktp.png", 'image/png')], $token, true); check('portal: Pita uploads it', $r['code'] === 200, $r);
check('administration form: submitted', (forms($A)['administration_form']['status'] ?? '') === 'submitted');
$up = call('GET', "/document-administrations/$da")['json']['data']['items'][0]['uploaded_at'] ?? '';
$r = call('POST', "/document-administrations/$da/documents/$item/reject", ['uploaded_at' => $up, 'alasan' => 'Buram']); check('HR rejects the scan', $r['code'] === 200, $r);
check('administration form: rejected', (forms($A)['administration_form']['status'] ?? '') === 'rejected');
call('POST', "/portal/document-administrations/$da/documents/$item/upload", ['file' => file_of("$dir/ktp.png", 'image/png')], $token, true);
$up = call('GET', "/document-administrations/$da")['json']['data']['items'][0]['uploaded_at'] ?? '';
$r = call('POST', "/document-administrations/$da/documents/$item/approve", ['uploaded_at' => $up]); check('HR approves the new scan', $r['code'] === 200, $r);
check('administration form: confirmed (the request passed)', (forms($A)['administration_form']['status'] ?? '') === 'confirmed');
$r = call('POST', "/candidates/$A/steps/psychotest/result", ['hasil' => 'passed']); $p = $r['json']['data'] ?? [];
check('HR passes the psychotest: stage 2 passed, tahap offering', $r['code'] === 200 && ($p['tahap'] ?? '') === 'offering' && ($p['stages'][1]['passed'] ?? false) === true && ($p['stages'][2]['open'] ?? false) === true, $r);
$r = review($A, 'application_form', 'rejected', 'x', forms($A)['application_form']['submitted_at'] ?? ''); check('a form of a passed step can no longer be reviewed -> 409', $r['code'] === 409, $r);

echo "\n=== Offering: the C&B form is confirmed before a proposal\n";
$r = call('POST', "/candidates/$A/offerings"); $o = $r['json']['data']['id'] ?? 0; check('HR starts the offering (its stage is open now)', $r['code'] === 200 && $o, $r);
call('PUT', '/portal/cnb', ['kode_tipe_ptkp' => 'TK/0', 'thp_diharapkan' => 8000000, 'items' => [['kode_komponen' => 'gaji_pokok', 'sisi' => 'expected', 'basis' => 'gross', 'jumlah' => 8000000]]], $token);
$r = call('POST', '/portal/cnb/submit', null, $token); check('portal: Pita (fresh graduate) submits the C&B form', $r['code'] === 200, $r);
check('C&B form: submitted', (forms($A)['cnb_form']['status'] ?? '') === 'submitted');
$r = call('POST', "/offerings/$o/proposals", []); check('a proposal before HR confirmed the C&B form -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'confirmed'), $r);
$r = review($A, 'cnb_form', 'rejected', 'Isi THP'); check('HR rejects the C&B form: it is reopened for Pita', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'rejected', $r);
$r = call('PUT', '/portal/cnb', ['thp_diharapkan' => 8500000], $token); check('portal: Pita can edit it again', $r['code'] === 200, $r);
$r = call('POST', '/portal/cnb/submit', null, $token); check('portal: and submits it again', $r['code'] === 200, $r);
$r = review($A, 'cnb_form', 'confirmed'); check('HR confirms the C&B form', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'confirmed', $r);
$r = call('POST', "/offerings/$o/proposals", []); check('now C&B can draft version 1', $r['code'] === 200 && ($r['json']['data']['versi'] ?? 0) === 1, $r);
$r = call('POST', "/candidates/$A/onboarding", []); check('onboarding still waits for the offering -> 409 {missing: [offering]}', $r['code'] === 409 && ($r['json']['data']['missing'] ?? []) === ['offering'], $r);
check('the list row has tahap offering and the steps with urutan', (function () use ($A) {
	$row = array_values(array_filter(call('GET', "/candidates?search=Pita&per_page=100")['json']['data'] ?? [], fn($x) => $x['kode'] === $A))[0] ?? [];
	return ($row['tahap'] ?? '') === 'offering' && ($row['steps'][1]['urutan'] ?? 0) === 2;
})());

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== A failed screening closes the candidate\n";
$aC = apply($ptkFull, 'Cici');
$C = call('POST', '/candidates', ['kode_applied_candidate' => $aC])['json']['data']['kode'] ?? '';
$cToken = portalLogin($C); // before she fails: a failed candidate cannot get an account
$r = call('POST', "/candidates/$C/steps/screening/result", ['hasil' => 'failed', 'catatan' => 'Tidak sesuai']); $p = $r['json']['data'] ?? [];
check('failing screening (no forms needed) fails the candidate: tahap closed', $r['code'] === 200 && ($p['status_rekrutmen'] ?? '') === 'failed' && ($p['tahap'] ?? '') === 'closed', $r);
$r = call('POST', '/portal/submit', null, $cToken); check('portal: Cici submits after failing -> 409, reason process_over', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'process_over', $r);
$r = call('POST', '/portal/forms/profile_form/submit', [], $cToken); check('portal: and resubmits -> 409, reason process_over', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'process_over', $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Short process: the onboarding is posted and the PTK closes\n";
$aB = apply($ptkShort, 'Bima');
$B = call('POST', '/candidates', ['kode_applied_candidate' => $aB])['json']['data']['kode'] ?? '';
$p = passScreening($B); check('screening passed: tahap onboarding', ($p['tahap'] ?? '') === 'onboarding', ['code' => 0, 'raw' => json_encode($p)]);
$r = call('POST', "/candidates/$B/onboarding", []); $ob = $r['json']['data']['id'] ?? 0; check('HR opens the onboarding draft (no offering in the process)', $r['code'] === 200 && $ob, $r);
$join = date('Y-m-d');
$r = call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => $join, 'kode_tipe_karyawan' => 'PMN', 'kode_perusahaan' => 'B01', 'kode_tingkat_jabatan' => 'A1', 'kode_lokasi' => 'DR01', 'kode_posisi' => 'JD000', 'nik_atasan' => $fx['hr']]);
check('HR types the terms', $r['code'] === 200, $r);
$r = call('POST', "/onboardings/$ob/post"); check('Posting', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'posted', $r);
$p = process($B); check('Bima is completed: tahap hired', ($p['status_rekrutmen'] ?? '') === 'completed' && ($p['tahap'] ?? '') === 'hired', ['code' => 0, 'raw' => json_encode($p)]);
$row = dbRows("SELECT aktif, is_diiklankan FROM $t.trn_talent_request WHERE kode = ?", [$ptkShort])[0] ?? [];
check('Accept does not close the PTK any more (2026-11-21)', ($row['aktif'] ?? 0) == 1);
// the bulk PKWTT closes it (letter, PTK, then HRIS: the HRIS step may fail here, the PTK step must not)
$r = call('POST', '/onboardings/pkwtt', ['onboarding_ids' => [$ob]]);
check('the bulk PKWTT closed the PTK', ($r['json']['data']['rows'][0]['steps']['ptk'] ?? '') === 'done', $r);
$row = dbRows("SELECT aktif, is_diiklankan FROM $t.trn_talent_request WHERE kode = ?", [$ptkShort])[0] ?? [];
check('the PTK closed: aktif 0, is_diiklankan 0', ($row['aktif'] ?? 1) == 0 && ($row['is_diiklankan'] ?? 1) == 0, ['code' => 0, 'raw' => json_encode($row)]);
$r = call('GET', "/talent-requests/$ptkShort/history"); check('three PTK history rows (aktif, is_diiklankan: 1 -> 0; status -> closed)', count($r['json']['data'] ?? []) === 3 && !array_diff(['aktif', 'is_diiklankan', 'status'], array_column($r['json']['data'] ?? [], 'kolom')), $r);
global $dir;
$r = call('POST', '/apply', ['kode_talent_request' => $ptkShort, 'kode_sumber_kandidat' => 'FRPORTAL', 'nama_depan' => 'Late', 'nama_belakang' => 'Sim', 'no_hp' => '0811', 'email' => "late.$run@example.com", 'kode_domisili' => $fx['prov'], 'tahun_pengalaman' => 0,
	'tanggal_lahir' => '1998-01-01', 'pendidikan_terakhir' => 'S1', 'is_fresh_graduate' => 1, 'cv' => file_of("$dir/cv.pdf", 'application/pdf')], false, true);
check('nobody can apply to the closed PTK -> 400', $r['code'] === 400 && isset($r['json']['data']['kode_talent_request']), $r);
check('the other PTK is still open', (dbRows("SELECT aktif FROM $t.trn_talent_request WHERE kode = ?", [$ptkFull])[0]['aktif'] ?? 0) == 1);

// ---------------------------------------------------------------------------------------------------------------
foreach ($ptks as $kode) dbRun("UPDATE $t.trn_talent_request SET canceled_at = NOW(), canceled_by = '2099200001' WHERE kode = ? AND canceled_at IS NULL", [$kode]);
foreach ($links as $link) dbRun("DELETE FROM $t.mst_recruitment_template_so_detail WHERE kode = ?", [$link]);
echo "        clean-up: cancelled " . implode(', ', $ptks) . "; removed " . count($links) . " slot links\n";

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
