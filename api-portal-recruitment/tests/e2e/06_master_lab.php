<?php
// Lab master (mst_lab), MCUs by lab, and the paginated + dropdown lists of lab, alasan and interview kriteria.
// Usage: php tests/e2e/06_master_lab.php <login.json>
require __DIR__ . '/bootstrap.php';

$at = fn($rel) => date('Y-m-d H:i:s', strtotime($rel));
$items = fn($r) => $r['json']['data'] ?? [];
$hasMeta = fn($r) => isset($r['json']['meta']['current_page'], $r['json']['meta']['per_page'], $r['json']['meta']['total'], $r['json']['meta']['last_page']);
$num = fn($kode) => (int) substr($kode, 3);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Lab master: seed, generated codes, lists\n";
$r = call('GET', '/lab'); check('GET /lab is paginated (15 by default) and holds the 71 seeded labs', $r['code'] === 200 && $hasMeta($r) && $r['json']['meta']['per_page'] === 15 && $r['json']['meta']['total'] >= 71, $r);
$r = call('GET', '/lab?per_page=5&page=2'); check('per_page=5&page=2 -> 5 labs, page 2', count($items($r)) === 5 && ($r['json']['meta']['current_page'] ?? 0) === 2, $r);
$r = call('GET', '/lab/LAB001'); check('LAB001 is the catch-all "RSUD / Klinik Setempat"', ($r['json']['data']['nama'] ?? '') === 'RSUD / Klinik Setempat', $r);
$r = call('GET', '/lab/NOPE'); check('unknown lab -> 404', $r['code'] === 404, $r);

$r = call('POST', '/lab', ['nama' => "Lab Sim X $run"]); check('create without alamat -> 400', $r['code'] === 400 && isset($r['json']['data']['alamat']), $r);
$r = call('POST', '/lab', ['kode' => 'ZZZ', 'nama' => "Lab Sim A $run", 'alamat' => "Jl. Lab Sim $run No. 1", 'telp' => '021-000']);
$labA = $r['json']['data']['kode'] ?? '';
check('HR adds a lab: the code is generated and a sent kode is ignored', $r['code'] === 200 && preg_match('/^LAB\d{3,}$/', $labA) && ($r['json']['data']['aktif'] ?? false) === true, $r);
$r = call('POST', '/lab', ['nama' => "Lab Sim B $run", 'alamat' => "Jl. Lab Sim $run No. 2"]);
$labB = $r['json']['data']['kode'] ?? '';
check('the next lab gets the next number', $r['code'] === 200 && $num($labB) === $num($labA) + 1, $r);
$r = call('POST', '/lab', ['nama' => "Lab Sim A $run", 'alamat' => 'x']); check('duplicate nama -> 400', $r['code'] === 400 && isset($r['json']['data']['nama']), $r);
$r = call('PATCH', "/lab/$labA", ['nama' => "Lab Sim A $run"]); check('a lab may keep its own nama on PATCH', $r['code'] === 200, $r);
$r = call('PATCH', "/lab/$labB", ['nama' => "Lab Sim A $run"]); check("renaming to another lab's nama -> 400", $r['code'] === 400, $r);

$r = call('GET', '/lab?search=' . urlencode("Jl. Lab Sim $run")); check('search matches the address', ($r['json']['meta']['total'] ?? 0) === 2, $r);
$r = call('GET', '/lab?search=021-000'); check('search matches the phone', in_array($labA, array_column($items($r), 'kode'), true), $r);

$r = call('PATCH', "/lab/$labB", ['aktif' => false]); check('HR deactivates lab B', $r['code'] === 200 && ($r['json']['data']['aktif'] ?? true) === false, $r);
$r = call('GET', '/lab/dropdown?search=' . urlencode("Lab Sim A $run"));
$row = $items($r)[0] ?? [];
check('the dropdown shows lab A with kode, nama, alamat, telp only', $r['code'] === 200 && !isset($r['json']['meta']) && ($row['kode'] ?? '') === $labA && array_keys($row) === ['kode', 'nama', 'alamat', 'telp'], $r);
$r = call('GET', '/lab/dropdown'); $kodes = array_column($items($r), 'kode');
check('the dropdown hides the inactive lab B, shows LAB001', !in_array($labB, $kodes, true) && in_array('LAB001', $kodes, true), $r);
$names = array_column($items($r), 'nama'); $sorted = $names; sort($sorted, SORT_STRING | SORT_FLAG_CASE);
check('the dropdown is sorted by nama', $names === $sorted);
$r = call('GET', '/lab?aktif=0&search=' . urlencode("Lab Sim B $run")); check('the paginated list still finds lab B with aktif=0', array_column($items($r), 'kode') === [$labB], $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Fani: MCUs by lab\n";
$fani = pick('Fani', ['mcu']);
$mcu = ['tanggal' => $at('+2 days 09:00'), 'kode_lab' => $labA, 'alamat' => 'Lantai 2'];
$r = call('POST', "/candidates/$fani/mcus", [...$mcu, 'kode_lab' => $labB]); check('schedule at an inactive lab -> 400', $r['code'] === 400 && isset($r['json']['data']['kode_lab']), $r);
$r = call('POST', "/candidates/$fani/mcus", [...$mcu, 'kode_lab' => 'LABXXX']); check('schedule at an unknown lab -> 400', $r['code'] === 400 && isset($r['json']['data']['kode_lab']), $r);
$r = call('POST', "/candidates/$fani/mcus", ['tanggal' => $mcu['tanggal'], 'klinik' => 'Klinik lama']); check('the old klinik field alone -> 400 (kode_lab required)', $r['code'] === 400 && isset($r['json']['data']['kode_lab']), $r);
$r = call('POST', "/candidates/$fani/mcus", $mcu);
$m1 = $r['json']['data']['id'] ?? 0; $d = $r['json']['data'] ?? [];
check('HR schedules the MCU at lab A: lab details in the response, no klinik', $r['code'] === 200 && ($d['kode_lab'] ?? '') === $labA && ($d['lab']['alamat'] ?? '') === "Jl. Lab Sim $run No. 1" && ($d['alamat'] ?? '') === 'Lantai 2' && !array_key_exists('klinik', $d), $r);

$r = call('PATCH', "/lab/$labA", ['aktif' => false]); check('HR deactivates lab A while the MCU is scheduled there', $r['code'] === 200, $r);
$r = call('PATCH', "/mcus/$m1", ['tanggal' => $at('+3 days 09:00'), 'kode_lab' => $labA]); check('rescheduling with the same, now inactive, lab -> 200', $r['code'] === 200 && ($r['json']['data']['kode_lab'] ?? '') === $labA, $r);
$r = call('PATCH', "/mcus/$m1", ['kode_lab' => $labB]); check('switching to another inactive lab -> 400', $r['code'] === 400 && isset($r['json']['data']['kode_lab']), $r);
$r = call('PATCH', "/mcus/$m1", ['kode_lab' => 'LAB002']); check('switching to an active lab -> 200', $r['code'] === 200 && ($r['json']['data']['lab']['kode'] ?? '') === 'LAB002', $r);
$r = call('PATCH', "/mcus/$m1", ['kode_lab' => $labA]); check('switching back to lab A, inactive and no longer its own -> 400', $r['code'] === 400, $r);
$r = call('PATCH', "/lab/$labA", ['aktif' => true]); check('HR reactivates lab A', $r['code'] === 200, $r);
$r = call('PATCH', "/mcus/$m1", ['kode_lab' => $labA]); check('and moves the MCU back to it', $r['code'] === 200, $r);

$r = call('PATCH', "/lab/$labA", ['alamat' => "Jl. Lab Sim $run No. 99", 'telp' => '021-999']); check('HR corrects lab A\'s address while it is used', $r['code'] === 200, $r);
$r = call('GET', "/mcus/$m1"); check('GET /mcus/{id} shows the new address', ($r['json']['data']['lab']['alamat'] ?? '') === "Jl. Lab Sim $run No. 99" && ($r['json']['data']['lab']['telp'] ?? '') === '021-999', $r);
$r = call('GET', "/candidates/$fani/mcus"); check('GET /candidates/{kode}/mcus too', ($items($r)[0]['lab']['alamat'] ?? '') === "Jl. Lab Sim $run No. 99", $r);
$r = call('GET', "/candidates/$fani"); check('and the candidate detail', ($r['json']['data']['mcus'][0]['lab']['alamat'] ?? '') === "Jl. Lab Sim $run No. 99", $r);
$token = portalLogin($fani);
$r = call('GET', '/portal/mcus', null, $token); $row = $items($r)[0] ?? [];
check('Fani sees lab A with its new address on the portal, no klinik', ($row['lab']['kode'] ?? '') === $labA && ($row['lab']['alamat'] ?? '') === "Jl. Lab Sim $run No. 99" && ($row['alamat'] ?? '') === 'Lantai 2' && !array_key_exists('klinik', $row), $r);
check('the portal lab shows kode, nama, alamat, telp only', array_keys($row['lab'] ?? []) === ['kode', 'nama', 'alamat', 'telp'], $r);

$r = call('POST', "/mcus/$m1/result", ['hasil' => 'unfit'], true, true); check('MCU result unfit', $r['code'] === 200, $r);
$r = call('POST', "/mcus/$m1/second-opinion", [...$mcu, 'kode_lab' => $labB]); check('second opinion at an inactive lab -> 400', $r['code'] === 400 && isset($r['json']['data']['kode_lab']), $r);
$r = call('POST', "/mcus/$m1/second-opinion", [...$mcu, 'kode_lab' => 'LAB002']); check('second opinion at LAB002 -> 200', $r['code'] === 200 && ($r['json']['data']['lab']['kode'] ?? '') === 'LAB002', $r);

$r = call('DELETE', "/lab/$labA"); check('delete a lab an MCU uses -> 409', $r['code'] === 409, $r);
$r = call('POST', '/lab', ['nama' => "Lab Sim C $run", 'alamat' => 'Jl. Hapus']); $labC = $r['json']['data']['kode'] ?? '';
$r = call('DELETE', "/lab/$labC"); check('delete an unused lab -> 200', $r['code'] === 200, $r);
$r = call('GET', "/lab/$labC"); check('it is gone', $r['code'] === 404, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Alasan: paginated list and dropdown\n";
$ra = "L6A$run"; $rb = "L6B$run"; $rc = "L6C$run";
call('POST', '/alasan', ['kode' => $ra, 'nama' => "Sim6 umum $run"]);
call('POST', '/alasan', ['kode' => $rb, 'nama' => "Sim6 nonaktif $run", 'aktif' => false]);
$r = call('POST', '/alasan', ['kode' => $rc, 'nama' => "Sim6 offering $run", 'kategori' => 'offering']); check('HR adds three reasons', $r['code'] === 200, $r);
$r = call('GET', '/alasan?per_page=1'); check('GET /alasan is paginated', $hasMeta($r) && count($items($r)) === 1, $r);
$r = call('GET', "/alasan?search=Sim6&aktif=0"); check('search + aktif=0 finds the inactive one', in_array($rb, array_column($items($r), 'kode'), true) && !in_array($ra, array_column($items($r), 'kode'), true), $r);
$r = call('GET', "/alasan?search=$rc&kategori=offering"); check('search by kode + kategori', array_column($items($r), 'kode') === [$rc], $r);
$r = call('GET', '/alasan/dropdown'); $kodes = array_column($items($r), 'kode'); $row = $items($r)[0] ?? [];
check('the dropdown has active reasons only, kode + nama, not paginated', in_array($ra, $kodes, true) && !in_array($rb, $kodes, true) && array_keys($row) === ['kode', 'nama'] && !isset($r['json']['meta']), $r);
$r = call('GET', '/alasan/dropdown?kategori=offering'); $kodes = array_column($items($r), 'kode');
check('the dropdown filters by kategori', in_array($rc, $kodes, true) && !in_array($ra, $kodes, true), $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Interview kriteria: paginated list and dropdown\n";
$r = call('POST', '/interview-kriteria', ['header' => "Sim6 $run", 'subheader' => 'aktif', 'deskripsi' => 'Bisa menjelaskan.']); $ka = $r['json']['data']['id'] ?? 0;
$r = call('POST', '/interview-kriteria', ['header' => "Sim6 $run", 'subheader' => 'nonaktif', 'aktif' => false]); $kb = $r['json']['data']['id'] ?? 0;
check('HR adds two criteria', $ka && $kb, $r);
$r = call('GET', '/interview-kriteria?per_page=1'); check('GET /interview-kriteria is paginated', $hasMeta($r) && count($items($r)) === 1, $r);
$r = call('GET', '/interview-kriteria?search=' . urlencode("Sim6 $run")); check('search finds both', ($r['json']['meta']['total'] ?? 0) === 2, $r);
$r = call('GET', '/interview-kriteria/dropdown?search=' . urlencode("Sim6 $run")); $row = $items($r)[0] ?? [];
check('the dropdown has the active one only, with id, header, subheader, deskripsi', array_column($items($r), 'id') === [$ka] && array_keys($row) === ['id', 'header', 'subheader', 'deskripsi'] && !isset($r['json']['meta']), $r);

// what this suite made only to test the screens goes out of HR's dropdowns again (deactivated, not deleted)
e2eDeactivate('mst_lab', 'kode', [$labA, $labB]);
e2eDeactivate('mst_alasan', 'kode', [$ra, $rb, $rc]);
e2eDeactivate('mst_interview_kriteria', 'id', [$ka, $kb]);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
