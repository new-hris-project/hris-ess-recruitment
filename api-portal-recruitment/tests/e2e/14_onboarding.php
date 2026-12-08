<?php
// Onboarding: gate on the passed offering, draft, Posting from the join date (no NIK: HRIS gives it), the PKWT/PKWTT letter, cancel and fail.
// Also: an open offering is not enough for a draft (onboarding is the last stage), and a candidate without the offering step
// types the terms on the onboarding.
// Needs the migrations 2026_10_20_000008_create_trn_onboarding and 2026_10_21_000001_add_terms_to_trn_onboarding and the candidate login service on 8124.
// Usage: php tests/e2e/14_onboarding.php <login.json>
require __DIR__ . '/bootstrap.php';

$pdf = fn() => file_of("$dir/cv.pdf", 'application/pdf');
$png = fn() => file_of("$dir/ktp.png", 'image/png');
$umum = call('GET', '/alasan/dropdown?kategori=umum')['json']['data'][0]['kode'] ?? '';
$p = '/offering-proposals';
$join = date('Y-m-d'); // Posting needs the join date reached
function version($o, $versi) { foreach (call('GET', "/offerings/$o")['json']['data']['proposals'] ?? [] as $v) if ($v['versi'] === $versi) return $v; return []; }

/** Takes a candidate's offering all the way to passed (fresh graduate: no pay slips). Returns the offering id. */
function signedOffer($cand, $tipe, $durasi = null) {
	global $p, $join, $fx, $pdf, $png;
	$o = call('POST', "/candidates/$cand/offerings")['json']['data']['id'] ?? 0;
	$t = portalLogin($cand);
	$fields = ['kode_perusahaan' => 'B01', 'kode_tingkat_jabatan' => 'A1', 'kode_tipe_karyawan' => $tipe, 'kode_lokasi' => 'DR01',
		'nik_atasan' => $fx['hr'], 'tanggal_bergabung' => $join, 'gaji_pokok' => 6500000, 'tunjangan_prestasi' => 500000, 'tunjangan_transport' => 400000,
		'medical_rawat_jalan' => 3000000, 'medical_rawat_inap' => 30000000, 'allowances' => []];
	if ($durasi) $fields['durasi_kontrak_bulan'] = $durasi;
	$v = call('POST', "/offerings/$o/proposals", $fields)['json']['data']['id'] ?? 0;
	sheetDone($v); call('POST', "$p/$v/submit"); call('POST', "$p/$v/approve"); call('POST', "$p/$v/offer");
	call('POST', "$p/$v/letter", ['file' => $pdf()], true, true);
	call('POST', '/portal/offering/signed', ['file' => $png()], $t, true);
	$r = call('POST', "$p/$v/signed/approve", ['signed_uploaded_at' => version($o, 1)['signed_uploaded_at'] ?? '']);
	check("offering of $cand signed and approved", $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'accepted', $r);
	return $o;
}
function onboarding($id) { return call('GET', "/onboardings/$id")['json']['data'] ?? []; }

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Rani (permanent): gate, draft, letter, Posting, then a no-show\n";
// the three share one PTK: Rani's Posting closes it and would fail the others, so Dewi and Budi are picked after her no-show opens it again
$rani = pick('Rani', ['offering', 'onboarding'], ['is_fresh_graduate' => 1, 'kode_posisi' => 'JD000']);
$r = call('GET', "/candidates/$rani/onboarding"); check('no onboarding yet -> 404', $r['code'] === 404, $r);
$r = call('POST', "/candidates/$rani/onboarding"); check('onboarding before the offering passed -> 409 {missing: [offering]}', $r['code'] === 409 && ($r['json']['data']['missing'] ?? []) === ['offering'], $r);
signedOffer($rani, 'PMN');
$s = state($rani); check('offering passed, onboarding not started, still in process', $s['steps']['offering'] === 'passed' && $s['steps']['onboarding'] === 'not_started' && $s['rek'] === 'in_process');
$r = call('POST', "/candidates/$rani/onboarding"); $ob = $r['json']['data']['id'] ?? 0;
check('HR opens a draft; the join date comes from the offer', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'draft' && ($r['json']['data']['tanggal_bergabung'] ?? '') === $join && ($r['json']['data']['langkah_belum_lulus'] ?? null) === [], $r);
$s = state($rani); check('onboarding in_progress', $s['steps']['onboarding'] === 'in_progress');
$r = call('POST', "/candidates/$rani/onboarding"); check('a second open onboarding -> 409', $r['code'] === 409, $r);
$r = call('GET', "/candidates/$rani/onboarding"); check('the latest onboarding is found by candidate', ($r['json']['data']['id'] ?? 0) === $ob, $r);

$r = call('PATCH', "/onboardings/$ob", ['nik_manual' => '9800000001']); check('a typed NIK -> 400 (HRIS gives it)', $r['code'] === 400 && isset($r['json']['data']['nik_manual']), $r);
$r = call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => date('Y-m-d', strtotime('+35 days'))]);
check('C&B moves the join date', $r['code'] === 200 && ($r['json']['data']['tanggal_bergabung'] ?? '') === date('Y-m-d', strtotime('+35 days')), $r);
$r = call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => 'tomorrow']); check('bad date -> 400', $r['code'] === 400, $r);

$r = call('GET', "/onboardings/$ob/letter"); check('letter before issuing -> 404', $r['code'] === 404, $r);
$r = call('POST', "/onboardings/$ob/letter", []); check('issuing without nomor_spk -> 400', $r['code'] === 400, $r);
$spk = "SPK/$run/1";
$r = call('POST', "/onboardings/$ob/letter", ['nomor_spk' => $spk]); $l = $r['json']['data'] ?? [];
check('HR issues the letter: PKWTT, number kept, revision 0', $r['code'] === 200 && ($l['nomor_spk'] ?? '') === $spk && ($l['revisi'] ?? -1) === 0 && ($l['jenis_kontrak'] ?? '') === 'PKWTT' && array_key_exists('tanggal_akhir', $l) && $l['tanggal_akhir'] === null, $r);
check('letter: dates and parties', ($l['tanggal_mulai'] ?? '') === date('Y-m-d', strtotime('+35 days')) && ($l['tanggal_pembuatan'] ?? '') === date('Y-m-d') && ($l['pihak_kedua']['nama'] ?? '') === 'Rani Sim' && ($l['pihak_pertama']['perusahaan']['kode'] ?? '') === 'B01', $r);
check('letter: report-to is the offer\'s superior, position from the offer', ($l['tugas']['melapor_kepada']['nik'] ?? '') === $fx['hr'] && array_key_exists('bidang_pekerjaan', $l['tugas'] ?? []), $r);
$r = call('GET', "/onboardings/$ob/letter"); check('GET returns the same letter', $r['code'] === 200 && ($r['json']['data']['nomor_spk'] ?? '') === $spk, $r);
$r = call('POST', "/onboardings/$ob/letter"); check('issuing again keeps the number and raises the revision', $r['code'] === 200 && ($r['json']['data']['nomor_spk'] ?? '') === $spk && ($r['json']['data']['revisi'] ?? 0) === 1, $r);

$yesterday = date('Y-m-d', strtotime('-1 day'));
$r = call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => $yesterday]); check('a join date before today -> 400', $r['code'] === 400 && isset($r['json']['data']['tanggal_bergabung']), $r);
$r = call('POST', "/onboardings/$ob/post", ['tanggal_bergabung' => $yesterday]); check('Posting with a join date before today -> 400', $r['code'] === 400 && isset($r['json']['data']['tanggal_bergabung']), $r);
call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => date('Y-m-d', strtotime('+35 days'))]);
$r = call('POST', "/onboardings/$ob/post"); check('Accept before the join date (2026-11-21) -> 409 join_date_not_reached', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'join_date_not_reached', $r);
call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => $join]);
$r = call('POST', "/onboardings/$ob/post");
check('Accept on the join date: posted, no NIK', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'posted' && ($r['json']['data']['nik'] ?? null) === null && !empty($r['json']['data']['posted_at']), $r);
$s = state($rani); check('step passed, Rani completed', $s['steps']['onboarding'] === 'passed' && $s['rek'] === 'completed');
$r = call('POST', "/onboardings/$ob/post"); check('posting twice -> 409', $r['code'] === 409, $r);
$r = call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => $join]); check('editing a posted onboarding -> 409', $r['code'] === 409, $r);
$r = call('POST', "/onboardings/$ob/letter"); check('the letter can be issued again after Posting', $r['code'] === 200 && ($r['json']['data']['revisi'] ?? 0) === 2, $r);
$r = call('POST', "/candidates/$rani/onboarding"); check('a new onboarding while one is posted -> 409', $r['code'] === 409, $r);
$r = call('PUT', "/candidates/$rani/steps", ['tahapan' => ['offering']]); check('the steps can no longer be changed (PUT /steps is gone)', in_array($r['code'], [404, 405], true), $r);

$r = call('POST', "/onboardings/$ob/reject", []); check('reject without a reason -> 400', $r['code'] === 400, $r);
$r = call('POST', "/onboardings/$ob/reject", ['kode_alasan' => 'NOPE']); check('reject with an unknown reason -> 400', $r['code'] === 400, $r);
$r = call('POST', "/onboardings/$ob/reject", ['kode_alasan' => $umum, 'catatan' => 'Tidak hadir di hari pertama']);
check('no-show: rejecting a posted onboarding -> failed', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'failed' && ($r['json']['data']['kode_alasan'] ?? '') === $umum, $r);
$s = state($rani); check('step failed, Rani failed', $s['steps']['onboarding'] === 'failed' && $s['rek'] === 'failed');
$r = call('POST', "/onboardings/$ob/reject", ['kode_alasan' => $umum]); check('rejecting again -> 409', $r['code'] === 409, $r);
$r = call('POST', "/onboardings/$ob/letter"); check('issuing the letter after failing -> 409', $r['code'] === 409, $r);
$r = call('GET', "/onboardings/$ob/letter"); check('the issued letter is still readable', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$rani/onboarding"); check('a new onboarding for a failed candidate -> 409', $r['code'] === 409, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Dewi: an open offering is not enough any more (onboarding is the last stage)\n";
$dewi = pick('Dewi', ['offering', 'onboarding'], ['is_fresh_graduate' => 1, 'kode_posisi' => 'JD000']);
$r = call('POST', "/candidates/$dewi/onboarding"); check('no offering started yet -> 409', $r['code'] === 409, $r);
call('POST', "/candidates/$dewi/offerings");
$r = call('POST', "/candidates/$dewi/onboarding");
check('an open (unapproved) offering -> 409 {missing: [offering]}', $r['code'] === 409 && ($r['json']['data']['missing'] ?? []) === ['offering'], $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Budi (contract): PKWT dates, cancel a draft, Posting\n";
$budi = pick('Budi', ['offering', 'onboarding'], ['is_fresh_graduate' => 1, 'kode_posisi' => 'JD000']);
signedOffer($budi, 'CON', 12);
$ob2 = call('POST', "/candidates/$budi/onboarding")['json']['data']['id'] ?? 0;
$r = call('POST', "/onboardings/$ob2/letter", ['nomor_spk' => $spk]); check('a number another letter uses -> 400', $r['code'] === 400, $r);
$r = call('POST', "/onboardings/$ob2/letter", ['nomor_spk' => "SPK/$run/2"]); $l = $r['json']['data'] ?? [];
$end = date('Y-m-d', strtotime($join . ' +12 months -1 day'));
check('PKWT letter: start is the join date, end is 12 months later minus a day', $r['code'] === 200 && ($l['jenis_kontrak'] ?? '') === 'PKWT' && ($l['tanggal_mulai'] ?? '') === $join && in_array($l['tanggal_akhir'] ?? '', [$end, date('Y-m-d', strtotime($end . ' -1 day'))], true), $r);
echo "        PKWT end date: " . ($l['tanggal_akhir'] ?? '-') . " (join $join)\n";
// there is no cancel any more (UAT 2026-11-26): Fail is a reject, so the same draft is posted
$ob3 = $ob2;
$r = call('POST', "/onboardings/$ob3/post");
check('Posting: posted, no NIK', $r['code'] === 200 && ($r['json']['data']['nik'] ?? null) === null && ($r['json']['data']['status'] ?? '') === 'posted', $r);
check('Dewi, still in process on the same PTK, is not failed by Accept (the bulk PKWTT closes the PTK, suite 40)', (state($dewi)['rek'] ?? '') === 'in_process');
$hist = call('GET', "/candidates/$budi/history")['raw'];
check('timeline has opened, cancelled, letter and posted entries', str_contains($hist, 'onboarding_opened') && str_contains($hist, 'onboarding_cancelled') && str_contains($hist, 'contract_letter_issued') && str_contains($hist, 'onboarding_posted'));
$hist = call('GET', "/candidates/$rani/history")['raw'];
check('Rani\'s timeline has the reissue and the failure', str_contains($hist, 'contract_letter_reissued') && str_contains($hist, 'onboarding_failed'));

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Eka: no offering step (screening, onboarding) -> join date and terms are typed on the onboarding\n";
$eka = pick('Eka', ['screening'], ['is_fresh_graduate' => 1, 'kode_posisi' => 'JD000']);
passScreening($eka, 'her screening');
$r = call('POST', "/candidates/$eka/onboarding"); $ob5 = $r['json']['data']['id'] ?? 0;
check('without the offering step the draft opens at once, no offering, no join date', $r['code'] === 200 && array_key_exists('id_offering', $r['json']['data'] ?? []) && $r['json']['data']['id_offering'] === null && $r['json']['data']['tanggal_bergabung'] === null, $r);
$r = call('POST', "/onboardings/$ob5/letter", ['nomor_spk' => "SPK/$run/5"]);
check('letter without join date and type -> 422 listing both', $r['code'] === 422 && in_array('tanggal_bergabung', $r['json']['data']['missing'] ?? [], true) && in_array('kode_tipe_karyawan', $r['json']['data']['missing'] ?? [], true), $r);
$r = call('POST', "/onboardings/$ob5/post"); check('Posting without them -> 422', $r['code'] === 422, $r);
$r = call('PATCH', "/onboardings/$ob5", ['kode_tipe_karyawan' => 'NOPE']); check('an unknown employee type -> 400', $r['code'] === 400, $r);
$r = call('PATCH', "/onboardings/$ob5", ['tanggal_bergabung' => $join, 'kode_tipe_karyawan' => 'CON', 'durasi_kontrak_bulan' => 6, 'kode_perusahaan' => 'B01', 'kode_tingkat_jabatan' => 'A1', 'kode_lokasi' => 'DR01', 'kode_posisi' => 'JD000', 'nik_atasan' => $fx['hr']]);
check('HR types the join date and the terms', $r['code'] === 200 && ($r['json']['data']['kode_tipe_karyawan'] ?? '') === 'CON' && ($r['json']['data']['tanggal_bergabung'] ?? '') === $join, $r);
$r = call('POST', "/onboardings/$ob5/letter", ['nomor_spk' => "SPK/$run/5"]); $l = $r['json']['data'] ?? [];
check('the PKWT letter reads the typed terms', $r['code'] === 200 && ($l['jenis_kontrak'] ?? '') === 'PKWT' && ($l['tanggal_mulai'] ?? '') === $join && !empty($l['tanggal_akhir']) && ($l['tugas']['melapor_kepada']['nik'] ?? '') === $fx['hr'], $r);
$r = call('POST', "/onboardings/$ob5/post");
check('Posting needs no offering: posted, step passed, candidate completed', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'posted', $r);
$s = state($eka); check('onboarding passed and the candidate completed', $s['steps']['onboarding'] === 'passed' && $s['rek'] === 'completed');

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
