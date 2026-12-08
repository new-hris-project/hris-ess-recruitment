<?php
// Recruitment cost (spec 2026-11-05-recruitment-cost-design.md): the master, an item shown on its step, the amount rules, a required
// item blocking Pass and not Fail, a passed step locking its amounts. Makes its own item and deactivates it at the end.
require __DIR__ . '/bootstrap.php';

echo "\n=== The master\n";
$r = call('POST', '/recruitment-cost', ['nama' => "E2E biaya $run", 'tipe' => 'kandidat', 'is_wajib' => true, 'input_proses' => 'psychotest']); $kode = $r['json']['data']['kode'] ?? '';
check('create: the code is generated (RCO...)', $r['code'] === 200 && str_starts_with($kode, 'RCO'), $r);
$r = call('POST', '/recruitment-cost', ['nama' => "E2E biaya $run", 'tipe' => 'kandidat', 'input_proses' => 'psychotest']); check('a duplicate name -> 400', $r['code'] === 400, $r);
$r = call('POST', '/recruitment-cost', ['nama' => "E2E lain $run", 'tipe' => 'x', 'input_proses' => 'mcu']); check('a bad type -> 400', $r['code'] === 400, $r);

echo "\n=== On the step\n";
$cand = pick('Cost', ['psychotest']);
$p = call('GET', "/candidates/$cand/process")['json']['data'] ?? [];
$row = array_values(array_filter($p['costs'] ?? [], fn($c) => $c['kode'] === $kode))[0] ?? [];
check('the item shows on its step, empty and required', ($row['tahapan'] ?? '') === 'psychotest' && $row['jumlah'] === null && $row['is_wajib'] === true, ['code' => 0, 'raw' => json_encode($p['costs'] ?? [])]);
$r = call('PUT', "/candidates/$cand/costs/$kode", ['jumlah' => 0]); check('amount 0 -> 400', $r['code'] === 400, $r);
$r = call('POST', "/candidates/$cand/steps/psychotest/result", ['hasil' => 'passed']);
check('Pass without the required amount -> 422 recruitment_cost', $r['code'] === 422 && in_array('recruitment_cost', $r['json']['data']['missing'] ?? [], true), $r);
$r = call('PUT', "/candidates/$cand/costs/$kode", ['jumlah' => 250000]); check('save the amount', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$cand/steps/psychotest/result", ['hasil' => 'passed']);
check('the cost is no longer missing', !in_array('recruitment_cost', $r['json']['data']['missing'] ?? [], true), $r);
$r = call('DELETE', "/recruitment-cost/$kode"); check('deleting an item in use -> 409', $r['code'] === 409, $r);
$r = call('DELETE', "/candidates/$cand/costs/$kode"); check('clear the amount', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$cand/steps/psychotest/result", ['hasil' => 'failed', 'catatan' => 'E2E']); check('Fail is not blocked', $r['code'] === 200, $r);
$r = call('PUT', "/candidates/$cand/costs/$kode", ['jumlah' => 1000]); check('a candidate out of process -> 409', $r['code'] === 409, $r);

call('PUT', "/recruitment-cost/$kode", ['aktif' => false]);
echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
