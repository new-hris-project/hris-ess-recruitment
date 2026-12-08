<?php
// Candidate Database (GET /candidate-database, GET /candidate-database/{email}): one row per person over applicants, picked
// candidates and the talent pool; stage, nested detail on the detail endpoint only, last_updated moving with any edit, search,
// filters, validation, 404. Read only: no migration.
require __DIR__ . '/bootstrap.php';

$ptk = processPtk(['screening']);
/** Applies to $ptk and shortlists; returns [kode, email]. */
$applicant = function (string $name, string $tag = '') use ($ptk, $fx, $run, $dir): array {
	$email = strtolower($name) . "$tag.cdb.$run@example.com";
	$r = call('POST', '/apply', [
		'kode_talent_request' => $ptk, 'nama_depan' => $name, 'nama_belakang' => 'Cdb', 'no_hp' => '0811000000',
		'email' => $email, 'kode_domisili' => $fx['prov'], 'tahun_pengalaman' => 2, 'tanggal_lahir' => '1995-01-01',
		'pendidikan_terakhir' => 'S1', 'posisi_pengalaman' => 'Staff', 'cv' => file_of("$dir/cv.pdf", 'application/pdf'),
	], false, true);
	$kode = $r['json']['data']['kode'] ?? '';
	check("$name applies", $r['code'] === 200 && $kode !== '', $r);
	$r = call('PATCH', "/applied-candidates/$kode", ['status' => 'shortlisted']); check("$name is shortlisted", $r['code'] === 200, $r);

	return [$kode, $email];
};
/** The list rows of one search term. */
$find = fn(string $search, string $extra = ''): array => call('GET', '/candidate-database?per_page=100&search=' . urlencode($search) . $extra)['json']['data'] ?? [];
$one = fn(string $email) => call('GET', '/candidate-database/' . rawurlencode($email));

echo "\n=== A shortlisted applicant\n";
[$a, $emailA] = $applicant('Ayu');
$rows = $find($emailA);
check('appears once', count($rows) === 1, $rows);
$row = $rows[0] ?? [];
check('stage shortlisted, from the application', ($row['stage'] ?? '') === 'shortlisted' && ($row['source_type'] ?? '') === 'job_portal' && ($row['nama_depan'] ?? '') === 'Ayu', $row);
check('application date and last updated are set', !empty($row['application_date']) && !empty($row['last_updated']), $row);
check('education and experience come from the application', ($row['pendidikan_terakhir']['jenjang'] ?? '') === 'S1' && ($row['pengalaman']['posisi'] ?? '') === 'Staff', $row);
check('the CV points at the applicant download', ($row['cv_path'] ?? '') === "/applied-candidates/$a/cv", $row);
check('no candidates yet and not blacklisted', ($row['candidates'] ?? null) === [] && ($row['blacklisted'] ?? null) === false, $row);
check('the list has no nested detail', !array_key_exists('families', $row) && !array_key_exists('detail', $row), $row);
$r = $one($emailA); $d = $r['json']['data'] ?? [];
check('detail endpoint -> 200 with nested parts empty', $r['code'] === 200 && ($d['detail'] ?? 'x') === null && ($d['families'] ?? 'x') === [] && ($d['references'] ?? 'x') === [], $r);
$r = $one(strtoupper($emailA));
check('the email is matched in any case', $r['code'] === 200, $r);

echo "\n=== Saved to the talent pool\n";
$r = call('POST', "/applied-candidates/$a/to-pool", ['nama_jabatan_ptk' => 'E2E Staff', 'nama_organisasi_ptk' => 'E2E Org']);
check('saved to the pool', $r['code'] === 200, $r);
$rows = $find($emailA);
check('still one row, now stage talent_pool', count($rows) === 1 && ($rows[0]['stage'] ?? '') === 'talent_pool', $rows);

echo "\n=== A picked candidate with detail, family and job experience\n";
[$b, $emailB] = $applicant('Budi');
$r = call('POST', '/candidates', ['kode_applied_candidate' => $b]);
$cand = $r['json']['data']['kode'] ?? '';
check('HR picks Budi', $r['code'] === 200 && $cand !== '', $r);
$r = call('PUT', "/candidates/$cand/detail", ['jenis_kelamin' => 'L', 'tempat_lahir' => 'Medan', 'alamat_saat_ini' => 'Jl. Cdb 1', 'no_identitas' => "3201{$run}77", 'tinggi_badan' => 170, 'berat_badan' => 65]);
check('HR saves his detail', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$cand/job-experiences", ['nama_perusahaan' => 'PT Cdb', 'posisi_terakhir' => 'Analyst', 'tanggal_mulai' => '2022-01', 'tanggal_selesai' => null]);
check('HR adds a job experience', $r['code'] === 200, $r);
$rows = $find($emailB);
$row = $rows[0] ?? [];
check('one row, stage candidate, listing his candidate', count($rows) === 1 && ($row['stage'] ?? '') === 'candidate' && ($row['candidates'][0]['kode'] ?? '') === $cand, $rows);
check('the flat fields come from the detail', ($row['tempat_lahir'] ?? '') === 'Medan' && ($row['jenis_kelamin'] ?? '') === 'L' && ($row['alamat_saat_ini'] ?? '') === 'Jl. Cdb 1' && (float) ($row['tinggi_badan'] ?? 0) === 170.0, $row);
check('experience is the current job', ($row['pengalaman']['nama_perusahaan'] ?? '') === 'PT Cdb' && ($row['pengalaman']['posisi'] ?? '') === 'Analyst', $row);
check('the CV points at the candidate download', ($row['cv_path'] ?? '') === "/candidates/$cand/cv", $row);
check('search by KTP number finds him', count($find("3201{$run}77")) === 1, null);
$before = $row['last_updated'] ?? '';
sleep(2);
$r = call('POST', "/candidates/$cand/families", ['nama' => 'Ayah Budi', 'kode_hubungan' => 'HB01', 'kode_status_pernikahan' => 'SP001']);
check('HR adds a family member', $r['code'] === 200, $r);
$row = $find($emailB)[0] ?? [];
check('last_updated moved when only a family row changed', ($row['last_updated'] ?? '') > $before, [$before, $row['last_updated'] ?? null]);
$r = $one($emailB); $d = $r['json']['data'] ?? [];
check('detail endpoint has the nested parts', $r['code'] === 200 && ($d['detail']['tempat_lahir'] ?? '') === 'Medan' && count($d['families'] ?? []) === 1 && count($d['job_experiences'] ?? []) === 1, $r);

echo "\n=== A pool-only person (manual row)\n";
$emailP = "pool.only.cdb.$run@example.com";
$r = call('POST', '/talent-pools', ['nama' => 'Pool Only', 'email' => $emailP, 'nama_jabatan_ptk' => 'E2E Staff', 'nama_organisasi_ptk' => 'E2E Org']);
check('manual pool row created', $r['code'] === 200, $r);
$row = $find($emailP)[0] ?? [];
check('stage talent_pool, source talent_search, nested empty', ($row['stage'] ?? '') === 'talent_pool' && ($row['source_type'] ?? '') === 'talent_search' && ($row['nama_depan'] ?? '') === 'Pool Only', $row);

echo "\n=== Search, filters, sort, paging\n";
check('search by name', count($find('Budi Cdb')) >= 1, null);
check('search by phone finds both applicants', count(array_filter($find('0811000000'), fn($x) => str_contains($x['email'], ".cdb.$run@"))) === 2, null);
$r = call('GET', '/candidate-database?per_page=100&source_type=talent_search&search=' . urlencode($emailP));
check('source_type filter keeps the manual pool person', count($r['json']['data'] ?? []) === 1, $r);
$r = call('GET', '/candidate-database?per_page=100&source_type=job_portal&search=' . urlencode($emailP));
check('source_type filter leaves him out for job_portal', count($r['json']['data'] ?? []) === 0, $r);
check('education filter', count($find($emailB, '&education=S1')) === 1 && count($find($emailB, '&education=D3')) === 0, null);
check('applied date range', count($find($emailB, '&applied_from=' . date('Y-m-d'))) === 1 && count($find($emailB, '&applied_to=2000-01-01')) === 0, null);
check('updated date range', count($find($emailB, '&updated_from=' . date('Y-m-d'))) === 1 && count($find($emailB, '&updated_to=2000-01-01')) === 0, null);
$r = call('GET', '/candidate-database?per_page=100&search=' . urlencode(".cdb.$run@"));
$times = array_column($r['json']['data'] ?? [], 'last_updated');
$sorted = $times; rsort($sorted);
check('sorted by last updated, newest first', count($times) >= 3 && $times === $sorted, $times);
$r = call('GET', '/candidate-database?per_page=1');
check('paging: per_page 1 -> one row and a total', count($r['json']['data'] ?? []) === 1 && ($r['json']['meta']['total'] ?? 0) >= 3 && ($r['json']['meta']['per_page'] ?? 0) === 1, $r);

echo "\n=== Stage and blacklisted filters, export\n";
check('stage filter: one stage', count($find($emailB, '&stage=candidate')) === 1 && count($find($emailB, '&stage=applicant')) === 0, null);
check('stage filter: several, comma separated', count($find($emailB, '&stage=applicant,candidate')) === 1 && count($find($emailB, '&stage=applicant,talent_pool')) === 0, null);
check('stage filter: array form', count($find($emailB, '&stage[]=shortlisted&stage[]=candidate')) === 1, null);
check('stage filter: a talent pool person', count($find($emailA, '&stage=talent_pool')) === 1 && count($find($emailA, '&stage=shortlisted')) === 0, null);
check('blacklisted=0 keeps a clean person, blacklisted=1 leaves him out', count($find($emailB, '&blacklisted=0')) === 1 && count($find($emailB, '&blacklisted=1')) === 0, null);
$r = call('GET', '/candidate-database/export?search=' . urlencode(".cdb.$run@"));
$ex = $r['json']['data'] ?? [];
check('export: every match in one answer, no meta, same row shape', $r['code'] === 200 && count($ex) >= 3 && !isset($r['json']['meta']) && isset($ex[0]['stage'], $ex[0]['candidates']), $r);
$r = call('GET', '/candidate-database/export?stage=candidate&search=' . urlencode($emailB));
check('export takes the list filters', count($r['json']['data'] ?? []) === 1, $r);
$r = call('GET', '/candidate-database/export?stage=nope');
check('export: unknown stage -> 400/422', in_array($r['code'], [400, 422], true), $r);

echo "\n=== Refused\n";
$r = call('GET', '/candidate-database?stage=nope');
check('unknown stage -> 400/422', in_array($r['code'], [400, 422], true), $r);
$r = call('GET', '/candidate-database?blacklisted=maybe');
check('bad blacklisted -> 400/422', in_array($r['code'], [400, 422], true), $r);
$r = call('GET', '/candidate-database?source_type=nope');
check('unknown source_type -> 400/422', in_array($r['code'], [400, 422], true), $r);
$r = call('GET', '/candidate-database?applied_from=21-11-2026');
check('bad date -> 400/422', in_array($r['code'], [400, 422], true), $r);
echo "\n=== An email with a plus sign\n";
[$p, $emailPlus] = $applicant('Citra', '+tag');
$r = $one($emailPlus);
check('detail of an email with + -> 200 (not 404)', $r['code'] === 200 && ($r['json']['data']['email'] ?? '') === $emailPlus, $r);

$r = $one("nobody.$run@example.com");
check('unknown email -> 404', $r['code'] === 404, $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
