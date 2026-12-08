<?php
// The recruitment list: GET /candidates with the stage (tahap), the steps with their progress, the vacancy side (lowongan),
// the counts per tab (tahap_count) and the filters tahap and job_id; GET /candidates/{kode} with tahap, lowongan and
// steps_progress. Candidates are moved through every tab. Since the recruitment templates (2026-10-22) a candidate's tab is the
// first unfinished step of their current stage; pick() puts the listed steps in stage 1 and onboarding in stage 2. Needs the
// candidate login service on 8124, fixtures/ptk_approvers.sql and approval_chain.sql (pick() files PTKs on slot 77).
// Usage: php tests/e2e/13_process_list.php <login.json>
require __DIR__ . '/bootstrap.php';

$items = fn($r) => $r['json']['data'] ?? [];
$tahapValues = ['screening', 'interview', 'technical_test', 'psychotest', 'offering', 'mcu', 'onboarding', 'hired', 'closed'];
$future = date('Y-m-d H:i:s', strtotime('+1 day'));
$alasan = call('GET', '/alasan/dropdown')['json']['data'][0]['kode'] ?? '';
$t = e2eTr();

/** A new approved PTK for slot 22 with the given recruitment template, filed by dummy employee 2099200001, approved by 2099200002 and 2099200003. */
function approvedPtk(string $kode, string $template): string {
	$t = e2eTr();
	e2eRun("INSERT INTO $t.trn_talent_request (kode, id_struktur_organisasi_detail, kode_recruitment_template, tanggal_dibutuhkan, kategori_kebutuhan, alasan_permohonan, jumlah_kebutuhan, aktif, created_at, created_by, updated_at, updated_by)
		VALUES (?, 22, ?, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'penggantian', '[E2E] process list suite', 1, 1, NOW(), '2099200001', NOW(), '2099200001')", [$kode, $template]);
	foreach (['2099200002', '2099200003'] as $nik) {
		e2eRun("INSERT INTO $t.trn_talent_request_approver (kode_talent_request, nik, id_struktur_organisasi_detail, approved_at, created_at, created_by, updated_at, updated_by) VALUES (?, ?, 22, NOW(), NOW(), '2099200001', NOW(), '2099200001')", [$kode, $nik]);
	}
	return $kode;
}
/** The candidate's tab as the list shows it (every candidate of this run has "sim.<run>" in the email). */
$tabOf = function ($kode) use ($items, $run) {
	foreach ($items(call('GET', "/candidates?search=sim.$run&per_page=100")) as $row) if ($row['kode'] === $kode) return $row['tahap'];
	return null;
};
$mcu = fn($cand, $result = null) => (function () use ($cand, $result) {
	$m = call('POST', "/candidates/$cand/mcus", ['tanggal' => date('Y-m-d H:i:s', strtotime('+2 days 09:00')), 'kode_lab' => 'LAB001'])['json']['data']['id'] ?? 0;
	if ($result) call('POST', "/mcus/$m/result", ['hasil' => $result], true, true);
	return $m;
})();

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Stage 1: screening, then the interview tab until it passes\n";
$sena = pick('Sena', ['screening']);
check('a process starting with screening -> screening', $tabOf($sena) === 'screening');
$screen = pick('Sela', ['interview']);
check('a picked candidate whose first step is the interview -> interview', $tabOf($screen) === 'interview');
$review = pick('Reni', ['interview']);
call('PATCH', "/candidates/$review", ['status' => 'waiting_user_review']);
check('the CV sent to the user: still interview (no user_review tab any more)', $tabOf($review) === 'interview');
$interv = pick('Indah', ['interview']);
call('PATCH', "/candidates/$interv", ['status' => 'waiting_user_review']);
$r = call('POST', '/interviews', ['kode_candidate' => $interv, 'waktu_mulai' => $future, 'lokasi' => 'Ruang A']); $ivId = $r['json']['data']['id'] ?? 0;
check('an interview scheduled -> interview', $tabOf($interv) === 'interview');
call('PATCH', "/interviews/$ivId", ['status' => 'done']);
check('the interview done but not yet confirmed by the user stays interview', $tabOf($interv) === 'interview');
$cancel = pick('Citra', ['interview']);
$r = call('POST', '/interviews', ['kode_candidate' => $cancel, 'waktu_mulai' => $future, 'lokasi' => 'Ruang A']); $ivC = $r['json']['data']['id'] ?? 0;
call('PATCH', "/interviews/$ivC", ['status' => 'cancelled']);
check('her only interview cancelled -> still interview', $tabOf($cancel) === 'interview');

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Parallel steps: the first unfinished one, in the steps' order\n";
$test = pick('Tono', ['interview', 'technical_test']); passInterview($test);
check('the interview passed, a technical test waiting -> technical_test', $tabOf($test) === 'technical_test');
$offer = pick('Okta', ['interview', 'mcu', 'offering']); passInterview($offer);
check('offering comes before the MCU -> offering', $tabOf($offer) === 'offering');
$noInterview = pick('Mega', ['mcu']);
check('no interview in the process: the first pending step -> mcu', $tabOf($noInterview) === 'mcu');
$psy = pick('Psita', ['psychotest']);
check('a psychotest waiting for HR -> psychotest', $tabOf($psy) === 'psychotest');
$ob = pick('Hana', ['mcu']); $mcu($ob, 'fit');
check('stage 1 passed -> onboarding', $tabOf($ob) === 'onboarding');

echo "\n=== hired: the onboarding posted\n";
$hired = pick('Hiro', ['screening']);
passScreening($hired);
$o = call('POST', "/candidates/$hired/onboarding", [])['json']['data']['id'] ?? 0;
call('PATCH', "/onboardings/$o", ['tanggal_bergabung' => date('Y-m-d'), 'kode_tipe_karyawan' => 'PMN', 'kode_perusahaan' => 'B01', 'kode_tingkat_jabatan' => 'A1', 'kode_lokasi' => 'DR01', 'kode_posisi' => 'JD000', 'nik_atasan' => $fx['hr']]);
$r = call('POST', "/onboardings/$o/post");
check('every step passed (onboarding posted) -> hired', $r['code'] === 200 && $tabOf($hired) === 'hired', $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== closed\n";
$failed = pick('Fadil', ['technical_test']);
$r = call('POST', "/candidates/$failed/technical-tests", ['deskripsi' => 'Sim', 'deadline' => date('Y-m-d H:i:s', strtotime('+3 days')), 'nik_assessor' => $fx['hr']]); $tt = $r['json']['data']['id'] ?? 0;
check('the technical test is assigned -> technical_test', $tabOf($failed) === 'technical_test');
$zip = "$dir/stage-answer.zip"; $za = new ZipArchive(); $za->open($zip, ZipArchive::CREATE | ZipArchive::OVERWRITE); $za->addFromString('main.py', "print('x')\n"); $za->close();
$token = portalLogin($failed);
call('POST', "/portal/technical-tests/$tt/answer", ['jawaban' => file_of($zip, 'application/zip')], $token, true);
call('POST', "/technical-tests/$tt/assess", ['skor' => 30, 'hasil' => 'failed']);
check('a failed step fails the candidate -> closed', $tabOf($failed) === 'closed');
$r = call('POST', "/candidates/$failed/release", ['kode_alasan' => $alasan, 'blacklist' => false, 'nama_jabatan_ptk' => 'Staff', 'nama_organisasi_ptk' => 'IT']);
check('released as well -> still closed', $r['code'] === 200 && $tabOf($failed) === 'closed', $r);
$wd = pick('Wati', ['interview']);
call('POST', "/candidates/$wd/withdraw", ['kode_alasan' => $alasan]);
check('withdrawn -> closed', $tabOf($wd) === 'closed');
$reopen = pick('Rafi', ['mcu']); $m = $mcu($reopen, 'unfit');
check('an unfit MCU fails him -> closed', $tabOf($reopen) === 'closed');
$r = call('POST', "/mcus/$m/second-opinion", ['tanggal' => date('Y-m-d H:i:s', strtotime('+3 days 09:00')), 'kode_lab' => 'LAB001']);
check('a second opinion reopens him and he leaves closed -> mcu', $r['code'] === 200 && $tabOf($reopen) === 'mcu', $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== The list: rows, counts, filters\n";
$r = call('GET', '/candidates?search=sim.' . $run . '&per_page=100'); $rows = $items($r); $count = $r['json']['tahap_count'] ?? [];
$row = array_column($rows, null, 'kode')[$test] ?? [];
check('every row has tahap, steps (tahapan, urutan, progress) and lowongan with its keys', $r['code'] === 200 && count($rows) === 14 && array_filter($rows, fn($x) => !isset($x['tahap'], $x['steps'], $x['lowongan'])) === []
	&& array_keys($row['lowongan'] ?? []) === ['kode_talent_request', 'job_id', 'posisi', 'department', 'lokasi', 'recruiter'], $r);
check('the steps of Tono: the interview passed, the technical test and onboarding not started', array_column($row['steps'] ?? [], 'progress', 'tahapan') === ['interview' => 'passed', 'technical_test' => 'not_started', 'onboarding' => 'not_started']
	&& array_column($row['steps'] ?? [], 'urutan', 'tahapan') === ['interview' => 1, 'technical_test' => 1, 'onboarding' => 2], $row['steps'] ?? null);
check('tahap_count has the nine tabs, as numbers', array_keys($count) === $tahapValues && array_filter($count, fn($n) => !is_int($n)) === [], $r);
$byTab = array_count_values(array_column($rows, 'tahap'));
check('the counts add up to the rows of the list', array_map(fn($x) => $count[$x], $tahapValues) === array_map(fn($x) => $byTab[$x] ?? 0, $tahapValues), $r);
// the 14 candidates: Sena screening; Sela, Reni, Indah, Citra interview; Tono technical_test; Psita psychotest; Okta offering;
// Mega and Rafi mcu; Hana onboarding; Hiro hired; Fadil and Wati closed
check('the counts are exactly what we walked through', $count === ['screening' => 1, 'interview' => 4, 'technical_test' => 1, 'psychotest' => 1, 'offering' => 1, 'mcu' => 2, 'onboarding' => 1, 'hired' => 1, 'closed' => 2], ['got' => $count]);

$r = call('GET', '/candidates?search=sim.' . $run . '&tahap=interview&per_page=100'); $ivRows = $items($r);
check('tahap=interview lists only candidates in interview, and tahap_count is not narrowed by it', $r['code'] === 200 && count($ivRows) === $count['interview'] && array_diff(array_column($ivRows, 'tahap'), ['interview']) === [] && ($r['json']['tahap_count'] ?? null) === $count, $r);
$r = call('GET', '/candidates?tahap=test'); check('the old tab test -> 400', $r['code'] === 400, $r);
$r = call('GET', '/candidates?tahap=bogus'); check('an unknown tahap -> 400', $r['code'] === 400, $r);
$r = call('GET', '/candidates?search=sim.' . $run . '&status=reviewed_by_hr&per_page=100'); check('the old filter status still works', $r['code'] === 200 && array_diff(array_column($items($r), 'status'), ['reviewed_by_hr']) === [], $r);
$ptkTono = $row['kode_talent_request'] ?? '';
$r = call('GET', "/candidates?kode_talent_request=$ptkTono&search=sim.$run&per_page=100"); check("kode_talent_request: Tono's PTK has only Tono", $r['code'] === 200 && array_column($items($r), 'kode') === [$test], $r);
$r = call('GET', '/candidates?job_id=JOB-NOPE'); check('an unknown job id matches nothing, counts all 0', $r['code'] === 200 && $items($r) === [] && array_sum($r['json']['tahap_count'] ?? [1]) === 0, $r);
$r = call('GET', "/candidates/$test"); $d = $items($r);
check('the detail has tahap, steps_progress and lowongan besides what it had', $r['code'] === 200 && ($d['tahap'] ?? '') === 'technical_test' && array_column($d['steps_progress'] ?? [], 'progress', 'tahapan') === ['interview' => 'passed', 'technical_test' => 'not_started', 'onboarding' => 'not_started']
	&& isset($d['lowongan']['kode_talent_request']) && array_key_exists('interviews', $d) && array_key_exists('steps', $d) && array_key_exists('detail', $d), $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== A candidate of a posted vacancy\n";
$template = e2eRows("SELECT kode_recruitment_template k FROM $t.trn_talent_request WHERE kode = (SELECT kode_talent_request FROM $t.trn_candidate WHERE kode = ?)", [$screen])[0]['k'] ?? '';
$ptk = approvedPtk("PTKE{$run}8", $template);
call('PUT', "/talent-requests/$ptk/recruiter", ['nik_recruiter' => '2099200002']);
$r = call('POST', "/talent-requests/$ptk/vacancy", ['kode_perusahaan' => 'B01', 'tanggal_nonaktif' => date('Y-m-d', strtotime('+30 days'))]); $job = $r['json']['data']['vacancy']['job_id'] ?? '';
check('the PTK is posted', $r['code'] === 200 && $job !== '', $r);
$vina = pick('Vina', ['interview'], ['kode_talent_request' => $ptk]);
$r = call('GET', "/candidates?job_id=$job"); $rows = $items($r); $l = $rows[0]['lowongan'] ?? [];
check('the job id filter finds her and only her', $r['code'] === 200 && array_column($rows, 'kode') === [$vina], $r);
check('her lowongan: the job id, the position and department of the slot, the location, the recruiter', ($l['job_id'] ?? '') === $job && ($l['posisi']['nama'] ?? '') === 'Recruiter' && !empty($l['department']['nama']) && ($l['lokasi']['kode'] ?? '') === 'OF01-01' && ($l['recruiter']['nik'] ?? '') === '2099200002', $l);
check('tahap_count follows the job filter: one in interview', ($r['json']['tahap_count']['interview'] ?? 0) === 1 && array_sum($r['json']['tahap_count'] ?? []) === 1, $r);
$r = call('GET', "/candidates/$vina"); check('the detail carries the same lowongan', ($items($r)['lowongan']['job_id'] ?? '') === $job, $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
