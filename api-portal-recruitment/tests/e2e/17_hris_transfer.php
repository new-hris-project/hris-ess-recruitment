<?php
// Transfer of a posted onboarding to HRIS as a new employee draft (api-hris, HRIS_API_URL): the checks before the call, HRIS's
// answer, what is skipped, the status read and the second transfer. The draft it makes in HRIS is cancelled again at the end
// (PATCH /cancel_employee in HRIS), because HRIS is a shared dummy server.
// Needs the migration ..._000009_add_hris_transfer_to_trn_onboarding, HRIS_API_URL in .env, fixtures/approval_chain.sql
// (the PTK is filed by processPtk() on slot 76) and the candidate login service on 8124.
// Usage: php tests/e2e/17_hris_transfer.php <login.json>
require __DIR__ . '/bootstrap.php';

$pdf = fn() => file_of("$dir/cv.pdf", 'application/pdf');
$png = fn() => file_of("$dir/ktp.png", 'image/png');
$p = '/offering-proposals';
$join = date('Y-m-d', strtotime('+30 days'));
$hris = '';
foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) if (preg_match('/^HRIS_API_URL=(.*)$/', trim($line), $m)) $hris = rtrim(trim($m[1], "\"'"), '/');
if ($hris === '') { fwrite(STDERR, "HRIS_API_URL is empty in .env\n"); exit(2); }
function version($o, $versi) { foreach (call('GET', "/offerings/$o")['json']['data']['proposals'] ?? [] as $v) if ($v['versi'] === $versi) return $v; return []; }
$fx['tr'] = processPtk(['offering']); // the PTK pick() files for this step list: its slot gives the position and location HRIS needs to match
$ptk = call('GET', "/talent-requests/{$fx['tr']}")['json']['data'] ?? [];
$posisi = $ptk['posisi']['kode'] ?? ''; $lokasi = $ptk['lokasi']['kode'] ?? '';
echo "PTK {$fx['tr']}: position $posisi, department " . ($ptk['department']['kode'] ?? '-') . ", location $lokasi\n";

/** The candidate's offering to passed, with the position and location of the PTK's slot. */
function signedOffer($cand, $posisi, $lokasi) {
	global $p, $join, $fx, $pdf, $png;
	$o = call('POST', "/candidates/$cand/offerings")['json']['data']['id'] ?? 0;
	$t = portalLogin($cand);
	$v = call('POST', "/offerings/$o/proposals", ['kode_perusahaan' => 'B01', 'kode_posisi' => $posisi, 'kode_tingkat_jabatan' => 'A1', 'kode_tipe_karyawan' => 'PMN', 'kode_lokasi' => $lokasi,
		'nik_atasan' => $fx['hr'], 'tanggal_bergabung' => $join, 'gaji_pokok' => 6500000, 'tunjangan_prestasi' => 500000, 'tunjangan_transport' => 400000,
		'medical_rawat_jalan' => 3000000, 'medical_rawat_inap' => 30000000, 'allowances' => []])['json']['data']['id'] ?? 0;
	sheetDone($v); call('POST', "$p/$v/submit"); call('POST', "$p/$v/approve"); call('POST', "$p/$v/offer");
	call('POST', "$p/$v/letter", ['file' => $pdf()], true, true);
	call('POST', '/portal/offering/signed', ['file' => $png()], $t, true);
	$r = call('POST', "$p/$v/signed/approve", ['signed_uploaded_at' => version($o, 1)['signed_uploaded_at'] ?? '']);
	check("offering of $cand signed and approved", $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'accepted', $r);
}

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Tari: posted onboarding, then the transfer\n";
$tari = pick('Tari', ['offering', 'onboarding'], ['is_fresh_graduate' => 1, 'kode_posisi' => $posisi]);
signedOffer($tari, $posisi, $lokasi);
$ob = call('POST', "/candidates/$tari/onboarding")['json']['data']['id'] ?? 0;
$r = call('POST', "/onboardings/$ob/transfer"); check('transfer of a draft onboarding -> 409', $r['code'] === 409, $r);
call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => date('Y-m-d')]);
$r = call('POST', "/onboardings/$ob/post"); check('Posting', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'posted', $r);
$r = call('GET', "/onboardings/$ob/hris"); check('the HRIS state before a transfer -> 404', $r['code'] === 404, $r);
$r = call('POST', "/onboardings/$ob/transfer");
$missing = $r['json']['data']['missing'] ?? [];
check('transfer with an empty profile -> 422 listing what HRIS needs', $r['code'] === 422 && !array_diff(['jenis_kelamin', 'tanggal_lahir', 'kode_status_pernikahan', 'tempat_lahir', 'kode_agama', 'kewarganegaraan'], $missing), $r);
echo '        missing: ' . implode(', ', $missing) . "\n";

$r = call('PUT', "/candidates/$tari/detail", ['jenis_kelamin' => 'P', 'kewarganegaraan' => 'INA', 'tempat_lahir' => 'ABABI', 'tanggal_lahir' => '1998-05-17', 'kode_status_pernikahan' => 'SP002', 'kode_agama' => 'AG001',
	'alamat_saat_ini' => 'Jl. Sim 1', 'alamat_ktp_sama' => false, 'alamat_ktp' => 'Jl. KTP Tari 7', 'no_identitas' => '3201' . $run . '000017', 'jenjang' => 'S1', 'kode_institusi_pendidikan' => 'I0002', 'kode_jurusan_pendidikan' => 'E0001', 'tahun_mulai' => 2016, 'tahun_selesai' => 2020, 'ipk' => 3.5,
	'darurat_nama' => 'Ibu Tari', 'darurat_kode_hubungan' => 'HB02', 'darurat_no_hp' => '0812000111']);
check('HR fills the candidate profile', $r['code'] === 200, $r);
// the sections HRIS needs (spec 2026-10-25-profile-fields-for-hris): family with gender, a job with months
$r = call('POST', "/candidates/$tari/families", ['nama' => 'Ayah Tari', 'kode_hubungan' => 'HB01', 'kode_status_pernikahan' => 'SP001', 'tanggal_lahir' => '1965-02-03']); check('HR adds her father', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$tari/families", ['nama' => 'Kakak Tari', 'kode_hubungan' => 'HB06', 'jenis_kelamin' => 'L']); check('HR adds her brother (a relation HRIS does not take)', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$tari/job-experiences", ['nama_perusahaan' => 'PT Tari Lama', 'posisi_terakhir' => 'Admin', 'tanggal_mulai' => '2020-07', 'tanggal_selesai' => '2023-01']);
check('HR adds a job with months', $r['code'] === 200, $r);

$r = call('POST', "/onboardings/$ob/transfer"); $d = $r['json']['data'] ?? [];
if ($r['code'] === 200) {
	check('the transfer is accepted by HRIS: a draft id is stored', !empty($d['hris_draft_id']) && !empty($d['transferred_at']), $r);
	$sections = array_column($d['dilewati'] ?? [], 'bagian');
	check('noted: the KTP photo and the brother (family), then the sections HR completes in HRIS', array_slice($sections, 0, 2) === ['identity_card', 'family'] && str_contains($d['dilewati'][1]['alasan'] ?? '', 'Kakak Tari')
		&& array_slice($sections, 2) === ['bank_account', 'pph_status', 'bpjs_tk', 'bpjs_kes', 'poh', 'salary', 'last_spt'], $r);
	$draft = $d['hris_draft_id'] ?? 0;
	$raw = call('GET', "/new_employee/$draft", null, true, false, $hris)['raw'];
	check('the HRIS draft holds the KTP address, the father and the job', str_contains($raw, 'Jl. KTP Tari 7') && str_contains($raw, 'Ayah Tari') && str_contains($raw, 'PT Tari Lama') && str_contains($raw, '2020-07-01') && str_contains($raw, '3201' . $run . '000017') && !str_contains($raw, 'Kakak Tari'), ['code' => 0, 'raw' => substr($raw, 0, 400)]);
	$r = call('GET', "/onboardings/$ob/hris"); check('the HRIS state is open', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'open' && ($r['json']['data']['hris_draft_id'] ?? 0) === $draft, $r);
	$r = call('POST', "/onboardings/$ob/transfer"); check('a second transfer -> 409', $r['code'] === 409, $r);
	$hist = call('GET', "/candidates/$tari/history")['raw']; check('the timeline has onboarding_transferred', str_contains($hist, 'onboarding_transferred'));
	$r = call('PATCH', '/cancel_employee', ['id' => $draft, 'canceled_reason' => '[E2E] test draft'], true, false, $hris);
	check('clean-up: the test draft is cancelled in HRIS', $r['code'] === 200 && ($r['json']['success'] ?? false) === true, $r);
	$r = call('GET', "/onboardings/$ob/hris"); check('the HRIS state is now canceled', ($r['json']['data']['status'] ?? '') === 'canceled', $r);
} else {
	// HRIS (or our check) refused: show exactly what, so the data can be fixed; nothing may have been stored
	check('the transfer is accepted by HRIS', false, $r);
	echo '        HRIS errors: ' . json_encode($d['hris_errors'] ?? $d['missing'] ?? null, JSON_UNESCAPED_UNICODE) . "\n";
	$o = call('GET', "/onboardings/$ob")['json']['data'] ?? [];
	check('a refused transfer stores nothing', empty($o['hris_draft_id']) && empty($o['transferred_at']));
}

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
