<?php
// Offering: C&B form, versions, VP HR, negotiation, signed letter, and the bad endings.
// Usage: php tests/e2e/04_offering.php <login.json>
require __DIR__ . '/bootstrap.php';

// ===== Offering end to end =====
$pdf = fn() => file_of("$dir/cv.pdf", 'application/pdf');
$png = fn() => file_of("$dir/ktp.png", 'image/png');
$txt = fn() => file_of("$dir/cv.txt", 'text/plain');
$umum = call('GET', '/alasan/dropdown?kategori=umum')['json']['data'][0]['kode'] ?? '';
$p = '/offering-proposals';
function offering($id) { return call('GET', "/offerings/$id")['json']['data'] ?? []; }
function version($id, $versi) { foreach (offering($id)['proposals'] ?? [] as $v) if ($v['versi'] === $versi) return $v; return []; }
$letterFields = [
	'kode_perusahaan' => 'B01', 'kode_tingkat_jabatan' => 'A1', 'kode_tipe_karyawan' => 'CON', 'kode_lokasi' => 'DR01',
	'nik_atasan' => $fx['hr'], 'tanggal_bergabung' => date('Y-m-d', strtotime('+30 days')),
	'gaji_pokok' => 15000000, 'tunjangan_prestasi' => 1000000, 'tunjangan_transport' => 750000,
	'medical_rawat_jalan' => 5000000, 'medical_rawat_inap' => 50000000,
	'allowances' => [['jenis' => 'negosiasi', 'nama' => 'Tunjangan Rumah', 'jumlah' => 2000000], ['jenis' => 'mapping', 'nama' => 'Tunjangan Site', 'jumlah' => 1500000]],
];
$cnbFull = [
	'kode_tipe_ptkp' => 'K/1', 'posisi_saat_ini' => 'Senior Engineer', 'perusahaan_saat_ini' => 'PT Lama',
	'thp_saat_ini' => 11000000, 'thp_diharapkan' => 14000000,
	'items' => [
		['kode_komponen' => 'gaji_pokok', 'sisi' => 'current', 'basis' => 'gross', 'jumlah' => 12000000],
		['kode_komponen' => 'gaji_pokok', 'sisi' => 'expected', 'basis' => 'gross', 'jumlah' => 15000000],
		['kode_komponen' => 'tunjangan_lainnya', 'sisi' => 'current', 'basis' => 'nett', 'jumlah' => 500000, 'keterangan' => 'Tunjangan rumah'],
		['kode_komponen' => 'thr', 'sisi' => 'expected', 'basis' => 'gross', 'jumlah' => 15000000],
		['kode_komponen' => 'bpjs_kesehatan', 'sisi' => 'current', 'ya_tidak' => true],
		['kode_komponen' => 'bpjs_kesehatan', 'sisi' => 'expected', 'ya_tidak' => true],
		['kode_komponen' => 'hari_cuti', 'sisi' => 'expected', 'hari' => 14],
		['kode_komponen' => 'benefit_lainnya', 'sisi' => 'expected', 'keterangan' => 'Laptop kantor'],
	],
];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Reasons\n";
// two fixed offering reasons, reused by every run (e2eAlasan creates them once)
$ra = e2eAlasan('E2EOFA', '[E2E] Offering A', 'offering'); $rb = e2eAlasan('E2EOFB', '[E2E] Offering B', 'offering');
check('the two [E2E] offering reasons are there', $ra !== '' && $rb !== '');
$r = call('GET', "/alasan/$ra"); check('an offering reason reads as kategori offering', ($r['json']['data']['kategori'] ?? '') === 'offering', $r);
$r = call('POST', '/alasan', ['kode' => 'X' . $run, 'nama' => 'x', 'kategori' => 'lain']); check('unknown kategori -> 400', $r['code'] === 400, $r);
$r = call('GET', '/alasan/dropdown?kategori=offering'); check('filter by kategori', !array_diff([$ra, $rb], array_column($r['json']['data'] ?? [], 'kode')) && !in_array($umum, array_column($r['json']['data'] ?? [], 'kode'), true), $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Kiki: C&B form, three versions, a late negotiation, signed letter accepted\n";
// the C&B form is a template form now: it sits on the offering step of Kiki's template, the candidate fills it in Portal 2 before
// C&B drafts a proposal, and HR confirms it with the form review
$kiki = pick('Kiki', ['offering'], ['kode_posisi' => 'JD000'], ['offering' => ['cnb_form']]);
$omar = pick('Omar', ['interview']);
$r = call('POST', "/candidates/$omar/offerings"); check('offering not in the process -> 409', $r['code'] === 409, $r);
$token = portalLogin($kiki);
$r = call('GET', "/portal/offering", null, $token); check('portal: no offering before HR starts it -> 404', $r['code'] === 404, $r);
$r = call('POST', "/candidates/$kiki/offerings"); $o = $r['json']['data']['id'] ?? 0;
check('HR starts the offering (it holds no C&B form any more)', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'open' && !array_key_exists('cnb', $r['json']['data'] ?? []), $r);
$s = state($kiki); check('step in_progress', $s['steps']['offering'] === 'in_progress');
$r = call('POST', "/candidates/$kiki/offerings"); check('a second open offering -> 409', $r['code'] === 409, $r);
$r = call('POST', "/offerings/$o/proposals", []); check('a proposal before the C&B form -> 409', $r['code'] === 409, $r);

$r = call('POST', "/portal/job-experiences", ['nama_perusahaan' => 'PT Lama', 'posisi_terakhir' => 'Engineer', 'tanggal_mulai' => '2020-01'], $token); check('Kiki adds a job experience on her profile', $r['code'] === 200, $r);
$r = call('GET', "/portal/cnb", null, $token);
check('portal: the form pre-fills position and company from the job experience', $r['code'] === 200 && ($r['json']['data']['posisi_saat_ini'] ?? '') === 'Engineer' && ($r['json']['data']['perusahaan_saat_ini'] ?? '') === 'PT Lama' && ($r['json']['data']['nama'] ?? '') === 'Kiki Sim', $r);
$r = call('GET', "/portal/offering", null, $token);
check('portal: no letter yet', array_key_exists('letter', $r['json']['data'] ?? []) && $r['json']['data']['letter'] === null && !array_key_exists('cnb', $r['json']['data'] ?? []), $r);

$r = call('PUT', "/portal/cnb", ['items' => [['kode_komponen' => 'gaji_pokok', 'sisi' => 'current', 'ya_tidak' => true]]], $token); check('ya_tidak on an amount line -> 400', $r['code'] === 400, $r);
$r = call('PUT', "/portal/cnb", ['items' => [['kode_komponen' => 'thr', 'sisi' => 'current', 'jumlah' => 1], ['kode_komponen' => 'thr', 'sisi' => 'current', 'jumlah' => 2]]], $token); check('the same line twice -> 400', $r['code'] === 400, $r);
$r = call('PUT', "/portal/cnb", ['kode_tipe_ptkp' => 'X/9'], $token); check('unknown tax status -> 400', $r['code'] === 400, $r);
$r = call('PUT', "/portal/cnb", ['items' => [['kode_komponen' => 'gaji_pokok', 'sisi' => 'expected', 'jumlah' => 15000000]]], $token); check('Kiki saves half a form', $r['code'] === 200, $r);
$r = call('POST', "/portal/cnb/submit", null, $token);
$miss = $r['json']['data']['missing'] ?? [];
check('submit too early -> 422 listing what is missing', $r['code'] === 422 && !array_diff(['kode_tipe_ptkp', 'thp_diharapkan', 'gaji_pokok.current', 'thp_saat_ini', 'payslip', 'gaji_pokok.expected.basis'], $miss), $r);
$r = call('PUT', "/portal/cnb", $cnbFull, $token); check('Kiki fills in the whole form', $r['code'] === 200 && count($r['json']['data']['items'] ?? []) === 8, $r);
$r = call('POST', "/portal/cnb/submit", null, $token); check('still no pay slip -> 422', $r['code'] === 422 && ($r['json']['data']['missing'] ?? []) === ['payslip'], $r);
$r = call('POST', "/portal/cnb/payslips", ['file' => $txt()], $token, true); check('pay slip .txt -> 400', $r['code'] === 400, $r);
foreach ([$pdf, $png, $pdf] as $i => $f) { $r = call('POST', "/portal/cnb/payslips", ['file' => $f()], $token, true); }
check('three pay slips uploaded', $r['code'] === 200 && count($r['json']['data']['payslips'] ?? []) === 3, $r);
$r = call('POST', "/portal/cnb/payslips", ['file' => $pdf()], $token, true); check('a fourth -> 409', $r['code'] === 409, $r);
$slip = call('GET', "/portal/cnb", null, $token); $slipId = $slip['json']['data']['payslips'][0]['id'] ?? 0;
$r = call('DELETE', "/portal/cnb/payslips/$slipId", null, $token); check('Kiki deletes one', $r['code'] === 200 && count($r['json']['data']['payslips'] ?? []) === 2, $r);
$r = call('POST', "/portal/cnb/submit", null, $token); check('Kiki submits the C&B form', $r['code'] === 200 && !empty($r['json']['data']['submitted_at']) && ($r['json']['data']['status'] ?? '') === 'submitted', $r);
$firstSubmit = $r['json']['data']['submitted_at'] ?? '';
$r = call('PUT', "/portal/cnb", ['thp_diharapkan' => 1], $token); check('editing after submit -> 409, reason submitted', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'submitted', $r);
$r = call('POST', "/portal/cnb/payslips", ['file' => $pdf()], $token, true); check('a pay slip after submit -> 409', $r['code'] === 409, $r);

$cnb = call('GET', "/candidates/$kiki/cnb")['json']['data'] ?? [];
check('HR sees the form: 8 lines, 2 pay slips, name, ptkp', count($cnb['items'] ?? []) === 8 && count($cnb['payslips'] ?? []) === 2 && ($cnb['nama'] ?? '') === 'Kiki Sim' && ($cnb['kode_tipe_ptkp'] ?? '') === 'K/1');
check('pay slip paths are hidden', !array_key_exists('file_url', $cnb['payslips'][0] ?? ['file_url' => 1]));
$r = call('GET', "/candidates/$kiki/cnb/payslips/" . ($cnb['payslips'][0]['id'] ?? 0) . '/file'); check('HR downloads a pay slip', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$kiki/forms/cnb_form/review", ['keputusan' => 'rejected', 'submitted_at' => $firstSubmit, 'catatan' => 'THP terlalu tinggi']); check('HR rejects the form: it goes back to Kiki', $r['code'] === 200, $r);
$r = call('PUT', "/portal/cnb", ['thp_diharapkan' => 14500000], $token); check('Kiki corrects her expected take-home pay', $r['code'] === 200 && ($r['json']['data']['catatan'] ?? '') === 'THP terlalu tinggi', $r);
$r = call('POST', "/portal/cnb/submit", null, $token); check('and submits again', $r['code'] === 200, $r);
$r = call('POST', "/offerings/$o/proposals", []); check('a proposal before HR confirms the form -> 409', $r['code'] === 409, $r);
$r = call('POST', "/candidates/$kiki/forms/cnb_form/review", ['keputusan' => 'confirmed', 'submitted_at' => call('GET', "/candidates/$kiki/cnb")['json']['data']['submitted_at'] ?? '']); check('HR confirms the form', $r['code'] === 200, $r);

$r = call('GET', "/offerings/$o/proposal-suggestion"); check('suggestion has position from the candidate and the expected gaji pokok of the confirmed form', $r['code'] === 200 && ($r['json']['data']['kode_posisi'] ?? '') === 'JD000' && array_key_exists('nik_atasan', $r['json']['data'] ?? []) && (float) ($r['json']['data']['gaji_pokok'] ?? 0) === 15000000.0, $r);
$r = call('POST', "/offerings/$o/proposals", ['kode_perusahaan' => 'ZZZ']); check('unknown company -> 400', $r['code'] === 400, $r);
$r = call('POST', "/offerings/$o/proposals", [...$letterFields]); $v1 = $r['json']['data']['id'] ?? 0;
check('C&B drafts version 1 (position pre-filled, 2 allowances)', $r['code'] === 200 && ($r['json']['data']['versi'] ?? 0) === 1 && ($r['json']['data']['status'] ?? '') === 'draft' && ($r['json']['data']['kode_posisi'] ?? '') === 'JD000' && count($r['json']['data']['allowances'] ?? []) === 2, $r);
$r = call('POST', "/offerings/$o/proposals", []); check('a second draft while v1 is a draft -> 409', $r['code'] === 409, $r);
$r = call('POST', "$p/$v1/submit"); check('submit without a calculated C&B proposal -> 422, "cnb" is missing', $r['code'] === 422 && in_array('cnb', $r['json']['data']['missing'] ?? [], true), $r);
// C&B changes the company on the draft: the candidate follows it (the C&B options and the next suggestion read the candidate's)
$tr = e2eTr(); $hrm = str_replace('talent_recruitment', 'hr_master_2026', $tr); $pay = str_replace('talent_recruitment', 'payroll_2026', $tr);
$other = e2eRows("SELECT kode FROM $hrm.mst_perusahaan WHERE aktif = 1 AND kode <> 'B01' ORDER BY kode LIMIT 1")[0]['kode'] ?? null;
$candCompany = fn() => e2eRows("SELECT kode_perusahaan FROM $tr.trn_candidate WHERE kode = ?", [$kiki])[0]['kode_perusahaan'] ?? null;
if ($other) {
	$r = call('PATCH', "$p/$v1", ['kode_perusahaan' => $other]); check('C&B changes the company on the draft', $r['code'] === 200 && ($r['json']['data']['kode_perusahaan'] ?? '') === $other, $r);
	check("the candidate's company followed", $candCompany() === $other);
	$r = call('GET', "/candidates/$kiki/cnb-proposals/options"); check('the C&B options read the new company', $r['code'] === 200 && ($r['json']['data']['kode_perusahaan'] ?? '') === $other, $r);
	$r = call('GET', "/offerings/$o/proposal-suggestion"); check("the suggestion starts from the candidate's company", $r['code'] === 200 && ($r['json']['data']['kode_perusahaan'] ?? '') === $other, $r);
	// a company that lists salary templates must list the one the C&B proposal used (TG001, see sheetDone); skipped when no other template exists
	$tpl = e2eRows("SELECT kode FROM $pay.mst_template_gaji WHERE kode <> 'TG001' LIMIT 1")[0]['kode'] ?? null;
	if ($tpl) {
		e2eRun("INSERT INTO $pay.trn_template_gaji_perusahaan (kode_perusahaan, kode_template_gaji, is_default, created_at) VALUES (?, ?, 1, NOW())", [$other, $tpl]);
		sheetDone($v1); $r = call('POST', "$p/$v1/submit");
		check('submit with a C&B template the new company does not offer -> 422, "cnb" is missing', $r['code'] === 422 && in_array('cnb', $r['json']['data']['missing'] ?? [], true), $r);
		e2eRun("DELETE FROM $pay.trn_template_gaji_perusahaan WHERE kode_perusahaan = ? AND kode_template_gaji = ?", [$other, $tpl]);
	}
	$r = call('PATCH', "$p/$v1", ['kode_perusahaan' => 'B01']); check('C&B puts the company back', $r['code'] === 200 && $candCompany() === 'B01', $r);
}
sheetDone($v1); $r = call('POST', "$p/$v1/submit"); check('submit without contract length for CONTRACT -> 422',$r['code'] === 422 && ($r['json']['data']['missing'] ?? []) === ['durasi_kontrak_bulan'], $r);
$r = call('PATCH', "$p/$v1", ['durasi_kontrak_bulan' => 12]); check('C&B adds 12 months', $r['code'] === 200, $r);
sheetDone($v1); $r = call('POST', "$p/$v1/submit"); check('v1 sent to VP HR', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'submitted', $r);
$link1 = e2eRows("SELECT id_cnb_proposal FROM " . e2eTr() . ".trn_offering_proposal WHERE id = ?", [$v1])[0]['id_cnb_proposal'] ?? null;
check('submit stored the candidate\'s C&B proposal on v1', (bool) $link1);
$r = call('PATCH', "$p/$v1", ['gaji_pokok' => 1]); check('editing a submitted version -> 409', $r['code'] === 409, $r);
$r = call('POST', "/candidates/$kiki/forms/cnb_form/review", ['keputusan' => 'rejected', 'catatan' => 'x', 'submitted_at' => call('GET', "/candidates/$kiki/cnb")['json']['data']['submitted_at'] ?? '']); check('rejecting the confirmed form after a version was sent -> 409', $r['code'] === 409, $r);

$r = call('POST', "$p/$v1/offer"); check('offer before approval -> 409', $r['code'] === 409, $r);
$r = call('POST', "$p/$v1/revise", ['kode_alasan' => $umum]); check('revise with a non-offering reason -> 400', $r['code'] === 400, $r);
$r = call('POST', "$p/$v1/revise", ['kode_alasan' => $ra, 'catatan' => 'Turunkan gaji pokok ke 14jt']); check('VP HR asks for a revision', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'revision_requested', $r);

$r = call('POST', "/offerings/$o/proposals", ['gaji_pokok' => 14000000]); $v2 = $r['json']['data']['id'] ?? 0;
check('C&B drafts v2: copied from v1, salary changed', $r['code'] === 200 && ($r['json']['data']['versi'] ?? 0) === 2 && ($r['json']['data']['durasi_kontrak_bulan'] ?? 0) === 12 && (float) ($r['json']['data']['gaji_pokok'] ?? 0) === 14000000.0 && count($r['json']['data']['allowances'] ?? []) === 2, $r);
$r = call('DELETE', "$p/$v2"); check('C&B deletes the v2 draft', $r['code'] === 200, $r);
$r = call('POST', "/offerings/$o/proposals", ['gaji_pokok' => 14000000, 'allowances' => [['jenis' => 'negosiasi', 'nama' => 'Tunjangan Rumah', 'jumlah' => 2500000]]]); $v2 = $r['json']['data']['id'] ?? 0;
check('and drafts it again with one allowance', $r['code'] === 200 && ($r['json']['data']['versi'] ?? 0) === 2 && count($r['json']['data']['allowances'] ?? []) === 1, $r);
$r = call('POST', "$p/$v2/submit"); check('submit v2 with the same, already sent C&B proposal -> 409 (payroll must make a new version)', $r['code'] === 409, $r);
sheetDone($v2); $r = call('POST', "$p/$v2/submit");
$link2 = e2eRows("SELECT id_cnb_proposal FROM " . e2eTr() . ".trn_offering_proposal WHERE id = ?", [$v2])[0]['id_cnb_proposal'] ?? null;
check('v2 goes with a newer C&B proposal than v1', $r['code'] === 200 && $link2 && $link1 && (int) $link2 > (int) $link1, $r);
$r = call('POST', "$p/$v2/approve"); check('VP HR approves v2', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'approved', $r);
$r = call('POST', "/offerings/$o/cancel"); check('cancel while the latest version is approved -> 409', $r['code'] === 409, $r);
$r = call('POST', "$p/$v2/offer"); check('after the call, C&B confirms the offer', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'offered', $r);
$r = call('POST', "$p/$v2/letter", ['file' => $png()], true, true); check('a PNG letter -> 400 (PDF only)', $r['code'] === 400, $r);
$r = call('POST', "/portal/offering/signed", ['file' => $pdf()], $token, true); check('signing before a letter exists -> 404', $r['code'] === 404, $r);
$r = call('POST', "$p/$v2/letter", ['file' => $pdf()], true, true); check('HR uploads the v2 letter', $r['code'] === 200 && !empty($r['json']['data']['letter_uploaded_at']), $r);
$r = call('GET', "/portal/offering", null, $token); check('portal shows the v2 letter', ($r['json']['data']['letter']['id'] ?? 0) === $v2, $r);
$r = call('GET', "/portal/offering/letter", null, $token); check('Kiki downloads it', $r['code'] === 200 && str_starts_with($r['raw'], '%PDF'), $r);

$r = call('POST', "$p/$v2/negotiate", ['kode_alasan' => $rb, 'catatan' => 'Minta tunjangan transport 1jt']); check('Kiki reads the letter and asks for more: negotiate on offered', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'negotiated', $r);
$r = call('GET', "/portal/offering", null, $token); check('the old letter disappears from the portal', array_key_exists('letter', $r['json']['data'] ?? []) && $r['json']['data']['letter'] === null, $r);
$r = call('POST', "/offerings/$o/proposals", ['tunjangan_transport' => 1000000]); $v3 = $r['json']['data']['id'] ?? 0; check('C&B drafts v3', $r['code'] === 200 && ($r['json']['data']['versi'] ?? 0) === 3, $r);
sheetDone($v3); call('POST', "$p/$v3/submit"); call('POST', "$p/$v3/approve");
$r = call('POST', "$p/$v3/offer"); check('v3 submitted, approved, offered', $r['code'] === 200, $r);
$r = call('POST', "$p/$v3/letter", ['file' => $pdf()], true, true); check('HR uploads the v3 letter', $r['code'] === 200, $r);

$r = call('POST', "/portal/offering/signed", ['file' => $txt()], $token, true); check('signed copy .txt -> 400', $r['code'] === 400, $r);
$r = call('POST', "/portal/offering/signed", ['file' => $png()], $token, true); check('Kiki uploads a signed copy', $r['code'] === 200 && ($r['json']['data']['letter']['signed_status'] ?? '') === 'uploaded', $r);
$seen = version($o, 3)['signed_uploaded_at'] ?? '';
$r = call('POST', "$p/$v3/letter", ['file' => $pdf()], true, true); check('replacing the letter while a signed copy waits -> 409', $r['code'] === 409, $r);
sleep(1);
$r = call('POST', "/portal/offering/signed", ['file' => $pdf()], $token, true); check('she replaces it with a PDF', $r['code'] === 200, $r);
$r = call('POST', "$p/$v3/signed/approve", ['signed_uploaded_at' => $seen]); check('HR approves the copy they saw -> 409 (stale)', $r['code'] === 409, $r);
$seen = version($o, 3)['signed_uploaded_at'] ?? '';
$r = call('GET', "$p/$v3/signed"); check('HR downloads the signed copy', $r['code'] === 200 && str_starts_with($r['raw'], '%PDF'), $r);
$r = call('POST', "$p/$v3/signed/reject", ['signed_uploaded_at' => $seen, 'kode_alasan' => $ra, 'catatan' => 'Belum ditandatangani di halaman 2']);
check('HR rejects it with a reason', $r['code'] === 200 && ($r['json']['data']['signed_status'] ?? '') === 'rejected', $r);
$r = call('GET', "/portal/offering", null, $token);
check('Kiki sees the reason', str_contains($r['json']['data']['letter']['alasan_ditolak'] ?? '', 'halaman 2') && ($r['json']['data']['letter']['signed_status'] ?? '') === 'rejected', $r);
check('portal shows no versions, no history, no reasons of VP HR', !str_contains($r['raw'], 'Turunkan') && !str_contains($r['raw'], 'proposals'), $r);
sleep(1);
$r = call('POST', "/portal/offering/signed", ['file' => $pdf()], $token, true); check('she uploads it again', $r['code'] === 200, $r);
$r = call('POST', "$p/$v3/signed/approve", ['signed_uploaded_at' => version($o, 3)['signed_uploaded_at'] ?? '']);
check('HR accepts the signed letter -> v3 accepted', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'accepted' && ($r['json']['data']['signed_status'] ?? '') === 'approved', $r);
$s = state($kiki); check('offering passed, Kiki in_process at onboarding', $s['steps']['offering'] === 'passed' && $s['rek'] === 'in_process' && $s['tahap'] === 'onboarding');
$r = call('POST', "$p/$v3/negotiate", ['kode_alasan' => $rb]); check('negotiate after acceptance -> 409', $r['code'] === 409, $r);
$r = call('POST', "/portal/offering/signed", ['file' => $pdf()], $token, true); check('signing again after acceptance -> 409', $r['code'] === 409, $r);
$hist = array_column(version($o, 3)['history'] ?? [], 'aksi');
check('v3 history has every action in order', $hist === ['submitted', 'approved', 'offered', 'letter_uploaded', 'signed_uploaded', 'signed_uploaded', 'signed_rejected', 'signed_uploaded', 'signed_approved'], ['code' => 0, 'raw' => json_encode($hist)]);
$h1 = version($o, 1)['history'][1] ?? [];
check('v1 history keeps the VP HR reason and note', ($h1['aksi'] ?? '') === 'revision_requested' && ($h1['kode_alasan'] ?? '') === $ra && ($h1['alasan']['nama'] ?? '') !== '' && ($h1['catatan'] ?? '') === 'Turunkan gaji pokok ke 14jt');

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Lina (fresh graduate): VP HR rejects\n";
$lina = pick('Lina', ['offering'], ['is_fresh_graduate' => 1, 'kode_posisi' => 'JD000'], ['offering' => ['cnb_form']]);
$o2 = call('POST', "/candidates/$lina/offerings")['json']['data']['id'] ?? 0;
$ltoken = portalLogin($lina);
call('PUT', "/portal/cnb", ['kode_tipe_ptkp' => 'TK/0', 'thp_diharapkan' => 6000000, 'items' => [['kode_komponen' => 'gaji_pokok', 'sisi' => 'expected', 'basis' => 'gross', 'jumlah' => 6500000]]], $ltoken);
$r = call('POST', "/portal/cnb/submit", null, $ltoken); check('a fresh graduate submits without current pay or pay slips', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$lina/forms/cnb_form/review", ['keputusan' => 'confirmed', 'submitted_at' => $r['json']['data']['submitted_at'] ?? '']); check('HR confirms it', $r['code'] === 200, $r);
$r = call('POST', "/offerings/$o2/proposals", [...$letterFields, 'kode_tipe_karyawan' => 'PMN', 'allowances' => []]); $l1 = $r['json']['data']['id'] ?? 0;
sheetDone($l1); $r = call('POST', "$p/$l1/submit"); check('PERMANENT needs no contract length', $r['code'] === 200, $r);
$r = call('POST', "$p/$l1/reject", ['kode_alasan' => $ra]); check('VP HR rejects', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'rejected', $r);
$s = state($lina); check('offering failed, Lina failed', $s['steps']['offering'] === 'failed' && $s['rek'] === 'failed');
$r = call('POST', "/candidates/$lina/offerings"); check('a new offering for a failed candidate -> 409', $r['code'] === 409, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Mira: cancel and restart (the C&B form stays), then declines after the call\n";
$mira = pick('Mira', ['offering'], ['is_fresh_graduate' => 1, 'kode_posisi' => 'JD000'], ['offering' => ['cnb_form']]);
$o3 = call('POST', "/candidates/$mira/offerings")['json']['data']['id'] ?? 0;
$mtoken = portalLogin($mira);
call('PUT', "/portal/cnb", ['kode_tipe_ptkp' => 'TK/0'], $mtoken);
$r = call('POST', "/offerings/$o3/cancel"); check('HR cancels an offering started by mistake', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'cancelled', $r);
$s = state($mira); check('step not_started', $s['steps']['offering'] === 'not_started');
$r = call('GET', "/portal/offering", null, $mtoken); check('portal: no offering after the cancel', $r['code'] === 404, $r);
$r = call('GET', "/portal/cnb", null, $mtoken); check('the C&B form belongs to Mira, not to the attempt: it keeps what she saved', $r['code'] === 200 && ($r['json']['data']['kode_tipe_ptkp'] ?? '') === 'TK/0', $r);
$r = call('POST', "/candidates/$mira/offerings"); $o4 = $r['json']['data']['id'] ?? 0;
check('a new attempt starts', $r['code'] === 200 && $o4 && ($r['json']['data']['status'] ?? '') === 'open', $r);
check('Mira finishes the form (kept from before) and HR confirms it', cnbConfirmed($mira, $mtoken));
$m1 = call('POST', "/offerings/$o4/proposals", [...$letterFields, 'durasi_kontrak_bulan' => 12])['json']['data']['id'] ?? 0;
sheetDone($m1); call('POST', "$p/$m1/submit"); call('POST', "$p/$m1/approve");
$r = call('POST', "$p/$m1/decline", []); check('decline without a reason -> 400', $r['code'] === 400, $r);
$r = call('POST', "$p/$m1/decline", ['kode_alasan' => $rb, 'catatan' => 'Kandidat menolak']); check('after the call: no', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'declined', $r);
$s = state($mira); check('offering failed, Mira failed', $s['steps']['offering'] === 'failed' && $s['rek'] === 'failed');

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Nadia: no C&B form in her template; withdraws while holding an offered letter\n";
$nadia = pick('Nadia', ['offering'], ['is_fresh_graduate' => 1, 'kode_posisi' => 'JD000']);
$o5 = call('POST', "/candidates/$nadia/offerings")['json']['data']['id'] ?? 0;
$ntoken = portalLogin($nadia);
$r = call('GET', "/portal/cnb", null, $ntoken); check('portal: a process without a C&B form -> 404', $r['code'] === 404, $r);
$r = call('GET', "/candidates/$nadia/cnb"); check('HR: no C&B form for her -> 404', $r['code'] === 404, $r);
$r = call('POST', "/offerings/$o5/proposals", [...$letterFields, 'durasi_kontrak_bulan' => 12]); $n1 = $r['json']['data']['id'] ?? 0;
check('C&B drafts straight away: no C&B form in the process, so nothing to wait for', $r['code'] === 200 && $n1, $r);
sheetDone($n1); call('POST', "$p/$n1/submit"); call('POST', "$p/$n1/approve"); call('POST', "$p/$n1/offer");
$r = call('POST', "$p/$n1/letter", ['file' => $pdf()], true, true); check('Nadia gets a letter', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$nadia/withdraw", ['kode_alasan' => $umum]); check('she turns it down: HR withdraws her', $r['code'] === 200, $r);
$r = call('POST', "/portal/offering/signed", ['file' => $pdf()], $ntoken, true); check('signing after withdrawing -> 409', $r['code'] === 409, $r);
$r = call('POST', "$p/$n1/negotiate", ['kode_alasan' => $rb]); check('negotiating for a withdrawn candidate -> 409', $r['code'] === 409, $r);
$r = call('POST', "/offerings/$o5/cancel"); check('HR can still cancel her offering (latest offered, but she is withdrawn)', $r['code'] === 200, $r);
$s = state($nadia); check('withdrawn, step not_started', $s['rek'] === 'withdrawn' && $s['steps']['offering'] === 'not_started');


echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
