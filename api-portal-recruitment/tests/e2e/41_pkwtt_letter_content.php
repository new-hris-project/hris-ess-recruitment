<?php
// What the PKWTT letter says (GET /onboardings/{id}/letter), for the template "New Emp - 23. PKWTT - Trainee to Permanent": the keys behind
// its placeholders (BS / TP, Alamat Tetap, Lama_Waktu_Resign + its words, Jabatan and Grade apart, the VP HR as the signer), and the
// 422 `letter_incomplete` / `missing` when the offer has no basic salary or the notice days are not set.
// The server's PKWTT_NOTICE_DAYS must equal E2E_NOTICE_DAYS (both default to 30, so nothing to set unless the server was changed).
// The VP HR is looked up by position (recruitment.vp_hr_kode_posisi); its holder is checked against the database, not a fixed NIK.
// No migration is needed; the offer is made with SQL (e2eSeedOffer), the full offering flow is suite 04's.
// Usage: php tests/e2e/41_pkwtt_letter_content.php <login.json>
require __DIR__ . '/bootstrap.php';

e2eEnsureRecruiterSlot($fx['hr']);
$t = e2eTr();
$today = date('Y-m-d');
$notice = (int) (getenv('E2E_NOTICE_DAYS') ?: 30);
$terms = ['kode_perusahaan' => 'B01', 'kode_tingkat_jabatan' => 'A1', 'kode_lokasi' => 'DR01', 'kode_posisi' => 'JD000', 'nik_atasan' => $fx['hr']];

/** A draft onboarding with the terms typed (screening passed directly). Returns [candidate, onboarding id]. */
function draft(string $name, string $tipe, array $extra = []): array {
	global $t, $fx, $terms, $today;
	$cand = pick($name, ['screening']);
	$ptk = e2eRows("SELECT kode_talent_request k FROM $t.trn_candidate WHERE kode = ?", [$cand])[0]['k'] ?? '';
	call('PUT', "/talent-requests/$ptk/recruiter", ['nik_recruiter' => $fx['hr']]);
	e2eRun("UPDATE $t.trn_candidate_step SET hasil = 'passed', diputuskan_at = NOW() WHERE kode_candidate = ? AND tahapan = 'screening'", [$cand]);
	$ob = call('POST', "/candidates/$cand/onboarding", [])['json']['data']['id'] ?? 0;
	call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => $today, 'kode_tipe_karyawan' => $tipe, ...$terms, ...$extra]);

	return [$cand, $ob];
}

echo "\n=== No salary: letter_incomplete\n";
[$cA, $obA] = draft('Anton', 'PMN');
e2eRun("INSERT INTO $t.trn_candidate_detail (kode_candidate, jenis_kelamin, tanggal_lahir, alamat_saat_ini, alamat_ktp_sama, alamat_ktp, no_identitas)
	VALUES (?, 'L', '1994-05-17', 'Jl. Sekarang 1', 0, 'Jl. KTP 9', '3171010101940001')
	ON DUPLICATE KEY UPDATE jenis_kelamin = 'L', tanggal_lahir = '1994-05-17', alamat_saat_ini = 'Jl. Sekarang 1', alamat_ktp_sama = 0, alamat_ktp = 'Jl. KTP 9', no_identitas = '3171010101940001'", [$cA]);
$r = call('POST', "/onboardings/$obA/letter", ['nomor_spk' => "E2E/PKWTT/$run/A"]);
check('typed terms carry no salary -> 422 with gaji_pokok in missing', $r['code'] === 422 && in_array('gaji_pokok', $r['json']['data']['missing'] ?? [], true), $r);
check('no letter was issued (404 on the read)', call('GET', "/onboardings/$obA/letter")['code'] === 404);

e2eSeedOffer($cA, $obA, 'PMN', null);
$r = call('POST', "/onboardings/$obA/letter", ['nomor_spk' => "E2E/PKWTT/$run/A"]);
check('an offer with an empty salary is still 422 gaji_pokok', $r['code'] === 422 && in_array('gaji_pokok', $r['json']['data']['missing'] ?? [], true), $r);

echo "\n=== With a salary: the keys behind the template\n";
e2eRun("UPDATE $t.trn_offering_proposal p JOIN $t.trn_offering o ON o.id = p.id_offering SET p.gaji_pokok = 10000000, p.tunjangan_prestasi = 2500000 WHERE o.kode_candidate = ?", [$cA]);
$r = call('POST', "/onboardings/$obA/letter", ['nomor_spk' => "E2E/PKWTT/$run/A"]);
check('the letter is issued', $r['code'] === 200, $r);
$l = call('GET', "/onboardings/$obA/letter")['json']['data'] ?? [];
$raw = ['code' => 200, 'raw' => json_encode($l)];
check('jenis_kontrak PKWTT, number and day/date of the letter', ($l['jenis_kontrak'] ?? '') === 'PKWTT' && ($l['nomor_spk'] ?? '') === "E2E/PKWTT/$run/A" && ($l['tanggal_pembuatan'] ?? '') === $today && !empty($l['hari_pembuatan']), $raw);
check('kompensasi: gaji_pokok («BS») and tunjangan_prestasi («TP»)', (float) ($l['kompensasi']['gaji_pokok'] ?? 0) === 10000000.0 && (float) ($l['kompensasi']['tunjangan_prestasi'] ?? 0) === 2500000.0, $raw);
check('pemberitahuan_resign: days and the words («Lama_Waktu_Resign»)', ($l['pemberitahuan_resign']['hari'] ?? null) === $notice && is_string($l['pemberitahuan_resign']['terbilang'] ?? null) && $l['pemberitahuan_resign']['terbilang'] !== '', $raw);
if ($notice === 30) check('30 days is "tiga puluh"', ($l['pemberitahuan_resign']['terbilang'] ?? '') === 'tiga puluh', $raw);
check('pihak_kedua: alamat_ktp is the KTP address («Original_Address_KTP»), alamat the current one', ($l['pihak_kedua']['alamat_ktp'] ?? '') === 'Jl. KTP 9' && ($l['pihak_kedua']['alamat'] ?? '') === 'Jl. Sekarang 1', $raw);
check('pihak_kedua: no_ktp, birth date, gender', ($l['pihak_kedua']['no_ktp'] ?? '') === '3171010101940001' && ($l['pihak_kedua']['tanggal_lahir'] ?? '') === '1994-05-17' && !empty($l['pihak_kedua']['jenis_kelamin']), $raw);
check('tugas: jabatan and grade apart, joined in jabatan_grade, the join date, the superior',
	!empty($l['tugas']['jabatan']) && !empty($l['tugas']['grade']) && ($l['tugas']['jabatan_grade'] ?? '') === $l['tugas']['jabatan'] . ' / ' . $l['tugas']['grade']
	&& ($l['tugas']['tanggal'] ?? '') === $today && ($l['tugas']['melapor_kepada']['nik'] ?? '') === $fx['hr'], $raw);
check('«Tempat»: pihak_pertama.lokasi_perusahaan is filled', !empty($l['pihak_pertama']['lokasi_perusahaan']), $raw);

echo "\n=== The signer: the VP HR looked up in the database\n";
$kode = 'JD003001'; // recruitment.vp_hr_kode_posisi
$holder = e2eRows("SELECT t.nik FROM " . e2eHrTrn() . ".trn_struktur_organisasi t JOIN " . e2eHrMaster() . ".mst_struktur_organisasi_detail d ON d.id = t.id_so_detail
	JOIN " . e2eHrTrn() . ".trn_posisi p ON p.id = d.id_trn_posisi WHERE p.kode_posisi = ? AND t.start_date <= CURDATE() AND (t.end_date IS NULL OR t.end_date > CURDATE())
	AND (d.end_date IS NULL OR d.end_date >= CURDATE()) ORDER BY d.id, t.nik LIMIT 1", [$kode])[0]['nik'] ?? null;
if ($holder === null) {
	check('the structure has a current VP HR holder (else pihak_pertama.nama is null)', array_key_exists('nama', $l['pihak_pertama'] ?? []) && $l['pihak_pertama']['nama'] === null, $raw);
} else {
	$name = e2eRows("SELECT nama FROM " . e2eHrMaster() . ".mst_biodata WHERE nik = ?", [$holder])[0]['nama'] ?? null;
	check('pihak_pertama.nama is the current holder of the VP HR slot', ($l['pihak_pertama']['nama'] ?? '') === $name && $name !== null, $raw);
	check('pihak_pertama.jabatan is the position name', !empty($l['pihak_pertama']['jabatan']), $raw);
}

echo "\n=== A PKWT has no notice clause\n";
[$cB, $obB] = draft('Bima', 'CON', ['durasi_kontrak_bulan' => 6]);
e2eSeedOffer($cB, $obB, 'CON', '8000000', null, 6);
$r = call('POST', "/onboardings/$obB/letter", ['nomor_spk' => "E2E/PKWT/$run/B"]);
check('the PKWT letter is issued', $r['code'] === 200, $r);
$l = call('GET', "/onboardings/$obB/letter")['json']['data'] ?? [];
check('jenis_kontrak PKWT, pemberitahuan_resign null, tunjangan_prestasi null', ($l['jenis_kontrak'] ?? '') === 'PKWT' && array_key_exists('pemberitahuan_resign', $l) && $l['pemberitahuan_resign'] === null
	&& array_key_exists('tunjangan_prestasi', $l['kompensasi'] ?? []) && $l['kompensasi']['tunjangan_prestasi'] === null && !empty($l['tanggal_akhir']), ['code' => 200, 'raw' => json_encode($l)]);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
