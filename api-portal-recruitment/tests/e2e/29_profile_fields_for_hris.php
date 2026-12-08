<?php
// The profile fields HRIS needs (spec 2026-10-25-profile-fields-for-hris-design.md): the KTP address, a family member's gender
// (set from the relation for ayah/ibu/suami/istri) and still living, job experience months (YYYY-MM, periode refused), the rules
// on the portal and HR routes, and the submit check (422 {missing}) with old-style rows made with SQL. The transfer of the new
// sections to HRIS is checked in suite 17.
// Needs the migration 2026_10_25_000001_add_hris_fields_to_candidate_profile and the candidate login service on 8124.
// Usage: php tests/e2e/29_profile_fields_for_hris.php <login.json>
require __DIR__ . '/bootstrap.php';

$t = e2eTr();
$errs = fn($r) => array_keys($r['json']['data'] ?? []);
$data = fn($r) => $r['json']['data'] ?? [];
$thisMonth = date('Y-m'); $nextMonth = date('Y-m', strtotime('first day of next month'));

$wati = pick('Wati', ['interview'], [], ['interview' => ['application_form']]);
$token = portalLogin($wati);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== KTP address\n";
$r = call('PUT', '/portal/detail', ['jenis_kelamin' => 'P', 'alamat_saat_ini' => 'Jl. Sim 1', 'alamat_ktp_sama' => false], $token);
check('not the same and no KTP address -> 400 alamat_ktp', $r['code'] === 400 && $errs($r) === ['alamat_ktp'], $r);
$r = call('PUT', '/portal/detail', ['jenis_kelamin' => 'P', 'alamat_saat_ini' => 'Jl. Sim 1', 'alamat_ktp_sama' => false, 'alamat_ktp' => 'Jl. KTP 9'], $token);
check('not the same, with its own KTP address -> 200', $r['code'] === 200 && $data($r)['alamat_ktp_sama'] === false && ($data($r)['alamat_ktp'] ?? '') === 'Jl. KTP 9', $r);
$r = call('PUT', '/portal/detail', ['alamat_ktp' => ''], $token);
check('emptying the stored KTP address while not the same -> 400', $r['code'] === 400 && $errs($r) === ['alamat_ktp'], $r);
$r = call('PUT', '/portal/detail', ['alamat_ktp_sama' => true], $token);
check('the same: the stored KTP address is cleared', $r['code'] === 200 && $data($r)['alamat_ktp_sama'] === true && array_key_exists('alamat_ktp', $data($r)) && $data($r)['alamat_ktp'] === null, $r);
$r = call('PUT', "/candidates/$wati/detail", ['alamat_ktp_sama' => false]); check('HR\'s route has the same rule -> 400', $r['code'] === 400 && $errs($r) === ['alamat_ktp'], $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Family: gender and still living\n";
$r = call('POST', '/portal/families', ['nama' => 'Ayah Wati', 'kode_hubungan' => 'HB01', 'kode_status_pernikahan' => 'SP001'], $token); $ayah = $data($r)['id'] ?? 0;
check('ayah without a gender -> 200, gender L set by the API, still living by default', $r['code'] === 200 && ($data($r)['jenis_kelamin'] ?? '') === 'L' && ($data($r)['masih_hidup'] ?? null) === true, $r);
$r = call('PATCH', "/portal/families/$ayah", ['jenis_kelamin' => 'P'], $token);
check('a gender against the relation is overwritten (ayah stays L)', $r['code'] === 200 && ($data($r)['jenis_kelamin'] ?? '') === 'L', $r);
$r = call('POST', '/portal/families', ['nama' => 'Ibu Wati', 'kode_hubungan' => 'HB02', 'kode_status_pernikahan' => 'SP004', 'masih_hidup' => false], $token);
check('ibu, deceased: gender P, masih_hidup false', $r['code'] === 200 && ($data($r)['jenis_kelamin'] ?? '') === 'P' && ($data($r)['masih_hidup'] ?? null) === false, $r);
$r = call('POST', '/portal/families', ['nama' => 'Adik Wati', 'kode_hubungan' => 'HB06'], $token);
check('a sibling without a gender -> 400 jenis_kelamin', $r['code'] === 400 && $errs($r) === ['jenis_kelamin'], $r);
$r = call('POST', '/portal/families', ['nama' => 'Adik Wati', 'kode_hubungan' => 'HB06', 'jenis_kelamin' => 'X'], $token);
check('a gender that is not L/P -> 400', $r['code'] === 400 && $errs($r) === ['jenis_kelamin'], $r);
$r = call('POST', '/portal/families', ['nama' => 'Adik Wati', 'kode_hubungan' => 'HB06', 'jenis_kelamin' => 'L'], $token); $adik = $data($r)['id'] ?? 0;
check('a sibling with a gender -> 200', $r['code'] === 200 && ($data($r)['jenis_kelamin'] ?? '') === 'L', $r);
$r = call('PATCH', "/portal/families/$ayah", ['kode_hubungan' => 'HB02'], $token);
check('the relation changed to ibu: the gender follows (P)', $r['code'] === 200 && ($data($r)['jenis_kelamin'] ?? '') === 'P', $r);
$r = call('PATCH', "/portal/families/$ayah", ['kode_hubungan' => 'HB01'], $token);
$r = call('POST', '/portal/families', ['nama' => 'Ayah Tanpa Status', 'kode_hubungan' => 'HB01'], $token);
check('ayah without a marital status -> 400 kode_status_pernikahan (HRIS needs it)', $r['code'] === 400 && $errs($r) === ['kode_status_pernikahan'], $r);
$r = call('POST', '/portal/families', ['nama' => 'Anak Wati', 'kode_hubungan' => 'HB05', 'jenis_kelamin' => 'P', 'kode_status_pernikahan' => 'XX'], $token);
check('a marital status that is not in the master -> 400', $r['code'] === 400 && $errs($r) === ['kode_status_pernikahan'], $r);
$r = call('POST', '/portal/families', ['nama' => 'Suami Wati', 'kode_hubungan' => 'HB03', 'kode_status_pernikahan' => 'SP002'], $token);
check('a husband: gender L and SP001 Nikah set by the API', $r['code'] === 200 && ($data($r)['jenis_kelamin'] ?? '') === 'L' && ($data($r)['kode_status_pernikahan'] ?? '') === 'SP001', $r);
$r = call('POST', "/candidates/$wati/families", ['nama' => 'Anak Wati', 'kode_hubungan' => 'HB05']); check('HR\'s route: a child without a gender or marital status -> 400 both', $r['code'] === 400 && $errs($r) === ['jenis_kelamin', 'kode_status_pernikahan'], $r);

// the submit check also wants a birth date on every family row (2026-11-15): the rows made above get one, the old-style row below does not
e2eRun("UPDATE $t.trn_candidate_family SET tanggal_lahir = '1970-01-01' WHERE kode_candidate = ?", [$wati]);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Job experience: months, title\n";
$job = ['nama_perusahaan' => 'PT Sim', 'posisi_terakhir' => 'Staff', 'tanggal_mulai' => '2019-03', 'tanggal_selesai' => '2021-08'];
$r = call('POST', '/portal/job-experiences', [...$job, 'tanggal_mulai' => null], $token); check('no start month -> 400 tanggal_mulai', $r['code'] === 400 && $errs($r) === ['tanggal_mulai'], $r);
$r = call('POST', '/portal/job-experiences', [...$job, 'posisi_terakhir' => null], $token); check('no job title -> 400 posisi_terakhir', $r['code'] === 400 && $errs($r) === ['posisi_terakhir'], $r);
$r = call('POST', '/portal/job-experiences', [...$job, 'periode' => '2019-2021'], $token); check('periode sent -> 400 periode', $r['code'] === 400 && in_array('periode', $errs($r), true), $r);
$r = call('POST', '/portal/job-experiences', [...$job, 'tanggal_mulai' => '2019-13'], $token); check('a month 13 -> 400', $r['code'] === 400 && $errs($r) === ['tanggal_mulai'], $r);
$r = call('POST', '/portal/job-experiences', [...$job, 'tanggal_mulai' => '2019-03-05'], $token); check('a full date -> 400 (YYYY-MM)', $r['code'] === 400 && $errs($r) === ['tanggal_mulai'], $r);
$r = call('POST', '/portal/job-experiences', [...$job, 'tanggal_mulai' => $nextMonth, 'tanggal_selesai' => null], $token); check('a start next month -> 400', $r['code'] === 400 && $errs($r) === ['tanggal_mulai'], $r);
$r = call('POST', '/portal/job-experiences', [...$job, 'tanggal_selesai' => '2018-12'], $token); check('an end before the start -> 400', $r['code'] === 400 && $errs($r) === ['tanggal_selesai'], $r);
$r = call('POST', '/portal/job-experiences', $job, $token); $jobId = $data($r)['id'] ?? 0;
check('a full row -> 200, months back as YYYY-MM', $r['code'] === 200 && ($data($r)['tanggal_mulai'] ?? '') === '2019-03' && ($data($r)['tanggal_selesai'] ?? '') === '2021-08', $r);
$row = e2eRows("SELECT tanggal_mulai, tanggal_selesai FROM $t.trn_candidate_job_experience WHERE id = ?", [$jobId])[0] ?? [];
check('stored as the first day of the month', ($row['tanggal_mulai'] ?? '') === '2019-03-01' && ($row['tanggal_selesai'] ?? '') === '2021-08-01', ['code' => 0, 'raw' => json_encode($row)]);
$r = call('POST', '/portal/job-experiences', ['nama_perusahaan' => 'PT Kini', 'posisi_terakhir' => 'Lead', 'tanggal_mulai' => $thisMonth], $token);
check('no end month = still working there; this month is allowed', $r['code'] === 200 && $data($r)['tanggal_selesai'] === null && ($data($r)['tanggal_mulai'] ?? '') === $thisMonth, $r);
$r = call('PATCH', "/portal/job-experiences/$jobId", ['tanggal_selesai' => '2019-01'], $token); check('an edit is checked against the stored start -> 400', $r['code'] === 400 && $errs($r) === ['tanggal_selesai'], $r);
$r = call('POST', "/candidates/$wati/job-experiences", ['nama_perusahaan' => 'PT HR', 'posisi_terakhir' => 'Staff'], true); check('HR\'s route has the same rules -> 400', $r['code'] === 400 && $errs($r) === ['tanggal_mulai'], $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Submit: 422 {missing} with old-style rows\n";
e2eRun("UPDATE $t.trn_candidate_detail SET alamat_ktp_sama = NULL WHERE kode_candidate = ?", [$wati]);
e2eRun("INSERT INTO $t.trn_candidate_family (kode_candidate, nama, kode_hubungan, created_at) VALUES (?, 'Anak Lama', 'HB05', NOW())", [$wati]);
$oldFamily = (int) (e2eRows("SELECT MAX(id) AS id FROM $t.trn_candidate_family WHERE kode_candidate = ?", [$wati])[0]['id'] ?? 0);
e2eRun("INSERT INTO $t.trn_candidate_job_experience (kode_candidate, nama_perusahaan, periode, created_at) VALUES (?, 'PT Lama', '2015-2018', NOW())", [$wati]);
$oldJob = (int) (e2eRows("SELECT MAX(id) AS id FROM $t.trn_candidate_job_experience WHERE kode_candidate = ?", [$wati])[0]['id'] ?? 0);

$r = call('POST', '/portal/submit', null, $token); $missing = $r['json']['data']['missing'] ?? [];
check('submit -> 422 naming each gap', $r['code'] === 422 && $missing === ['alamat_ktp_sama', "families.$oldFamily.tanggal_lahir", "families.$oldFamily.jenis_kelamin", "families.$oldFamily.kode_status_pernikahan", "job_experiences.$oldJob.tanggal_mulai", "job_experiences.$oldJob.posisi_terakhir"], $r);
$r = call('GET', '/portal', null, $token); $old = array_values(array_filter($data($r)['job_experiences'] ?? [], fn($j) => $j['id'] === $oldJob))[0] ?? [];
check('the old row still shows its periode, no months', ($old['periode'] ?? '') === '2015-2018' && $old['tanggal_mulai'] === null, $r);
$r = call('PATCH', "/portal/job-experiences/$oldJob", ['lokasi_kerja' => 'Medan'], $token); check('editing the old row needs its months and title -> 400', $r['code'] === 400 && $errs($r) === ['tanggal_mulai', 'posisi_terakhir'], $r);
$r = call('PATCH', "/portal/job-experiences/$oldJob", ['tanggal_mulai' => '2015-01', 'tanggal_selesai' => '2018-12', 'posisi_terakhir' => 'Admin'], $token);
check('the old row completed; its periode is kept', $r['code'] === 200 && ($data($r)['tanggal_mulai'] ?? '') === '2015-01' && ($data($r)['periode'] ?? '') === '2015-2018', $r);
$r = call('PATCH', "/portal/families/$oldFamily", ['nama' => 'Anak Lama'], $token); check('editing the old family row needs a gender and a marital status -> 400', $r['code'] === 400 && $errs($r) === ['jenis_kelamin', 'kode_status_pernikahan'], $r);
call('PATCH', "/portal/families/$oldFamily", ['jenis_kelamin' => 'P', 'kode_status_pernikahan' => 'SP002', 'tanggal_lahir' => '2010-01-01'], $token);
$r = call('POST', '/portal/submit', null, $token);
check('only the KTP question left', $r['code'] === 422 && ($r['json']['data']['missing'] ?? []) === ['alamat_ktp_sama'], $r);
e2eRun("UPDATE $t.trn_candidate_detail SET alamat_ktp_sama = 0, alamat_ktp = NULL WHERE kode_candidate = ?", [$wati]);
$r = call('POST', '/portal/submit', null, $token); check('not the same, no KTP address (made with SQL) -> 422 alamat_ktp', $r['code'] === 422 && ($r['json']['data']['missing'] ?? []) === ['alamat_ktp'], $r);
call('PUT', '/portal/detail', ['alamat_ktp_sama' => true], $token);
$r = call('POST', '/portal/submit', null, $token); check('complete: Wati submits', $r['code'] === 200, $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
