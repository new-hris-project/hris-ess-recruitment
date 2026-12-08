<?php
// One PTK at a time per person (spec 2026-11-06-one-ptk-per-person-design.md): an applicant whose person is in process for another
// PTK cannot be picked and the list says where; failing there frees them.
require __DIR__ . '/bootstrap.php';

echo "\n=== In process for one PTK\n";
// pick() files one PTK per step list: two lists, two PTKs, one email (the same name)
$first = pick('Sama', ['screening']);
$ptkB = processPtk(['psychotest']);
$r = call('POST', '/apply', [
	'kode_talent_request' => $ptkB, 'kode_sumber_kandidat' => 'FRPORTAL', 'nama_depan' => 'Sama', 'nama_belakang' => 'Sim', 'no_hp' => '0811000000',
	'email' => "sama.sim.$run@example.com", 'kode_domisili' => $fx['prov'], 'tahun_pengalaman' => 2, 'tanggal_lahir' => '1995-01-01',
	'pendidikan_terakhir' => 'S1', 'posisi_pengalaman' => 'Staff', 'cv' => file_of("$dir/cv.pdf", 'application/pdf'),
], false, true);
$second = $r['json']['data']['kode'] ?? '';
check('the same person applies to another PTK', $r['code'] === 200 && $second !== '', $r);
$r = call('PATCH', "/applied-candidates/$second", ['status' => 'shortlisted']); check('shortlisting is still allowed', $r['code'] === 200, $r);

$r = call('GET', "/applied-candidates?search=sama.sim.$run");
$row = array_values(array_filter($r['json']['data'] ?? [], fn($a) => $a['kode'] === $second))[0] ?? [];
check('the list says where the person is in process', ($row['diproses_di']['kode'] ?? '') === $first && ($row['diproses_di']['status_rekrutmen'] ?? '') === 'in_process', $r);
$r = call('POST', '/candidates', ['kode_applied_candidate' => $second]);
check('picking for the other PTK -> 409 in_process_elsewhere', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'in_process_elsewhere' && ($r['json']['data']['candidate']['kode'] ?? '') === $first, $r);

echo "\n=== Failed there: free\n";
$r = call('POST', "/candidates/$first/steps/screening/result", ['hasil' => 'failed', 'kode_alasan' => e2eAlasan("E2E$run", "E2E fail $run")]);
check('the first PTK fails the person', $r['code'] === 200, $r);
$r = call('POST', '/candidates', ['kode_applied_candidate' => $second]);
check('now the other PTK can pick them', $r['code'] === 200 && !empty($r['json']['data']['kode']), $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
