<?php
// The C&B form as a recruitment-process form (spec 2026-11-11-cnb-form-design.md): it belongs to the candidate, a template puts it
// on any step, the candidate fills it in Portal 2 (/portal/cnb), HR confirms it with the form review, and the step only passes then.
// The offering side (proposal gate, letters) is in suite 04. Needs the migration 2026_11_11_000001, the login service on 8124 and
// the server started with INTERNAL_API_KEY (passScreening()).
// Usage: php tests/e2e/36_cnb_form.php <login.json>
require __DIR__ . '/bootstrap.php';

function cnbOf($cand) { return call('GET', "/candidates/$cand/cnb"); }
function cnbReview($cand, $keputusan, $submittedAt, $catatan = null) {
	return call('POST', "/candidates/$cand/forms/cnb_form/review", array_filter(['keputusan' => $keputusan, 'submitted_at' => $submittedAt, 'catatan' => $catatan], fn($v) => $v !== null));
}
$pdf = fn() => file_of("$dir/cv.pdf", 'application/pdf');

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Ria: the C&B form on the psychotest step (not the offering), filled in, confirmed, the step passes\n";
$ria = pick('Ria', ['psychotest'], ['is_fresh_graduate' => 1], ['psychotest' => ['cnb_form']]);
$r = call('GET', "/candidates/$ria/forms"); $form = array_values(array_filter($r['json']['data'] ?? [], fn($f) => ($f['jenis_form'] ?? '') === 'cnb_form'))[0] ?? [];
check('the C&B form is in her process, on the psychotest step, not started', ($form['tahapan'] ?? '') === 'psychotest' && ($form['status'] ?? '') === 'not_started', $r);
$r = cnbOf($ria); check('HR: no form row before the candidate opens it -> 404', $r['code'] === 404, $r);
$r = cnbReview($ria, 'confirmed', '2026-01-01 00:00:00'); check('HR reviews a form nobody submitted -> 409', $r['code'] === 409, $r);

$token = portalLogin($ria);
$r = call('GET', '/portal/cnb', null, $token);
check('portal: the blank form (status not_started, no lines, name and birth date)', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'not_started' && ($r['json']['data']['items'] ?? null) === [] && ($r['json']['data']['nama'] ?? '') === 'Ria Sim' && ($r['json']['data']['tanggal_lahir'] ?? '') === '1995-01-01', $r);
$r = cnbOf($ria); check('HR sees it now', $r['code'] === 200 && ($r['json']['data']['submitted_at'] ?? 1) === null, $r);
$r = call('GET', '/portal/offering', null, $token); check('portal: no offering at all -> 404 (the form does not need one)', $r['code'] === 404, $r);

echo "\n  -- the lines\n";
$lainnya = fn(int $n, string $sisi, string $basis) => ['kode_komponen' => 'tunjangan_lainnya', 'sisi' => $sisi, 'urutan' => $n, 'basis' => $basis, 'jumlah' => $n * 100000, 'keterangan' => "Tunjangan $n"];
$seven = array_map(fn($n) => $lainnya($n, 'expected', 'gross'), range(1, 7));
$r = call('PUT', '/portal/cnb', ['items' => [...$seven, $lainnya(8, 'expected', 'gross')]], $token); check('an 8th Tunjangan lainnya line -> 400', $r['code'] === 400, $r);
$r = call('PUT', '/portal/cnb', ['items' => [$lainnya(2, 'expected', 'gross'), $lainnya(2, 'expected', 'nett')]], $token); check('the same line number twice -> 400', $r['code'] === 400, $r);
$r = call('PUT', '/portal/cnb', ['items' => [['kode_komponen' => 'gaji_pokok', 'sisi' => 'expected', 'urutan' => 2, 'basis' => 'gross', 'jumlah' => 1]]], $token); check('line 2 of gaji pokok (one line only) -> 400', $r['code'] === 400, $r);
$r = call('PUT', '/portal/cnb', ['items' => [['kode_komponen' => 'gaji_pokok', 'sisi' => 'expected', 'basis' => 'gross', 'jumlah' => 1, 'tenor_tahun' => 3]]], $token); check('tenor on gaji pokok -> 400', $r['code'] === 400, $r);
$r = call('PUT', '/portal/cnb', ['items' => [['kode_komponen' => 'bpjs_kesehatan', 'sisi' => 'expected', 'ya_tidak' => true, 'keterangan' => 'x']]], $token); check('text on a yes/no line -> 400', $r['code'] === 400, $r);
$r = call('PUT', '/portal/cnb', ['items' => [['kode_komponen' => 'car_ownership_program', 'sisi' => 'expected', 'ya_tidak' => true, 'tenor_tahun' => 100]]], $token); check('tenor of 100 years -> 400', $r['code'] === 400, $r);

$items = [
	['kode_komponen' => 'gaji_pokok', 'sisi' => 'expected', 'basis' => 'gross', 'jumlah' => 9000000],
	...$seven,
	$lainnya(1, 'current', 'nett'),
	['kode_komponen' => 'kendaraan_operasional', 'sisi' => 'expected', 'ya_tidak' => true, 'keterangan' => 'Toyota Innova, plafon 300jt'],
	['kode_komponen' => 'car_ownership_program', 'sisi' => 'expected', 'ya_tidak' => true, 'jumlah' => 250000000, 'tenor_tahun' => 5],
	['kode_komponen' => 'car_ownership_program', 'sisi' => 'current', 'ya_tidak' => false],
];
$r = call('PUT', '/portal/cnb', ['kode_tipe_ptkp' => 'TK/0', 'thp_diharapkan' => 8000000, 'items' => $items], $token);
check('Ria saves 7 Tunjangan lainnya lines, the vehicle text and the car ownership plafon + tenor', $r['code'] === 200 && count($r['json']['data']['items'] ?? []) === count($items), $r);
$byKey = [];
foreach ($r['json']['data']['items'] ?? [] as $i) $byKey[$i['kode_komponen'] . '|' . $i['sisi'] . '|' . $i['urutan']] = $i;
check('the lines come back with their line number, text and tenor',
	($byKey['tunjangan_lainnya|expected|7']['keterangan'] ?? '') === 'Tunjangan 7' && (float) ($byKey['tunjangan_lainnya|expected|7']['jumlah'] ?? 0) === 700000.0
	&& ($byKey['kendaraan_operasional|expected|1']['keterangan'] ?? '') === 'Toyota Innova, plafon 300jt'
	&& ($byKey['car_ownership_program|expected|1']['tenor_tahun'] ?? 0) === 5 && (float) ($byKey['car_ownership_program|expected|1']['jumlah'] ?? 0) === 250000000.0
	&& ($byKey['tunjangan_lainnya|current|1']['basis'] ?? '') === 'nett', $r);
$r = call('PUT', '/portal/cnb', ['items' => [['kode_komponen' => 'tunjangan_lainnya', 'sisi' => 'expected', 'urutan' => 3, 'jumlah' => 5]]], $token); check('save a line with an amount and no basis (allowed while saving)', $r['code'] === 200, $r);
$r = call('POST', '/portal/cnb/submit', null, $token);
$miss = $r['json']['data']['missing'] ?? [];
check('submit: 422 lists the missing basis by line number, and the missing expected gaji pokok', $r['code'] === 422 && in_array('tunjangan_lainnya.expected.3.basis', $miss, true) && in_array('gaji_pokok.expected', $miss, true), $r);
$r = call('PUT', '/portal/cnb', ['items' => $items], $token); check('Ria puts her lines back', $r['code'] === 200, $r);
$r = call('PUT', '/portal/cnb', ['posisi_saat_ini' => 'Fresh grad'], $token); check('a header-only save keeps the lines', $r['code'] === 200 && count($r['json']['data']['items'] ?? []) === count($items), $r);
$r = call('POST', '/portal/cnb/payslips', ['file' => $pdf()], $token, true); check('a pay slip is allowed to a fresh graduate too', $r['code'] === 200, $r);

echo "\n  -- the step does not pass until HR confirms the form\n";
$r = call('POST', "/candidates/$ria/steps/psychotest/result", ['hasil' => 'passed']);
$s = state($ria); check('HR passes the psychotest, but the step is not passed: its C&B form is not confirmed', $s['steps']['psychotest'] !== 'passed', $r);
$r = call('POST', '/portal/cnb/submit', null, $token); $submitted = $r['json']['data']['submitted_at'] ?? '';
check('Ria submits the form', $r['code'] === 200 && $submitted !== '' && ($r['json']['data']['status'] ?? '') === 'submitted', $r);
$r = call('PUT', '/portal/cnb', ['posisi_saat_ini' => 'x'], $token); check('portal: editing while it waits for HR -> 409, reason submitted', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'submitted', $r);
$r = call('POST', '/portal/cnb/submit', null, $token); check('portal: submitting twice -> 409', $r['code'] === 409, $r);
$r = call('GET', '/candidate-forms?jenis_form=cnb_form&per_page=100'); $queued = array_column(array_column($r['json']['data'] ?? [], 'candidate'), 'kode');
check("HR's queue lists the submitted C&B form", in_array($ria, $queued, true), $r);
$r = cnbReview($ria, 'rejected', '2020-01-01 00:00:00', 'x'); check('HR reviews a stale submission -> 409', $r['code'] === 409, $r);
$r = cnbReview($ria, 'rejected', $submitted, 'Lengkapi pajak'); check('HR rejects it with a note', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'rejected', $r);
$r = call('GET', '/portal/cnb', null, $token); check('portal: Ria sees the note and the form is unlocked', ($r['json']['data']['status'] ?? '') === 'rejected' && ($r['json']['data']['catatan'] ?? '') === 'Lengkapi pajak' && ($r['json']['data']['submitted_at'] ?? 1) === null, $r);
$r = call('PUT', '/portal/cnb', ['kode_tipe_ptkp' => 'K/0'], $token); check('Ria corrects the tax status', $r['code'] === 200, $r);
$r = call('POST', '/portal/cnb/submit', null, $token); $submitted = $r['json']['data']['submitted_at'] ?? '';
check('and submits again', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'submitted', $r);
$r = cnbReview($ria, 'confirmed', $submitted); check('HR confirms it', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'confirmed', $r);
$s = state($ria); check('now the psychotest step passed', $s['steps']['psychotest'] === 'passed');
$r = call('PUT', '/portal/cnb', ['posisi_saat_ini' => 'x'], $token); check('portal: a confirmed form cannot change -> 409, reason not_returned', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'not_returned', $r);
$r = cnbReview($ria, 'rejected', $submitted); check('HR rejecting a confirmed form -> 409', $r['code'] === 409, $r);
$hr = cnbOf($ria)['json']['data'] ?? [];
check('HR reads the finished form: 11 lines, 1 pay slip, K/0, confirmed', count($hr['items'] ?? []) === count($items) && count($hr['payslips'] ?? []) === 1 && ($hr['kode_tipe_ptkp'] ?? '') === 'K/0' && ($hr['status'] ?? '') === 'confirmed', ['code' => 0, 'raw' => json_encode($hr)]);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Gita: the form sits on the last stage; it opens with its stage\n";
$gita = pick('Gita', ['screening'], ['is_fresh_graduate' => 1], ['onboarding' => ['cnb_form']]);
$gtoken = portalLogin($gita);
$r = call('GET', '/portal/cnb', null, $gtoken); check('portal: she can look at the form before its stage opens', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'not_started', $r);
$r = call('PUT', '/portal/cnb', ['kode_tipe_ptkp' => 'TK/0'], $gtoken); check('but not fill it in: 409, reason not_open', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'not_open', $r);
$r = call('POST', '/portal/cnb/payslips', ['file' => $pdf()], $gtoken, true); check('nor upload a pay slip -> 409', $r['code'] === 409, $r);
passScreening($gita);
$r = call('PUT', '/portal/cnb', ['kode_tipe_ptkp' => 'TK/0', 'thp_diharapkan' => 5000000, 'items' => [['kode_komponen' => 'gaji_pokok', 'sisi' => 'expected', 'basis' => 'gross', 'jumlah' => 5500000]]], $gtoken);
check('when screening has passed the stage is open: she saves it', $r['code'] === 200, $r);
check('and the whole thing is confirmed by HR', (function () use ($gita, $gtoken) {
	$r = call('POST', '/portal/cnb/submit', null, $gtoken);
	return $r['code'] === 200 && cnbReview($gita, 'confirmed', $r['json']['data']['submitted_at'] ?? '')['code'] === 200;
})());

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Another candidate, a process without a C&B form\n";
$omar = pick('Omar', ['interview']);
$otoken = portalLogin($omar);
$r = call('GET', '/portal/cnb', null, $otoken); check('portal: GET -> 404', $r['code'] === 404, $r);
$r = call('PUT', '/portal/cnb', ['kode_tipe_ptkp' => 'TK/0'], $otoken); check('portal: PUT -> 404', $r['code'] === 404, $r);
$r = call('POST', '/portal/cnb/submit', null, $otoken); check('portal: submit -> 404', $r['code'] === 404, $r);
$r = cnbOf($omar); check('HR: GET -> 404', $r['code'] === 404, $r);
$r = call('POST', "/candidates/$omar/forms/cnb_form/review", ['keputusan' => 'confirmed', 'submitted_at' => '2026-01-01 00:00:00']); check('HR: review -> 404', $r['code'] === 404, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Routes that are gone, and the masters\n";
foreach ([['PUT', '/portal/offering/cnb'], ['POST', '/portal/offering/cnb/submit'], ['POST', '/portal/offering/payslips'], ['POST', '/offerings/1/cnb/reopen'], ['GET', '/offerings/1/payslips/1/file']] as [$m, $path]) {
	$r = call($m, $path, null, $m === 'PUT' || $path === '/portal/offering/payslips' || $path === '/portal/offering/cnb/submit' ? $otoken : true);
	check("$m $path is gone (404 or 405)", in_array($r['code'], [404, 405], true), $r);
}
$r = call('GET', '/portal/masters', null, $otoken); $ms = $r['json']['data'] ?? [];
$tl = array_values(array_filter($ms['cnb_komponen'] ?? [], fn($x) => $x['kode'] === 'tunjangan_lainnya'))[0] ?? [];
$kv = array_values(array_filter($ms['cnb_komponen'] ?? [], fn($x) => $x['kode'] === 'kendaraan_operasional'))[0] ?? [];
$co = array_values(array_filter($ms['cnb_komponen'] ?? [], fn($x) => $x['kode'] === 'car_ownership_program'))[0] ?? [];
check('masters: Tunjangan lainnya has 7 lines with the Excel form\'s defaults', ($tl['maks_baris'] ?? 0) === 7 && ($tl['basis_default'][2] ?? []) === ['current' => 'gross', 'expected' => 'nett'], $tl);
check('masters: the vehicle takes text, the car ownership program takes plafon and tenor', in_array('keterangan', $kv['kolom'] ?? [], true) && in_array('tenor_tahun', $co['kolom'] ?? [], true) && in_array('jumlah', $co['kolom'] ?? [], true) && ($co['basis_default'] ?? 1) === null, ['code' => 0, 'raw' => json_encode([$kv, $co])]);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
