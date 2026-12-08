<?php
// The fixes from the web-hris / web-career e2e logs (spec 2026-10-25-e2e-backend-fixes-design.md): the POST /apply limit per
// email, the offer suggestion's company / position / employee type from the PTK (the generated NIK is gone: HRIS gives it). The IP limit (30 a minute) is not driven here: it would lock this machine out of /apply for a minute.
// Needs the candidate login service on 8124. No migration.
// Usage: php tests/e2e/28_e2e_backend_fixes.php <login.json>
require __DIR__ . '/bootstrap.php';

$prefix = substr(e2eTr(), 0, -strlen('talent_recruitment'));

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== POST /apply: 5 an hour per email, refused requests count\n";
$email = "limit.sim.$run@example.com";
$codes = [];
for ($i = 1; $i <= 5; $i++) $codes[] = call('POST', '/apply', ['email' => $email, 'nama_depan' => 'Limit'], false, true)['code'];
check('5 incomplete applications with one email -> 400 each', $codes === [400, 400, 400, 400, 400], ['code' => implode(',', $codes), 'raw' => '']);
$r = call('POST', '/apply', ['email' => $email, 'nama_depan' => 'Limit'], false, true);
check('the 6th -> 429 in our error shape, with Retry-After', $r['code'] === 429 && ($r['json']['message'] ?? '') !== '' && preg_match('/^Retry-After:\s*\d+/mi', $r['headers'] ?? ''), $r);
$r = call('POST', '/apply', ['email' => strtoupper($email), 'nama_depan' => 'Limit'], false, true);
check('the same email in capitals counts as the same -> 429', $r['code'] === 429, $r);
$r = call('POST', '/apply', ['email' => "other.sim.$run@example.com", 'nama_depan' => 'Limit'], false, true);
check('another email is not blocked (the IP limit is not reached) -> 400', $r['code'] === 400, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Offer suggestion: company, position and employee type from the PTK\n";
// both on one PTK (it closes when the first is posted): pick them first. Fresh graduates, no kode_posisi on the application.
$ani = pick('Ani', ['offering', 'onboarding'], ['is_fresh_graduate' => 1]);
$ptk = call('GET', "/candidates/$ani")['json']['data']['kode_talent_request'] ?? '';
$slotPosition = e2eRows("SELECT p.kode_posisi FROM {$prefix}hr_master_2026.mst_struktur_organisasi_detail d JOIN {$prefix}hr_transaksi_2026.trn_posisi p ON p.id = d.id_trn_posisi
	JOIN {$prefix}talent_recruitment.trn_talent_request r ON r.id_struktur_organisasi_detail = d.id WHERE r.kode = ?", [$ptk])[0]['kode_posisi'] ?? null;

$oAni = call('POST', "/candidates/$ani/offerings")['json']['data']['id'] ?? 0;
$r = call('GET', "/offerings/$oAni/proposal-suggestion"); $s = $r['json']['data'] ?? [];
check('no kode_posisi on the candidate: the position of the PTK slot', $r['code'] === 200 && $slotPosition !== null && ($s['kode_posisi'] ?? '') === $slotPosition, $r);
check('employee type and duration from the PTK (PMN, no duration)', ($s['kode_tipe_karyawan'] ?? '') === 'PMN' && array_key_exists('durasi_kontrak_bulan', $s) && $s['durasi_kontrak_bulan'] === null, $r);
check('no vacancy and slot 77\'s location has many companies: kode_perusahaan null', array_key_exists('kode_perusahaan', $s) && $s['kode_perusahaan'] === null, $r);
check('the old fields are still there', array_key_exists('kode_lokasi', $s) && array_key_exists('nik_atasan', $s), $r);

$r = call('PUT', "/talent-requests/$ptk/recruiter", ['nik_recruiter' => $fx['hr']]); check('fixture: HR assigns the recruiter', $r['code'] === 200, $r);
$r = call('POST', "/talent-requests/$ptk/vacancy", ['kode_perusahaan' => 'R03', 'tanggal_nonaktif' => date('Y-m-d', strtotime('+30 days'))]);
check('fixture: the vacancy is posted with R03', $r['code'] === 200, $r);
$r = call('GET', "/offerings/$oAni/proposal-suggestion");
check('posted vacancy: kode_perusahaan is its company (R03)', ($r['json']['data']['kode_perusahaan'] ?? '') === 'R03', $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
