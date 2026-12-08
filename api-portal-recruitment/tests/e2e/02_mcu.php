<?php
// MCU: unfit, second opinions, corrections, and the reopen rules.
// Usage: php tests/e2e/02_mcu.php <login.json>
require __DIR__ . '/bootstrap.php';

// ===== MCU end to end: schedule, results, second opinion, correction, and the reopen rules =====
$pdf = file_of("$dir/cv.pdf", 'application/pdf');
$alasan = call('GET', '/alasan/dropdown')['json']['data'][0]['kode'] ?? '';
$release = ['kode_alasan' => $alasan, 'blacklist' => false, 'nama_jabatan_ptk' => 'Staff', 'nama_organisasi_ptk' => 'IT'];
$at = fn($rel) => date('Y-m-d H:i:s', strtotime($rel));
$mcu = ['tanggal' => $at('+2 days 09:00'), 'kode_lab' => 'LAB002', 'alamat' => 'Jl. Sehat 1'];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Eko (started first, for his 20-second test deadline): technical test + MCU\n";
$eko = pick('Eko', ['technical_test', 'mcu']);
$r = call('POST', "/candidates/$eko/technical-tests", ['deskripsi' => 'Sim', 'deadline' => date('Y-m-d H:i:s', time() + 20), 'nik_assessor' => $fx['hr']], true, true);
check('HR assigns Eko a test due in 20 seconds', $r['code'] === 200, $r);
$ekoTest = $r['json']['data']['id'] ?? 0; $ekoDeadline = strtotime($r['json']['data']['deadline'] ?? 'now');
$r = call('POST', "/candidates/$eko/mcus", $mcu); check('HR schedules his MCU in parallel', $r['code'] === 200, $r);
$ekoMcu = $r['json']['data']['id'] ?? 0;
$r = call('POST', "/mcus/$ekoMcu/result", ['hasil' => 'fit']); check('MCU result fit', $r['code'] === 200, $r);
$s = state($eko); check('mcu passed, technical_test in_progress, still in_process', $s['rek'] === 'in_process' && $s['steps']['mcu'] === 'passed' && $s['steps']['technical_test'] === 'in_progress');
$r = call('POST', "/mcus/$ekoMcu/second-opinion", $mcu); check('second opinion on a fit MCU -> 409', $r['code'] === 409, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Dewi: interview + MCU; unfit, second opinion, cancel it, another, fit, corrections\n";
$hadi = pick('Hadi', ['interview']);
$r = call('POST', "/candidates/$hadi/mcus", $mcu); check('MCU for a candidate without mcu in the process -> 409', $r['code'] === 409, $r);
$dewi = pick('Dewi', ['interview', 'mcu']);
passInterview($dewi);
$s = state($dewi); check('interview passed, mcu not_started', $s['steps'] === ['interview' => 'passed', 'mcu' => 'not_started', 'onboarding' => 'not_started']);

$r = call('POST', "/candidates/$dewi/mcus", ['tanggal' => $mcu['tanggal']]); check('schedule without kode_lab -> 400', $r['code'] === 400 && isset($r['json']['data']['kode_lab']), $r);
$r = call('POST', "/candidates/$dewi/mcus", [...$mcu, 'tanggal' => '2026-13-40']); check('bad tanggal -> 400', $r['code'] === 400, $r);
$r = call('POST', "/candidates/$dewi/mcus", $mcu);
check('HR schedules the MCU', $r['code'] === 200 && ($r['json']['data']['hasil'] ?? '') === 'scheduled' && ($r['json']['data']['has_report'] ?? true) === false, $r);
$m1 = $r['json']['data']['id'] ?? 0;
$r = call('POST', "/candidates/$dewi/mcus", $mcu); check('second MCU while one is scheduled -> 409', $r['code'] === 409, $r);
$r = call('PATCH', "/mcus/$m1", ['tanggal' => $at('+3 days 08:00'), 'kode_lab' => 'LAB003']); check('HR reschedules it to another lab', $r['code'] === 200 && ($r['json']['data']['lab']['kode'] ?? '') === 'LAB003', $r);
$s = state($dewi); check('mcu in_progress', $s['steps']['mcu'] === 'in_progress');

$token = portalLogin($dewi);
call('PUT', "/portal/detail", ['jenis_kelamin' => 'P', 'alamat_saat_ini' => 'Jl. Sim'], $token);
$r = call('POST', "/portal/submit", null, $token); check('the application form is not in her process -> 409', $r['code'] === 409, $r);
$r = call('GET', "/portal/mcus", null, $token);
$row = $r['json']['data'][0] ?? [];
check('Dewi sees the schedule on the portal', $r['code'] === 200 && ($row['id'] ?? 0) === $m1 && ($row['status'] ?? '') === 'scheduled' && ($row['lab']['kode'] ?? '') === 'LAB003' && !empty($row['lab']['alamat']), $r);
check('portal hides hasil, catatan and the report', $row && !array_intersect(array_keys($row), ['hasil', 'catatan', 'report_url', 'has_report']), $r);

$r = call('POST', "/mcus/$m1/result", ['hasil' => 'fit_with_note'], true, true); check('fit_with_note without catatan -> 400', $r['code'] === 400 && isset($r['json']['data']['catatan']), $r);
$r = call('POST', "/mcus/$m1/result", ['hasil' => 'passed'], true, true); check('unknown hasil -> 400', $r['code'] === 400, $r);
$r = call('POST', "/mcus/$m1/result", ['hasil' => 'unfit', 'report' => file_of("$dir/cv.txt", 'text/plain')], true, true); check('report that is not a PDF -> 400', $r['code'] === 400, $r);
$r = call('POST', "/mcus/$m1/result", ['hasil' => 'unfit', 'catatan' => 'Hipertensi', 'report' => $pdf], true, true);
check('clinic says unfit, with a PDF report', $r['code'] === 200 && ($r['json']['data']['hasil'] ?? '') === 'unfit' && ($r['json']['data']['has_report'] ?? false) === true && !empty($r['json']['data']['recorded_at']), $r);
check('response hides report_url', !array_key_exists('report_url', $r['json']['data'] ?? ['report_url' => 1]), $r);
$s = state($dewi); check('unfit -> mcu failed, candidate failed', $s['rek'] === 'failed' && $s['steps']['mcu'] === 'failed');

$r = call('PATCH', "/mcus/$m1", ['kode_lab' => 'LAB004']); check('edit a recorded MCU -> 409', $r['code'] === 409, $r);
$r = call('POST', "/mcus/$m1/cancel"); check('cancel a recorded MCU -> 409', $r['code'] === 409, $r);
$r = call('POST', "/mcus/$m1/result", ['hasil' => 'fit'], true, true); check('record a result again (POST) -> 409', $r['code'] === 409, $r);
$r = call('GET', "/mcus/$m1/report"); check('HR downloads the report (PDF)', $r['code'] === 200 && str_starts_with($r['raw'], '%PDF'), $r);
$r = call('GET', "/mcus/$m1/report", null, false); check('report download without token -> 401', $r['code'] === 401, $r);

$r = call('POST', "/mcus/$m1/second-opinion", ['kode_lab' => 'LAB005']); check('second opinion without tanggal -> 400', $r['code'] === 400, $r);
$r = call('POST', "/mcus/$m1/second-opinion", [...$mcu, 'kode_lab' => 'LAB005']);
check('HR asks for a second opinion', $r['code'] === 200 && ($r['json']['data']['id_mcu_sebelumnya'] ?? 0) === $m1 && ($r['json']['data']['hasil'] ?? '') === 'scheduled', $r);
$m2 = $r['json']['data']['id'] ?? 0;
$s = state($dewi); check('candidate back to in_process, mcu in_progress', $s['rek'] === 'in_process' && $s['steps']['mcu'] === 'in_progress');
$r = call('POST', "/mcus/$m1/second-opinion", $mcu); check('second opinion on the old MCU (not the latest) -> 409', $r['code'] === 409, $r);
$r = call('PATCH', "/mcus/$m1/result", ['hasil' => 'fit']); check('correct the old MCU (not the latest) -> 409', $r['code'] === 409, $r);
$r = call('PATCH', "/mcus/$m2/result", ['hasil' => 'fit']); check('correct an MCU with no result yet -> 409', $r['code'] === 409, $r);

$r = call('POST', "/mcus/$m2/cancel"); check('HR cancels the second opinion', $r['code'] === 200 && ($r['json']['data']['hasil'] ?? '') === 'cancelled', $r);
$s = state($dewi); check('the first unfit stands again -> failed', $s['rek'] === 'failed' && $s['steps']['mcu'] === 'failed');

$r = call('POST', "/mcus/$m1/second-opinion", [...$mcu, 'kode_lab' => 'LAB006']); check('HR asks for another second opinion on the first MCU', $r['code'] === 200, $r);
$m3 = $r['json']['data']['id'] ?? 0;
$s = state($dewi); check('in_process again', $s['rek'] === 'in_process');
$r = call('POST', "/mcus/$m3/result", ['hasil' => 'fit']); check('second clinic says fit', $r['code'] === 200, $r);
$s = state($dewi); check('stage 1 passed -> in_process, waiting at onboarding', $s['rek'] === 'in_process' && $s['tahap'] === 'onboarding' && $s['steps']['mcu'] === 'passed');
$r = call('POST', "/candidates/$dewi/release", $release); check('release a candidate who passed the interview -> 409', $r['code'] === 409, $r);

$r = call('PATCH', "/mcus/$m3/result", ['hasil' => 'fit_with_note', 'catatan' => 'Kacamata minus']);
check('correction fit -> fit_with_note', $r['code'] === 200 && ($r['json']['data']['catatan'] ?? '') === 'Kacamata minus', $r);
$s = state($dewi); check('still in_process at onboarding', $s['rek'] === 'in_process' && $s['tahap'] === 'onboarding');
$r = call('POST', "/mcus/$m3/result", ['_method' => 'PATCH', 'hasil' => 'unfit', 'catatan' => 'Revisi klinik', 'report' => $pdf], true, true);
check('multipart correction -> unfit with a report', $r['code'] === 200 && ($r['json']['data']['hasil'] ?? '') === 'unfit' && ($r['json']['data']['has_report'] ?? false) === true, $r);
$s = state($dewi); check('in_process -> failed', $s['rek'] === 'failed');
$r = call('PATCH', "/mcus/$m3/result", ['hasil' => 'fit']);
check('correction unfit -> fit keeps the report, clears catatan', $r['code'] === 200 && ($r['json']['data']['has_report'] ?? false) === true && array_key_exists('catatan', $r['json']['data'] ?? []) && $r['json']['data']['catatan'] === null, $r);
$s = state($dewi); check('failed -> in_process again (reopened by the correction)', $s['rek'] === 'in_process' && $s['tahap'] === 'onboarding');

$r = call('GET', "/candidates/$dewi/mcus");
check('HR list: 3 MCUs, newest first', $r['code'] === 200 && array_column($r['json']['data'] ?? [], 'id') === [$m3, $m2, $m1], $r);
$r = call('GET', "/portal/mcus", null, $token);
check('portal list shows done / cancelled / done', array_column($r['json']['data'] ?? [], 'status') === ['done', 'cancelled', 'done'], $r);
$r = call('GET', "/candidates/$dewi"); check('candidate show includes mcus', count($r['json']['data']['mcus'] ?? []) === 3, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Fajar: MCU only, unfit, released, then no second opinion\n";
$fajar = pick('Fajar', ['mcu']);
$r = call('POST', "/candidates/$fajar/mcus", [...$mcu, 'tanggal' => $at('-1 day 09:00')]); check('HR enters an MCU that already took place (past tanggal)', $r['code'] === 200, $r);
$f1 = $r['json']['data']['id'] ?? 0;
$r = call('POST', "/mcus/$f1/result", ['hasil' => 'unfit']); check('result unfit', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$fajar/release", $release); check('HR releases the failed candidate to the talent pool', $r['code'] === 200, $r);
$s = state($fajar); check('released / failed', $s['status'] === 'released' && $s['rek'] === 'failed');
$r = call('POST', "/mcus/$f1/second-opinion", $mcu); check('second opinion after release -> 409', $r['code'] === 409, $r);
$r = call('PATCH', "/mcus/$f1/result", ['hasil' => 'fit']); check('correction after release -> 409', $r['code'] === 409, $r);
$s = state($fajar); check('still released / failed', $s['rek'] === 'failed');

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Gita: MCU, withdraws\n";
$gita = pick('Gita', ['mcu']);
$r = call('POST', "/candidates/$gita/mcus", $mcu); $g1 = $r['json']['data']['id'] ?? 0; check('HR schedules her MCU', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$gita/withdraw", ['kode_alasan' => $alasan]); check('Gita withdraws', $r['code'] === 200, $r);
$r = call('POST', "/mcus/$g1/result", ['hasil' => 'fit']); check('record a result for a withdrawn candidate -> 409', $r['code'] === 409, $r);
$r = call('POST', "/mcus/$g1/cancel"); check('HR can still cancel her scheduled MCU', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$gita/mcus", $mcu); check('new MCU for a withdrawn candidate -> 409', $r['code'] === 409, $r);
$s = state($gita); check('withdrawn, mcu not_started', $s['rek'] === 'withdrawn' && $s['steps']['mcu'] === 'not_started');

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Eko: his technical test fails, then the MCU cannot reopen him\n";
while (time() <= $ekoDeadline) { echo "        (waiting for the test deadline)\n"; sleep(3); }
$r = call('POST', "/technical-tests/$ekoTest/assess", ['hasil' => 'failed']); check('assessor fails the unsubmitted test', $r['code'] === 200, $r);
$s = state($eko); check('technical_test failed -> candidate failed', $s['rek'] === 'failed' && $s['steps']['technical_test'] === 'failed');
$r = call('PATCH', "/mcus/$ekoMcu/result", ['hasil' => 'fit_with_note', 'catatan' => 'x']); check('MCU correction while another step failed -> 409', $r['code'] === 409, $r);
$s = state($eko); check('still failed, mcu still passed', $s['rek'] === 'failed' && $s['steps']['mcu'] === 'passed');

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
