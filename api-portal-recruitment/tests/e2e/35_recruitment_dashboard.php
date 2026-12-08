<?php
// Recruitment dashboard and SLA (spec 2026-11-06-recruitment-dashboard-design.md): the response shape, the filters and the SLA setting.
// The numbers themselves depend on the shared data; only their shape and simple bounds are checked. Needs 2026_11_06_000001.
require __DIR__ . '/bootstrap.php';

echo "\n=== Dashboard\n";
$r = call('GET', '/recruitment-dashboard');
$d = $r['json']['data'] ?? [];
check('the four groups', $r['code'] === 200 && isset($d['productivity'], $d['quality'], $d['cost'], $d['lead_time']), $r);
$p = $d['productivity'] ?? [];
check('staff + non staff = total', ($p['active_ptk']['staff'] ?? -1) + ($p['active_ptk']['non_staff'] ?? -1) === ($p['active_ptk']['total'] ?? -2), $r);
check('trend: 12 months', count($d['trend'] ?? []) === 12 && ($d['trend'][0]['bulan'] ?? 0) === 1, $r);
check('fulfillment is null or 0..100', ($p['fulfillment_rate'] ?? null) === null || ($p['fulfillment_rate'] >= 0 && $p['fulfillment_rate'] <= 100), $r);
$r = call('GET', '/recruitment-dashboard?tahun=' . date('Y') . '&bulan=1&department=NOPE');
check('an unknown department counts nothing', $r['code'] === 200 && ($r['json']['data']['productivity']['active_ptk']['total'] ?? -1) === 0 && ($r['json']['data']['cost']['alat_kerja'] ?? -1) == 0, $r);
$r = call('GET', '/recruitment-dashboard?bulan=13'); check('bulan 13 -> 400', $r['code'] === 400, $r);
$r = call('GET', '/recruitment-dashboard/options');
check('options: this year and the departments', $r['code'] === 200 && in_array((int) date('Y'), $r['json']['data']['tahun'] ?? [], true) && is_array($r['json']['data']['departments'] ?? null), $r);

echo "\n=== Insight tabs\n";
$r = call('GET', '/recruitment-dashboard/action'); $a = $r['json']['data'] ?? [];
check('action: PTK summary, rows and stuck candidates', $r['code'] === 200 && isset($a['ptk']['summary']['overdue'], $a['stuck']['rows']) && ($a['stuck_days'] ?? 0) === 7, $r);
$r = call('GET', '/recruitment-dashboard/process');
check('process: the template steps in order', $r['code'] === 200 && array_column($r['json']['data']['steps'] ?? [], 'tahapan')[0] === 'screening', $r);
$r = call('GET', '/recruitment-dashboard/recruiters'); check('recruiters: a list', $r['code'] === 200 && is_array($r['json']['data'] ?? null), $r);
$r = call('GET', '/recruitment-dashboard/demand');
check('demand: by department, location, cost', $r['code'] === 200 && isset($r['json']['data']['by_department'], $r['json']['data']['cost_by_item']), $r);
$r = call('GET', '/recruitment-dashboard/nope'); check('an unknown tab -> 404', $r['code'] === 404, $r);

echo "\n=== SLA\n";
$r = call('GET', '/recruitment-sla?search=OF01&per_page=100'); $row = $r['json']['data'][0] ?? [];
check('OF locations are seeded with 29 days', $r['code'] === 200 && str_starts_with($row['lokasi'] ?? '', 'OF') && ($row['lead_time_ptk'] ?? 0) === 29, $r);
$id = $row['id'] ?? 0;
$r = call('PUT', "/recruitment-sla/$id", ['lead_time_ptk' => 0]); check('0 days -> 400', $r['code'] === 400, $r);
$r = call('PUT', "/recruitment-sla/$id", ['lead_time_ptk' => 30]); check('change the lead time', $r['code'] === 200 && ($r['json']['data']['lead_time_ptk'] ?? 0) === 30, $r);
call('PUT', "/recruitment-sla/$id", ['lead_time_ptk' => 29]);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
