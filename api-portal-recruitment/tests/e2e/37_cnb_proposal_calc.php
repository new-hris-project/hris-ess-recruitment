<?php
// The C&B proposal versions (spec 2026-11-12-cnb-proposal-versions-design.md): payroll's proposal per candidate, many versions, each kept.
// Covers the stateless calculation (nothing saved), saving (half done keeps the inputs, a full body is calculated and stored), the stored
// reads (list, latest, one version), the lock once a submitted offer letter version uses a version, duplicate into the next version, and the
// submit guard of the offer letter (cnb missing / 409 / the link). Writes nothing to payroll_2026.
// Needs the migrations 2026_11_12_000002 and _000003, the login service on 8124, the access keys hris_web.recruitment.recruitment_cnb_proposal.*
// for the login and the API started with USERS_API_URL (the middleware reads GET /access/me there) and INTERNAL_API_KEY (passScreening()).
// The BPJS amounts below are worked from the dummy payroll masters of 2026-11-12 (template TG001, BPJS TK ESTATE: JHT 2%, JP 1% without a
// cap, base I01+I07+I66+I68+I69+I19; BPJS Kes BK001: 1%, base the same, cap 1,200,000,000); if payroll changes them, the amounts must follow.
// Writes to the shared dummy server: a candidate, a PTK, an offer and its C&B proposal versions.
// Not covered: the 403 of a login without the keys (needs a second login).
// Usage: php tests/e2e/37_cnb_proposal_calc.php <login.json>
require __DIR__ . '/bootstrap.php';

function line($kode, $jumlah, $sisi = 'proposal', $basis = 'gross', $periode = 'bulanan', $peran = null) {
	return ['kode_komponen_gaji' => $kode, 'sisi' => $sisi, 'jumlah' => $jumlah, 'basis' => $basis, 'periode' => $periode, 'peran' => $peran];
}
/** The key exists and is null (?? cannot tell that from a missing key). */
function nul($array, $key) { return is_array($array) && array_key_exists($key, $array) && $array[$key] === null; }
function money($value) { return (float) $value; }

$p = '/offering-proposals';
$t = e2eTr();
$ra = e2eAlasan('E2EOFA', '[E2E] Offering A', 'offering');
$joinDate = date('Y-m-d', strtotime('+30 days'));
$letter = [
	'kode_perusahaan' => 'B01', 'kode_tingkat_jabatan' => 'A1', 'kode_tipe_karyawan' => 'PMN', 'kode_lokasi' => 'DR01',
	'nik_atasan' => $fx['hr'], 'tanggal_bergabung' => $joinDate,
	'gaji_pokok' => 15000000, 'tunjangan_prestasi' => 1000000, 'tunjangan_transport' => 750000,
	'medical_rawat_jalan' => 5000000, 'medical_rawat_inap' => 50000000, 'allowances' => [],
];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Setup: a candidate with a confirmed C&B form, an offering, offer letter version 1\n";
$sari = pick('Sari', ['offering'], ['kode_posisi' => 'JD000', 'is_fresh_graduate' => 1], ['offering' => ['cnb_form']]);
$token = portalLogin($sari);
check('Sari fills in, submits and HR confirms the C&B form (tax status TK/0, expected take-home 6M)', cnbConfirmed($sari, $token));
$cnbId = e2eRows("SELECT id FROM $t.trn_candidate_cnb WHERE kode_candidate = ?", [$sari])[0]['id'] ?? 0;
e2eRun("INSERT INTO $t.trn_candidate_cnb_item (id_candidate_cnb, kode_komponen, sisi, urutan, basis, jumlah, created_at) VALUES (?, 'gaji_pokok', 'current', 1, 'gross', 12000000, NOW())", [$cnbId]);
$r = call('POST', "/candidates/$sari/offerings"); $o = $r['json']['data']['id'] ?? 0; check('HR starts the offering', $r['code'] === 200 && $o, $r);
$r = call('POST', "/offerings/$o/proposals", $letter); $v1 = $r['json']['data']['id'] ?? 0; check('C&B drafts offer letter version 1', $r['code'] === 200 && $v1, $r);
$base = "/candidates/$sari/cnb-proposals";
$countRows = fn() => (int) e2eRows("SELECT COUNT(*) AS n FROM $t.trn_cnb_proposal WHERE kode_candidate = ?", [$sari])[0]['n'];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Before the first version: prefill, empty history, options\n";
$r = call('GET', $base); check('the history is empty', $r['code'] === 200 && ($r['json']['data'] ?? ['x']) === [], $r);
$r = call('GET', "$base/latest"); check('latest with no version -> 404', $r['code'] === 404, $r);
$r = call('GET', "$base/1"); check('version 1 does not exist yet -> 404', $r['code'] === 404, $r);
$r = call('GET', "$base/prefill"); $d = $r['json']['data'] ?? [];
check('prefill: the form\'s tax status, the letter\'s join date, the form\'s own figures, and no component lines', $r['code'] === 200 && ($d['kode_tipe_ptkp'] ?? '') === 'TK/0' && ($d['tanggal_berlaku'] ?? '') === $joinDate && money($d['form']['thp_diharapkan'] ?? 0) === 6000000.0 && !array_key_exists('lines', $d) && !array_key_exists('current', $d), $r);
$formLines = array_column($d['form']['items'] ?? [], 'kode_komponen');
check('prefill shows the form lines by their form names (gaji_pokok)', in_array('gaji_pokok', $formLines, true), $r);

$r = call('GET', "$base/options"); $d = $r['json']['data'] ?? [];
check('options: templates (a list), the component list with I01, no old benefit list', $r['code'] === 200 && is_array($d['templates'] ?? null) && in_array('I01', array_column($d['komponen'] ?? [], 'kode'), true) && !array_key_exists('benefits', $d), $r);
$r = call('GET', "$base/options?kode_template_gaji=TG001"); $d = $r['json']['data'] ?? [];
check('options with a template: its BPJS TK and Kes types', in_array('ESTATE', array_column($d['bpjs_tk'] ?? [], 'kode'), true) && in_array('BK001', array_column($d['bpjs_kes'] ?? [], 'kode'), true), $r);
$r = call('GET', "$base/options?search=THR"); check('the component list can be searched', in_array('I57', array_column($r['json']['data']['komponen'] ?? [], 'kode'), true), $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== The checks on the body (calculate)\n";
$r = call('POST', "$base/calculate", ['lines' => [line('ZZZZZ', 1000)]]); check('an unknown payroll component -> 422', $r['code'] === 422 && ($r['json']['data']['unknown'] ?? []) === ['ZZZZZ'], $r);
$r = call('POST', "$base/calculate", ['kode_template_gaji' => 'ZZZZ']); check('an unknown template -> 422', $r['code'] === 422 && ($r['json']['data']['unknown'] ?? []) === ['kode_template_gaji ZZZZ'], $r);
$r = call('POST', "$base/calculate", ['lines' => [line('I57', 1, 'proposal', 'gross', 'tahunan', 'thr'), line('I58', 1, 'proposal', 'gross', 'tahunan', 'thr')]]); check('two THR lines on one side -> 400', $r['code'] === 400, $r);
$r = call('POST', "$base/calculate", ['lines' => [line('I57', 1, 'current', 'gross', 'tahunan', 'thr'), line('I57', 1, 'proposal', 'gross', 'tahunan', 'thr')]]); check('a THR line on each side is fine', $r['code'] !== 400, $r);
$r = call('POST', "$base/calculate", ['lines' => [line('I01', 1), line('I01', 2)]]); check('the same component twice on one side -> 400', $r['code'] === 400 && ($r['json']['data']['duplicate'] ?? []) === ['proposal I01'], $r);
$r = call('POST', "$base/calculate", ['lines' => [line('I01', 1, 'proposal', 'wrong')]]); check('a wrong basis -> 400', $r['code'] === 400, $r);
$r = call('POST', "$base/calculate", ['lines' => [['kode_komponen_gaji' => 'I01', 'jumlah' => 1, 'basis' => 'gross', 'periode' => 'bulanan']]]); check('a line without a side -> 400', $r['code'] === 400, $r);
$r = call('POST', "$base/calculate", ['kode_tipe_ptkp' => 'NOPE']); check('an unknown tax status -> 400', $r['code'] === 400, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== The stateless calculation: figures back, nothing saved\n";
$lines = [
	line('I01', 12000000, 'current'),
	line('I01', 15000000), line('I19', 2000000), line('I14', 300000, 'proposal', 'nett'),
	line('I57', 15000000, 'proposal', 'gross', 'tahunan', 'thr'), line('I70', 2000000, 'proposal', 'gross', 'tahunan', 'bpc'),
];
$choices = ['tanggal_berlaku' => $joinDate, 'kode_template_gaji' => 'TG001', 'kode_bpjs_tk' => 'ESTATE', 'kode_bpjs_kes' => 'BK001', 'kode_tipe_ptkp' => 'TK/0'];
$r = call('POST', "$base/calculate", ['lines' => $lines]);
check('calculate without the choices -> 422 {missing}', $r['code'] === 422 && in_array('kode_template_gaji', $r['json']['data']['missing'] ?? [], true) && in_array('tanggal_berlaku', $r['json']['data']['missing'] ?? [], true), $r);
$r = call('POST', "$base/calculate", [...$choices, 'lines' => $lines]); $d = $r['json']['data'] ?? []; $h = $d['hasil'] ?? [];
check('calculate with everything: 200, hasil and sheet', $r['code'] === 200 && !empty($h) && !empty($d['sheet']), $r);
// ESTATE on TG001: base I01+I07+I66+I68+I69+I19. CURRENT = I01 12M; PROPOSAL = I01 15M + I19 2M = 17M
check('CURRENT BPJS: JHT -240,000, JP -120,000, Kes -120,000 (base 12M)', money($h['current']['bpjs']['jht']['jumlah'] ?? 0) === -240000.0 && money($h['current']['bpjs']['jp']['jumlah'] ?? 0) === -120000.0 && money($h['current']['bpjs']['kes']['jumlah'] ?? 0) === -120000.0, $r);
check('PROPOSAL BPJS: JHT -340,000, JP -170,000, Kes -170,000 (base 17M; I14 and the annual lines are not in the formula)', money($h['proposal']['bpjs']['jht']['jumlah'] ?? 0) === -340000.0 && money($h['proposal']['bpjs']['jp']['jumlah'] ?? 0) === -170000.0 && money($h['proposal']['bpjs']['kes']['jumlah'] ?? 0) === -170000.0, $r);
check('monthly cash: PROPOSAL gross 17M + nett 300k; CURRENT gross 12M', money($h['proposal']['bulanan_gross'] ?? 0) === 17000000.0 && money($h['proposal']['bulanan_nett'] ?? 0) === 300000.0 && money($h['current']['bulanan_gross'] ?? 0) === 12000000.0, $r);
$yr = fn(string $row, string $key) => money($h['proposal']['pajak'][$row]['setahun'][$key] ?? -1);
check('Pasal 17 per year: gross monthly 17M x 12 (the nett 300k stays out), THR adds 15M, BPC 2M more', $yr('bulanan', 'gaji') === 204000000.0 && $yr('thr', 'tahunan') === 15000000.0 && $yr('bpc', 'tahunan') === 17000000.0, $r);
check('monthly tax = yearly tax / 12; THR tax = yearly with THR - without', money($h['proposal']['pajak']['bulanan']['jumlah'] ?? 0) === -round($yr('bulanan', 'pajak') / 12) && money($h['proposal']['pajak']['thr']['jumlah'] ?? 0) === -round($yr('thr', 'pajak') - $yr('bulanan', 'pajak')), $r);
check('PTKP TK/0 = 54,000,000 and the effective date is the rate date', money($h['sumber']['ptkp'] ?? 0) === 54000000.0 && ($h['sumber']['kode_tipe_ptkp'] ?? '') === 'TK/0' && ($h['sumber']['tanggal'] ?? '') === $joinDate, $r);
check('the variance is there (gross monthly +5M), and the yearly gross counts the nett allowance', money($h['selisih']['bulanan_gross']['selisih'] ?? 0) === 5000000.0 && money($h['proposal']['total']['gross_tahunan'] ?? 0) === (17300000.0 * 12 + 17000000.0), $r);
$sheet = $d['sheet'] ?? [];
check('the sheet view: basic_salary has the payroll id I01, both columns and the variance', ($sheet['cash_monthly']['gross']['basic_salary']['kode'] ?? '') === 'I01' && money($sheet['cash_monthly']['gross']['basic_salary']['current'] ?? 0) === 12000000.0 && money($sheet['cash_monthly']['gross']['basic_salary']['proposal'] ?? 0) === 15000000.0 && money($sheet['cash_monthly']['gross']['basic_salary']['variance'] ?? 0) === 3000000.0, $r);
check('the sheet view: the JHT row has its id D03, the base, the code formula and an explanation', ($sheet['deductions_monthly']['bpjs_jht']['kode'] ?? '') === 'D03' && money($sheet['deductions_monthly']['bpjs_jht']['detail']['proposal']['base'] ?? 0) === 17000000.0 && ($sheet['deductions_monthly']['bpjs_jht']['formula'] ?? '') === 'I01+I07+I66+I68+I69+I19' && str_contains($sheet['deductions_monthly']['bpjs_jht']['explanation']['proposal'] ?? '', '2% x 17,000,000 = -340,000'), $r);
check('the sheet view: THR has its id I57 and a tax row with the bracket in its formula', ($sheet['annual_cash']['thr']['kode'] ?? '') === 'I57' && str_contains($sheet['annual_cash']['thr']['tax']['explanation']['proposal'] ?? '', 'bracket') && str_contains($sheet['annual_cash']['thr']['tax']['formula'] ?? '', 'I57'), $r);
check('calculate saved nothing', $countRows() === 0);
$r = call('POST', "$base/calculate", [...$choices, 'lines' => [line('I01', 20000000)]]);
check('a different salary is worked out (JHT -400,000), still nothing saved', money($r['json']['data']['hasil']['proposal']['bpjs']['jht']['jumlah'] ?? 0) === -400000.0 && $countRows() === 0, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Saving: half done keeps the inputs, a full body is calculated and stored\n";
$r = call('POST', $base, ['lines' => $lines]); $d = $r['json']['data'] ?? [];
check('POST without the choices: 200, version 1, inputs kept, blocked_by says what is missing, no snapshot', $r['code'] === 200 && ($d['versi'] ?? 0) === 1 && in_array('kode_template_gaji', $r['json']['blocked_by'] ?? [], true) && nul($d, 'dihitung_at') && count($d['proposal'] ?? []) === 5 && count($d['current'] ?? []) === 1 && ($d['locked'] ?? true) === false, $r);
$r = call('POST', "$p/$v1/submit"); check('the offer letter cannot go to VP HR with an uncalculated C&B proposal -> 422, cnb missing', $r['code'] === 422 && in_array('cnb', $r['json']['data']['missing'] ?? [], true), $r);
$r = call('PUT', "$base/1", [...$choices, 'kode_template_gaji' => 'TG001', 'kode_bpjs_tk' => 'TRAINEE', 'lines' => $lines]);
check('a BPJS TK type that is not a Salary Template -> kept but blocked', $r['code'] === 200 && (bool) array_intersect(['unsupported_bpjs_formula', 'bpjs_tk_formula'], $r['json']['blocked_by'] ?? []) && nul($r['json']['data'] ?? [], 'dihitung_at'), $r);
$benefits = [['nama' => 'Medical Outpatient', 'cnb_isian' => 'teks', 'nilai_current' => ['keterangan' => 'Sesuai kebijakan lama'], 'nilai_proposal' => ['keterangan' => 'Rp 25 juta / tahun'], 'keterangan' => null]];
$r = call('PUT', "$base/1", [...$choices, 'lines' => $lines, 'benefits' => $benefits]); $d = $r['json']['data'] ?? []; $h = $d['hasil'] ?? [];
check('PUT with everything: 200, still version 1, nothing blocked, snapshot made', $r['code'] === 200 && ($d['versi'] ?? 0) === 1 && ($r['json']['blocked_by'] ?? ['x']) === [] && !empty($d['dihitung_at']) && ($d['missing'] ?? ['x']) === [], $r);
check('the stored figures are the same as the stateless ones (JHT -340,000)', money($h['proposal']['bpjs']['jht']['jumlah'] ?? 0) === -340000.0 && money($h['current']['bpjs']['jht']['jumlah'] ?? 0) === -240000.0, $r);
check('the benefit row is kept with its name', count($d['benefits'] ?? []) === 1 && ($d['benefits'][0]['nilai_proposal']['keterangan'] ?? '') === 'Rp 25 juta / tahun' && ($d['benefits'][0]['nama'] ?? '') !== '', $r);
check('still one row for the candidate (a save of a version does not make another)', $countRows() === 1);
$r = call('PUT', "$base/99", ['lines' => []]); check('PUT of a version that does not exist -> 404', $r['code'] === 404, $r);

echo "\n=== Reading: the stored version, no recalculation\n";
$r = call('GET', "$base/1"); $d = $r['json']['data'] ?? [];
check('GET /1: the stored sheet, lines and snapshot', $r['code'] === 200 && ($d['sheet']['cash_monthly']['gross']['basic_salary']['kode'] ?? '') === 'I01' && count($d['proposal'] ?? []) === 5 && !empty($d['dihitung_at']), $r);
$r = call('GET', "$base/latest"); check('latest is version 1', $r['code'] === 200 && ($r['json']['data']['versi'] ?? 0) === 1, $r);
$r = call('GET', $base); $d = $r['json']['data'] ?? [];
check('the list: one row, not locked, with the stored totals', count($d) === 1 && ($d[0]['locked'] ?? true) === false && ($d[0]['total']['proposal'] ?? null) !== null && ($d[0]['total']['current'] ?? null) !== null, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Submit locks the version it used\n";
$r = call('POST', "$p/$v1/submit"); check('submit now passes', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'submitted', $r);
$link = e2eRows("SELECT id_cnb_proposal FROM $t.trn_offering_proposal WHERE id = ?", [$v1])[0]['id_cnb_proposal'] ?? null;
$cnb1 = e2eRows("SELECT id FROM $t.trn_cnb_proposal WHERE kode_candidate = ? AND versi = 1", [$sari])[0]['id'] ?? 0;
check('the letter version points at C&B proposal version 1', $cnb1 && (int) $link === (int) $cnb1);
$r = call('GET', "$base/1"); $d = $r['json']['data'] ?? [];
check('version 1 is locked and says which letter version used it', ($d['locked'] ?? false) === true && ($d['digunakan_oleh'][0]['id_offering_proposal'] ?? 0) === $v1 && ($d['digunakan_oleh'][0]['status'] ?? '') === 'submitted', $r);
$r = call('PUT', "$base/1", [...$choices, 'lines' => [line('I01', 1)]]); check('PUT of a locked version -> 409', $r['code'] === 409, $r);
$r = call('POST', "$base/calculate", [...$choices, 'lines' => $lines]); check('calculate still works for a locked one (it saves nothing)', $r['code'] === 200, $r);
check('and the locked version kept its lines', count(call('GET', "$base/1")['json']['data']['proposal'] ?? []) === 5);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== VP HR sends it back: the next offer needs a new C&B proposal version\n";
$r = call('POST', "$p/$v1/revise", ['kode_alasan' => $ra, 'catatan' => 'e2e']); check('VP HR asks for a revision', $r['code'] === 200, $r);
$r = call('POST', "/offerings/$o/proposals", []); $v2 = $r['json']['data']['id'] ?? 0; check('C&B drafts offer letter version 2', $r['code'] === 200 && $v2, $r);
$r = call('POST', "$p/$v2/submit"); check('submit of v2 with the same C&B proposal -> 409 (it was already sent)', $r['code'] === 409 && $countRows() === 1, $r);
$r = call('POST', "$base/1/duplicate"); $d = $r['json']['data'] ?? [];
check('duplicate: version 2, copied from version 1, calculated again, not locked', $r['code'] === 200 && ($d['versi'] ?? 0) === 2 && ($d['id_sumber'] ?? 0) === $cnb1 && !empty($d['dihitung_at']) && ($d['locked'] ?? true) === false && count($d['proposal'] ?? []) === 5 && count($d['current'] ?? []) === 1 && count($d['benefits'] ?? []) === 1, $r);
check('the copy has the same figures (JHT -340,000)', money($d['hasil']['proposal']['bpjs']['jht']['jumlah'] ?? 0) === -340000.0, $r);
$r = call('GET', "$base/1"); check('version 1 is untouched and still locked', ($r['json']['data']['locked'] ?? false) === true && count($r['json']['data']['proposal'] ?? []) === 5, $r);
$r = call('GET', "$base/latest"); check('latest is now version 2', ($r['json']['data']['versi'] ?? 0) === 2, $r);
$r = call('PUT', "$base/2", [...$choices, 'lines' => [line('I01', 12000000, 'current'), line('I01', 16000000)]]); $d = $r['json']['data'] ?? [];
check('payroll changes version 2 (salary 16M): saved and calculated, JHT -320,000', $r['code'] === 200 && ($d['versi'] ?? 0) === 2 && count($d['proposal'] ?? []) === 1 && money($d['hasil']['proposal']['bpjs']['jht']['jumlah'] ?? 0) === -320000.0, $r);
$r = call('POST', "$p/$v2/submit"); check('and v2 can be submitted now', $r['code'] === 200, $r);
$cnb2 = e2eRows("SELECT id FROM $t.trn_cnb_proposal WHERE kode_candidate = ? AND versi = 2", [$sari])[0]['id'] ?? 0;
$link2 = e2eRows("SELECT id_cnb_proposal FROM $t.trn_offering_proposal WHERE id = ?", [$v2])[0]['id_cnb_proposal'] ?? null;
check('the new letter version points at C&B proposal version 2', $cnb2 && (int) $link2 === (int) $cnb2);

$r = call('GET', $base); $d = $r['json']['data'] ?? [];
check('the history: version 2 first, both locked, each with its letter version', count($d) === 2 && ($d[0]['versi'] ?? 0) === 2 && ($d[1]['versi'] ?? 0) === 1 && ($d[0]['locked'] ?? false) && ($d[1]['locked'] ?? false) && ($d[0]['digunakan_oleh'][0]['id_offering_proposal'] ?? 0) === $v2 && ($d[1]['digunakan_oleh'][0]['id_offering_proposal'] ?? 0) === $v1, $r);
$r = call('POST', "$base/9/duplicate"); check('duplicate of a version that does not exist -> 404', $r['code'] === 404, $r);
$r = call('GET', "/portal/offering", null, $token); check('the candidate\'s portal does not show the C&B proposal', !array_key_exists('cnb_proposal', $r['json']['data'] ?? []) && !array_key_exists('calc', $r['json']['data'] ?? []), $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
