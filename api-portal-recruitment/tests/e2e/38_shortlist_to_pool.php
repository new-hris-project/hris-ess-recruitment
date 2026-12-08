<?php
// Save to Candidate Pool from the Shortlisted tab (POST /applied-candidates/{kode}/to-pool): the applicant gets a pool row and
// leaves the shortlist; picked or already-pooled applicants answer 409; POST /talent-pools refuses the same email + PTK.
require __DIR__ . '/bootstrap.php';

$ptk = processPtk(['screening']);
/** Applies to $ptk and shortlists; returns [kode, email]. */
$applicant = function (string $name) use ($ptk, $fx, $run, $dir): array {
	$email = strtolower($name) . ".pool.$run@example.com";
	$r = call('POST', '/apply', [
		'kode_talent_request' => $ptk, 'kode_sumber_kandidat' => 'FRPORTAL', 'nama_depan' => $name, 'nama_belakang' => 'Pool', 'no_hp' => '0811000000',
		'email' => $email, 'kode_domisili' => $fx['prov'], 'tahun_pengalaman' => 2, 'tanggal_lahir' => '1995-01-01',
		'pendidikan_terakhir' => 'S1', 'posisi_pengalaman' => 'Staff', 'cv' => file_of("$dir/cv.pdf", 'application/pdf'),
	], false, true);
	$kode = $r['json']['data']['kode'] ?? '';
	check("$name applies", $r['code'] === 200 && $kode !== '', $r);
	$r = call('PATCH', "/applied-candidates/$kode", ['status' => 'shortlisted']); check("$name is shortlisted", $r['code'] === 200, $r);

	return [$kode, $email];
};
$inShortlist = function (string $email, string $kode): bool {
	$r = call('GET', '/applied-candidates?status=shortlisted&search=' . urlencode($email));

	return in_array($kode, array_column($r['json']['data'] ?? [], 'kode'), true);
};
$body = ['nama_jabatan_ptk' => 'E2E Staff', 'nama_organisasi_ptk' => 'E2E Org'];

echo "\n=== Save a shortlisted applicant to the pool\n";
[$a, $emailA] = $applicant('Ayu');
check('the applicant is in the Shortlisted list', $inShortlist($emailA, $a));
$r = call('POST', "/applied-candidates/$a/to-pool", ['no_identitas' => '3201']);
check('KTP number without birth date -> 400', $r['code'] === 400, $r);
// no position or organisation sent: they come from the PTK's structure slot (position and department)
$r = call('POST', "/applied-candidates/$a/to-pool", []);
$pool = $r['json']['data']['talent_pool'] ?? [];
check('saved without PTK names -> 200', $r['code'] === 200 && !empty($pool['id']), $r);
check('position and organisation are filled from the PTK',
	trim($pool['nama_jabatan_ptk'] ?? '') !== '' && trim($pool['nama_organisasi_ptk'] ?? '') !== '', $r);
check('the pool row comes from the applicant and is not manual input',
	($pool['email'] ?? '') === $emailA && ($pool['talent_request_id'] ?? '') === $ptk && ($pool['nama'] ?? '') === 'Ayu Pool'
	&& ($pool['is_manual_input'] ?? null) === false && ($pool['active'] ?? null) === true, $r);
check('the applicant carries the pool id', ($r['json']['data']['applied_candidate']['kode_talent_pool'] ?? '') === ($pool['id'] ?? 'x'), $r);
check('the applicant left the Shortlisted list', !$inShortlist($emailA, $a));
$r = call('GET', '/applied-candidates?status=shortlisted&search=' . urlencode($emailA));
check('the list total is counted after the filter', ($r['json']['total'] ?? -1) === 0, $r);
$r = call('GET', '/applied-candidates?search=' . urlencode($emailA));
check('without status the applicant is still listed', in_array($a, array_column($r['json']['data'] ?? [], 'kode'), true), $r);
$r = call('GET', "/applied-candidates/$a");
check('GET by kode still says shortlisted, with the pool id', ($r['json']['data']['status'] ?? '') === 'shortlisted' && !empty($r['json']['data']['kode_talent_pool']), $r);
$r = call('GET', '/talent-pools?email=' . urlencode($emailA));
check('the person shows in the Candidate Pool list once', count($r['json']['data'] ?? []) === 1, $r);

echo "\n=== Names sent are kept\n";
[$d, $emailD] = $applicant('Dewi');
$r = call('POST', "/applied-candidates/$d/to-pool", $body);
check('saved with names -> 200, names kept',
	$r['code'] === 200 && ($r['json']['data']['talent_pool']['nama_jabatan_ptk'] ?? '') === 'E2E Staff'
	&& ($r['json']['data']['talent_pool']['nama_organisasi_ptk'] ?? '') === 'E2E Org', $r);

echo "\n=== Second save\n";
$r = call('POST', "/applied-candidates/$a/to-pool", $body);
check('saved before -> 409', $r['code'] === 409, $r);
$r = call('GET', '/talent-pools?email=' . urlencode($emailA));
check('no second pool row', count($r['json']['data'] ?? []) === 1, $r);

echo "\n=== Duplicate guard on POST /talent-pools\n";
$manual = ['nama' => 'Ayu Pool', 'email' => strtoupper($emailA), ...$body];
$r = call('POST', '/talent-pools', [...$manual, 'talent_request_id' => $ptk]);
check('same email (any case) + PTK -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'Already in the candidate pool'), $r);
$r = call('POST', '/talent-pools', $manual);
check('same email without a PTK is not restricted', $r['code'] === 200, $r);

echo "\n=== Already in the pool for this PTK (manual row)\n";
[$b, $emailB] = $applicant('Budi');
$r = call('POST', '/talent-pools', ['nama' => 'Budi Pool', 'email' => $emailB, 'talent_request_id' => $ptk, ...$body]);
check('a manual pool row for the same PTK exists', $r['code'] === 200, $r);
$r = call('POST', "/applied-candidates/$b/to-pool", $body);
check('saving the applicant -> 409', $r['code'] === 409, $r);
check('and it stays in the Shortlisted list', $inShortlist($emailB, $b));

echo "\n=== Picked applicant\n";
[$c, $emailC] = $applicant('Citra');
$r = call('POST', '/candidates', ['kode_applied_candidate' => $c]);
check('HR picks Citra', $r['code'] === 200, $r);
$r = call('POST', "/applied-candidates/$c/to-pool", $body);
check('picked applicant -> 409 (use Release)', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'Release'), $r);

echo "\n=== Blacklisted email stays blacklisted\n";
[$d, $emailD] = $applicant('Dewi');
$r = call('POST', '/talent-pools', ['nama' => 'Dewi Pool', 'email' => $emailD, ...$body]);
$old = $r['json']['data']['id'] ?? '';
check('Dewi has an older pool row without a PTK', $r['code'] === 200 && $old !== '', $r);
$r = call('POST', "/talent-pools/$old/blacklist"); check('and is blacklisted', $r['code'] === 200, $r);
$r = call('POST', "/applied-candidates/$d/to-pool", $body);
check('saved -> 200 and the new row is blacklisted too', $r['code'] === 200 && !empty($r['json']['data']['talent_pool']['blacklisted_at']), $r);
check('the applicant left the Shortlisted list', !$inShortlist($emailD, $d));

// Move back to Shortlisted (POST /talent-pools/{id}/to-shortlist) was removed 2026-11-27: a pool row goes back to a PTK
// through POST /talent-pools/{id}/process (tests/e2e/48_pool_process.php is not written yet; checked in tinker).

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
