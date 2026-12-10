<?php
// Position and location dropdowns (read-only masters of hr_master). Reads only, writes nothing.
// Usage: php tests/e2e/08_position_location_dropdowns.php <login.json>
require __DIR__ . '/bootstrap.php';

$items = fn($r) => $r['json']['data'] ?? [];
$sortedByNama = function ($rows) {
	$names = array_column($rows, 'nama'); $sorted = $names;
	usort($sorted, 'strcasecmp');
	return array_map('strtolower', $names) === array_map('strtolower', $sorted);
};

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Positions: GET /posisi/dropdown\n";
$r = call('GET', '/posisi/dropdown', null, false); check('without a token -> 401', $r['code'] === 401, $r);

$r = call('GET', '/posisi/dropdown'); $rows = $items($r);
check('lists positions, not paginated', $r['code'] === 200 && count($rows) > 15 && !isset($r['json']['meta']), $r);
check('one row has kode, nama and the start/end level with their names, nothing else',
	array_keys($rows[0] ?? []) === ['kode', 'nama', 'kode_tingkat_jabatan_awal', 'nama_tingkat_jabatan_awal', 'kode_tingkat_jabatan_akhir', 'nama_tingkat_jabatan_akhir'], $r);
check('sorted by nama', $sortedByNama($rows));

$byKode = array_column($rows, null, 'kode');
// a position without a level stays in the list with null level fields (HRIS gave every position a level by 2026-10-25, JD000 too)
$p = array_values(array_filter($rows, fn($x) => $x['kode_tingkat_jabatan_awal'] === null))[0] ?? null;
if ($p) check("{$p['kode']} has no level: kept in the list, level fields null", $p['nama_tingkat_jabatan_awal'] === null && $p['kode_tingkat_jabatan_akhir'] === null && $p['nama_tingkat_jabatan_akhir'] === null);
else echo "        (every position has a level in HRIS now: the no-level check is skipped)
";
$p = $byKode['JD000001'] ?? null;
check('JD000001 "Advisor" has levels H1 to J, with their names',
	$p && $p['kode_tingkat_jabatan_awal'] === 'H1' && $p['kode_tingkat_jabatan_akhir'] === 'J'
	&& is_string($p['nama_tingkat_jabatan_awal']) && is_string($p['nama_tingkat_jabatan_akhir']));

$r = call('GET', '/posisi/dropdown?search=JD000001'); $found = array_column($items($r), 'kode');
check('search by kode', in_array('JD000001', $found, true) && count($found) < count($rows), $r);
$r = call('GET', '/posisi/dropdown?search=advisor'); $found = $items($r);
check('search by nama, case-insensitive', in_array('JD000001', array_column($found, 'kode'), true)
	&& count(array_filter($found, fn($x) => stripos($x['nama'], 'advisor') === false && stripos($x['kode'], 'advisor') === false)) === 0, $r);
$r = call('GET', '/posisi/dropdown?search=zzz-no-such-position'); check('search without a match -> empty list', $r['code'] === 200 && $items($r) === [], $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Locations: GET /lokasi/dropdown\n";
$r = call('GET', '/lokasi/dropdown', null, false); check('without a token -> 401', $r['code'] === 401, $r);

$r = call('GET', '/lokasi/dropdown'); $rows = $items($r);
check('lists locations, not paginated', $r['code'] === 200 && count($rows) > 15 && !isset($r['json']['meta']), $r);
check('one row has kode, nama, group, type (with names) and kota, nothing else',
	array_keys($rows[0] ?? []) === ['kode', 'nama', 'kode_lokasi_grup', 'nama_lokasi_grup', 'kode_tipe_lokasi', 'nama_tipe_lokasi', 'kota'], $r);
check('sorted by nama', $sortedByNama($rows));

$l = array_column($rows, null, 'kode')['DR01'] ?? null;
check('DR01 "CLP Biodiesel": group RIAU, type DS "Downstream", kota Pelintung',
	$l && $l['nama'] === 'CLP Biodiesel' && $l['kode_lokasi_grup'] === 'RIAU' && is_string($l['nama_lokasi_grup'])
	&& $l['kode_tipe_lokasi'] === 'DS' && $l['nama_tipe_lokasi'] === 'Downstream' && $l['kota'] === 'Pelintung');

$r = call('GET', '/lokasi/dropdown?search=DR01'); $found = array_column($items($r), 'kode');
check('search by kode', in_array('DR01', $found, true) && count($found) < count($rows), $r);
$r = call('GET', '/lokasi/dropdown?search=clp%20biodiesel'); check('search by nama, case-insensitive', in_array('DR01', array_column($items($r), 'kode'), true), $r);
$groupName = $l['nama_lokasi_grup'] ?? '';
$r = call('GET', '/lokasi/dropdown?search=' . urlencode($groupName)); $found = $items($r);
check('search by group name finds the locations of that group', $groupName !== '' && in_array('DR01', array_column($found, 'kode'), true), $r);
$r = call('GET', '/lokasi/dropdown?search=zzz-no-such-location'); check('search without a match -> empty list', $r['code'] === 200 && $items($r) === [], $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Employees: GET /karyawan/dropdown\n";
$r = call('GET', '/karyawan/dropdown', null, false); check('without a token -> 401', $r['code'] === 401, $r);

$r = call('GET', '/karyawan/dropdown'); $rows = $items($r);
check('lists employees, capped at 100 by default, no meta', $r['code'] === 200 && count($rows) > 0 && count($rows) <= 100 && !isset($r['json']['meta']), $r);
check('one row has nik, nama and email_kantor, nothing else', array_keys($rows[0] ?? []) === ['nik', 'nama', 'email_kantor'], $r);
check('sorted by nama', $sortedByNama($rows));
$r = call('GET', '/karyawan/dropdown?limit=3'); check('limit=3 -> 3 rows', count($items($r)) === 3, $r);
$r = call('GET', '/karyawan/dropdown?limit=0'); check('limit=0 is raised to 1', count($items($r)) === 1, $r);
$nik = $fx['hr'];
$r = call('GET', "/karyawan/dropdown?search=$nik"); check('search by nik finds the logged-in HR user', in_array($nik, array_column($items($r), 'nik'), true), $r);
$r = call('GET', '/karyawan/dropdown?search=zzz-no-such-employee'); check('search without a match -> empty list', $r['code'] === 200 && $items($r) === [], $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== PTK (stands in for the vacancy lookups): GET /talent-requests/dropdown\n";
$r = call('GET', '/talent-requests/dropdown', null, false); check('without a token -> 401', $r['code'] === 401, $r);

$r = call('GET', '/talent-requests/dropdown'); $open = $items($r);
check('open PTKs: every row is open, has the position/department names and the expected keys',
	$r['code'] === 200 && count($open) > 0 && array_filter($open, fn($x) => $x['open'] !== true) === []
	&& array_keys($open[0]) === ['kode', 'id_struktur_organisasi_detail', 'nama', 'posisi', 'department', 'struktur', 'tanggal_dibutuhkan', 'kategori_kebutuhan', 'jumlah_kebutuhan', 'open'], $r);
check('the PTK the other suites apply to is open and shows its position name', ($t = array_column($open, null, 'kode')[$fx['tr']] ?? null) && is_string($t['nama']));
$r = call('GET', '/talent-requests/dropdown?all=1'); $all = $items($r);
check('all=1 holds every open PTK and may add closed ones (open = false)', $r['code'] === 200 && count($all) >= count($open)
	&& array_diff(array_column($open, 'kode'), array_column($all, 'kode')) === [], $r);
$r = call('GET', '/talent-requests/dropdown?search=' . $fx['tr']); check('search by PTK number', array_column($items($r), 'kode') === [$fx['tr']], $r);
$r = call('GET', '/talent-requests/dropdown?search=zzz-no-such-ptk'); check('search without a match -> empty list', $r['code'] === 200 && $items($r) === [], $r);

// ---------------------------------------------------------------------------------------------------------------
// needs tests/e2e/fixtures/approval_chain.sql (kept on the dummy server): requester 2099200001, superiors 2099200002/3
echo "\n=== Superiors for an approval: GET /atasan/dropdown\n";
$r = call('GET', '/atasan/dropdown', null, false); check('without a token -> 401', $r['code'] === 401, $r);
$r = call('GET', '/atasan/dropdown?nik=2099200001');
check('requester 2099200001: superior 1 and 2, by level, with names', $r['code'] === 200 && $items($r) === [
	['level' => 1, 'nik' => '2099200002', 'nama' => 'DUMMY RECRUITMENT ASST MANAGER'],
	['level' => 2, 'nik' => '2099200003', 'nama' => 'DUMMY RECRUITMENT TALENT MANAGER'],
], $r);
$r = call('GET', '/atasan/dropdown?nik=2099200002'); check('an employee without superiors -> empty list', $r['code'] === 200 && $items($r) === [], $r);
$r = call('GET', '/atasan/dropdown?nik=0000000000'); check('unknown nik -> 404', $r['code'] === 404, $r);
$r = call('GET', '/atasan/dropdown'); check('without nik it answers for the logged-in user: a list of level/nik/nama rows',
	$r['code'] === 200 && array_filter($items($r), fn($x) => array_keys($x) !== ['level', 'nik', 'nama']) === [], $r);

// ---------------------------------------------------------------------------------------------------------------
// the requester of PTK2026100006 has no org-structure assignment (those FKs point to hr_master_2024), so the chain
// itself is covered by OrgChain::climb on an in-memory tree, not here
echo "\n=== Interviewer suggestions: GET /interviewer/dropdown\n";
$r = call('GET', '/interviewer/dropdown?kode_talent_request=PTK2026100006', null, false); check('without a token -> 401', $r['code'] === 401, $r);
$r = call('GET', '/interviewer/dropdown'); check('kode_talent_request missing -> 400', $r['code'] === 400, $r);
$r = call('GET', '/interviewer/dropdown?kode_talent_request=NOPE'); check('unknown PTK -> 404', $r['code'] === 404, $r);
$bad = array_filter(['0', '6', 'abc', '1.5'], fn($v) => call('GET', "/interviewer/dropdown?kode_talent_request=PTK2026100006&level=$v")['code'] !== 400);
check('level 0, 6, abc and 1.5 -> 400', $bad === []);
$r = call('GET', '/interviewer/dropdown?kode_talent_request=PTK2026100006'); check('a requester without a slot -> 200 with an empty list', $r['code'] === 200 && $items($r) === [], $r);
$r = call('GET', '/interviewer/dropdown?kode_talent_request=PTK2026100006&level=1'); check('same with level=1', $r['code'] === 200 && $items($r) === [], $r);

// ---------------------------------------------------------------------------------------------------------------
// where a PTK starts: a vacant slot of the org structure. A slot has `budget` seats; vacant = seats left (budget minus
// the people who hold it today in hr_transaksi_2026.trn_struktur_organisasi). On the dummy server slot 25 (HRIS Officer,
// budget 2) has 2 holders, slot 22 (budget 2) has none and slot 1 has none.
echo "\n=== Vacant slots: GET /struktur-organisasi/dropdown?vacant=1\n";
$r = call('GET', '/struktur-organisasi/dropdown'); $slots = array_column($items($r), null, 'id');
check('every slot row has budget, terisi, sisa (whole numbers) and vacant (boolean)', $r['code'] === 200 && count($slots) > 0
	&& array_filter($slots, fn($x) => !is_int($x['budget'] ?? null) || !is_int($x['terisi'] ?? null) || !is_int($x['sisa'] ?? null) || !is_bool($x['vacant'] ?? null)) === [], $r);
check('sisa is budget minus terisi (never below 0) and vacant means sisa > 0',
	array_filter($slots, fn($x) => $x['sisa'] !== max(0, $x['budget'] - $x['terisi']) || $x['vacant'] !== ($x['sisa'] > 0)) === []);
check('slot 25: budget 2, 2 holders -> full, not vacant', ($slots[25]['budget'] ?? null) === 2 && ($slots[25]['terisi'] ?? null) === 2 && ($slots[25]['sisa'] ?? null) === 0 && ($slots[25]['vacant'] ?? null) === false);
check('slot 22: budget 2, nobody -> 2 seats left, vacant', ($slots[22]['budget'] ?? null) === 2 && ($slots[22]['terisi'] ?? null) === 0 && ($slots[22]['sisa'] ?? null) === 2 && ($slots[22]['vacant'] ?? null) === true);
$r = call('GET', '/struktur-organisasi/dropdown?vacant=1'); $vac = array_column($items($r), null, 'id');
check('vacant=1 keeps only slots with seats left: slots 1 and 22 in, slot 25 out', $r['code'] === 200 && isset($vac[1], $vac[22]) && !isset($vac[25]) && array_filter($vac, fn($x) => $x['vacant'] !== true) === [], $r);
check('vacant=1 is the full list minus the full slots', count($vac) === count(array_filter($slots, fn($x) => $x['vacant'])));

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Kinds of hire (employee types): GET /tipe-karyawan/dropdown\n";
$r = call('GET', '/tipe-karyawan/dropdown', null, false); check('without a token -> 401', $r['code'] === 401, $r);
$r = call('GET', '/tipe-karyawan/dropdown'); $types = array_column($items($r), null, 'kode');
check('lists exactly the four kinds of hire a vacancy may have: contract, mahasiswa, permanent, trainee (sorted by nama)',
	$r['code'] === 200 && array_column($items($r), 'kode') === ['CON', 'MHS', 'PMN', 'TRN'] && $sortedByNama($items($r)), $r);
check('each has kode, nama and bulan (a whole number)', array_filter($types, fn($x) => array_keys($x) !== ['kode', 'nama', 'bulan'] || !is_int($x['bulan'])) === []);
check('PMN is PERMANENT (0 months), CON is CONTRACT (12), MHS is shown as Magang (6), TRN is TRAINEE (6)', ($types['PMN']['nama'] ?? '') === 'PERMANENT' && ($types['PMN']['bulan'] ?? -1) === 0 && ($types['CON']['nama'] ?? '') === 'CONTRACT' && ($types['CON']['bulan'] ?? -1) === 12
	&& ($types['MHS']['nama'] ?? '') === 'Magang' && ($types['MHS']['bulan'] ?? -1) === 6 && ($types['TRN']['nama'] ?? '') === 'TRAINEE');
check('the other values of the master (probation, acting, advisor, director, expat) are not offered', array_intersect(array_keys($types), ['PBT', 'ACT', 'ADV', 'DIR', 'EXP']) === []);
$r = call('GET', '/tipe-karyawan/dropdown?search=perm'); check('search by name', array_column($items($r), 'kode') === ['PMN'], $r);
$r = call('GET', '/tipe-karyawan/dropdown?search=prob'); check('searching for a value that is not allowed finds nothing', $items($r) === [], $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
