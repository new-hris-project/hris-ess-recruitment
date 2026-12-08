<?php
// Steps, interview and technical test: Rina passes everything, Budi fails a test he never answers, Sari withdraws.
// Usage: php tests/e2e/01_steps_technical_test.php <login.json>
require __DIR__ . '/bootstrap.php';

$zip = "$dir/answer.zip";
$za = new ZipArchive(); $za->open($zip, ZipArchive::CREATE | ZipArchive::OVERWRITE); $za->addFromString('main.py', "print('hello')\n"); $za->close();
$zip2 = "$dir/answer2.zip";
$za = new ZipArchive(); $za->open($zip2, ZipArchive::CREATE | ZipArchive::OVERWRITE); $za->addFromString('main.py', "print('v2')\n"); $za->close();

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Rina: interview, then technical test, passes everything\n";
$r = call('POST', '/candidates', ['kode_applied_candidate' => 'ACAND0', 'tahapan' => ['interview']]); check('pick with tahapan -> 400 (the steps come from the template)', $r['code'] === 400 && isset($r['json']['data']['tahapan']), $r);
$rina = pick('Rina', ['interview', 'technical_test'], [], ['interview' => ['application_form']]);
$s = state($rina); check('starts in_process, every step not_started (onboarding last)', $s['rek'] === 'in_process' && $s['steps'] === ['interview' => 'not_started', 'technical_test' => 'not_started', 'onboarding' => 'not_started']);

$token = portalLogin($rina);
$r = call('PUT', "/portal/detail", ['jenis_kelamin' => 'P', 'alamat_saat_ini' => 'Jl. Sim', 'alamat_ktp_sama' => true], $token); check('Rina fills in her detail on the portal', $r['code'] === 200, $r);
$r = call('POST', "/portal/submit", null, $token); check('Rina submits the application form', $r['code'] === 200, $r);
$af = array_values(array_filter(call('GET', "/candidates/$rina/forms")['json']['data'] ?? [], fn($f) => $f['jenis_form'] === 'application_form'))[0] ?? [];
$r = call('POST', "/candidates/$rina/forms/application_form/review", ['keputusan' => 'confirmed', 'submitted_at' => $af['submitted_at'] ?? '']); check('HR confirms it', $r['code'] === 200, $r);

$alasan = call('GET', '/alasan/dropdown')['json']['data'][0]['kode'] ?? '';
$release = ['kode_alasan' => $alasan, 'blacklist' => false, 'nama_jabatan_ptk' => 'Staff', 'nama_organisasi_ptk' => 'IT'];
$r = call('POST', "/candidates/$rina/release", $release); check('release before the interview -> 409', $r['code'] === 409, $r);

$iv = passInterview($rina);
$s = state($rina); check('confirmed_by_user, still in_process, interview passed', $s['status'] === 'confirmed_by_user' && $s['rek'] === 'in_process' && $s['steps']['interview'] === 'passed');
$r = call('POST', "/candidates/$rina/release", $release); check('release after passing the interview -> 409', $r['code'] === 409, $r);

$test = ['deskripsi' => 'Build a small REST API and zip the source.', 'deadline' => date('Y-m-d H:i:s', strtotime('+3 days')), 'nik_assessor' => $fx['hr']];
$r = call('POST', "/candidates/$rina/technical-tests", [...$test, 'deadline' => date('Y-m-d H:i:s', strtotime('-1 hour'))], true, true); check('deadline in the past -> 400', $r['code'] === 400, $r);
$r = call('POST', "/candidates/$rina/technical-tests", [...$test, 'brief' => file_of("$dir/cv.txt", 'text/plain')], true, true); check('brief that is not PDF/ZIP -> 400', $r['code'] === 400, $r);
$r = call('POST', "/candidates/$rina/technical-tests", [...$test, 'brief' => file_of("$dir/cv.pdf", 'application/pdf')], true, true);
check('HR assigns the technical test with a PDF brief', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'assigned' && ($r['json']['data']['has_brief'] ?? false) === true, $r);
check('response hides brief_url', !array_key_exists('brief_url', $r['json']['data'] ?? ['brief_url' => 1]), $r);
$tt = $r['json']['data']['id'] ?? 0;
$r = call('POST', "/candidates/$rina/technical-tests", $test, true, true); check('second test while one is open -> 409', $r['code'] === 409, $r);
$s = state($rina); check('technical_test in_progress', $s['steps']['technical_test'] === 'in_progress');

$r = call('GET', "/portal/technical-tests", null, $token);
check('Rina sees her test on the portal, without skor/catatan', $r['code'] === 200 && ($r['json']['data'][0]['id'] ?? 0) === $tt && !array_key_exists('skor', $r['json']['data'][0] ?? ['skor' => 1]), $r);
$r = call('GET', "/portal/technical-tests/$tt/brief", null, $token); check('Rina downloads the brief (PDF)', $r['code'] === 200 && str_starts_with($r['raw'], '%PDF'), $r);
$r = call('POST', "/technical-tests/$tt/assess", ['skor' => 80, 'hasil' => 'passed']); check('assess before any upload or deadline -> 409', $r['code'] === 409, $r);
$r = call('POST', "/portal/technical-tests/$tt/answer", ['jawaban' => file_of("$dir/cv.pdf", 'application/pdf')], $token, true); check('answer that is not a ZIP -> 400', $r['code'] === 400, $r);
$r = call('POST', "/portal/technical-tests/$tt/answer", ['jawaban' => file_of($zip, 'application/zip')], $token, true);
check('Rina uploads answer.zip (form already submitted)', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'submitted' && !empty($r['json']['data']['submitted_at']), $r);
$r = call('POST', "/portal/technical-tests/$tt/answer", ['jawaban' => file_of($zip2, 'application/zip')], $token, true); check('Rina replaces it with answer2.zip', $r['code'] === 200, $r);
$r = call('GET', "/technical-tests/$tt/answer"); check('HR downloads the latest ZIP', $r['code'] === 200 && str_starts_with($r['raw'], 'PK') && str_contains($r['raw'], 'main.py'), $r);
$r = call('GET', "/technical-tests/$tt/answer", null, false); check('answer download without token -> 401', $r['code'] === 401, $r);

$r = call('POST', "/technical-tests/$tt/assess", ['hasil' => 'passed']); check('assess a submitted test without skor -> 400', $r['code'] === 400, $r);
$r = call('POST', "/technical-tests/$tt/assess", ['skor' => 82, 'hasil' => 'passed', 'catatan' => 'Clean code']);
check('assessor passes it with 82', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'passed', $r);
$s = state($rina); check('stage 1 passed -> still in_process, waiting at onboarding', $s['rek'] === 'in_process' && $s['tahap'] === 'onboarding' && $s['steps']['technical_test'] === 'passed');
$r = call('POST', "/technical-tests/$tt/assess", ['skor' => 10, 'hasil' => 'failed']); check('assess again -> 409', $r['code'] === 409, $r);

$r = call('PUT', "/candidates/$rina/steps", ['tahapan' => ['interview', 'technical_test', 'psychotest']]); check('HR can no longer change the steps (PUT /steps is gone)', in_array($r['code'], [404, 405], true), $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Budi: technical test only, never uploads, fails, released\n";
$budi = pick('Budi', ['technical_test']);
$r = call('POST', '/interviews', ['kode_candidate' => $budi, 'waktu_mulai' => date('Y-m-d H:i:s', strtotime('+1 hour')), 'lokasi' => 'Ruang A']);
check('interview not on his list -> 409', $r['code'] === 409, $r);
$r = call('POST', "/candidates/$budi/technical-tests", [...$test, 'deadline' => date('Y-m-d H:i:s', time() + 20)], true, true);
check('HR assigns a test due in 20 seconds (no brief)', $r['code'] === 200 && ($r['json']['data']['has_brief'] ?? true) === false, $r);
$tt2 = $r['json']['data']['id'] ?? 0;
$deadline2 = strtotime($r['json']['data']['deadline'] ?? 'now');
$r = call('GET', "/technical-tests/$tt2/brief"); check('brief download with no brief -> 404', $r['code'] === 404, $r);
$btoken = portalLogin($budi);
$r = call('POST', "/portal/technical-tests/$tt/answer", ['jawaban' => file_of($zip, 'application/zip')], $btoken, true); check("Budi uploading to Rina's test -> 404", $r['code'] === 404, $r);
echo "        (waiting for the deadline for the deadline)\n";
while (time() <= $deadline2) sleep(1);
$r = call('POST', "/portal/technical-tests/$tt2/answer", ['jawaban' => file_of($zip, 'application/zip')], $btoken, true); check('upload after the deadline -> 409', $r['code'] === 409, $r);
$r = call('POST', "/technical-tests/$tt2/assess", ['skor' => 90, 'hasil' => 'passed']); check('passing a test never submitted -> 409', $r['code'] === 409, $r);
$r = call('POST', "/technical-tests/$tt2/assess", ['hasil' => 'failed', 'catatan' => 'No submission']); check('assessor fails it without a score', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'failed', $r);
$s = state($budi); check('failed step -> failed', $s['rek'] === 'failed');
$r = call('POST', "/candidates/$budi/release", $release); check('HR releases him to the talent pool', $r['code'] === 200 && ($r['json']['data']['candidate']['status'] ?? '') === 'released', $r);
$tpBudi = $r['json']['data']['talent_pool']['id'] ?? '';
$s = state($budi); check('released and still failed', $s['status'] === 'released' && $s['rek'] === 'failed');
$r = call('POST', "/candidates/$budi/release", $release); check('release again -> 409', $r['code'] === 409, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Sari: wrong assessor, withdraws mid-test, released while withdrawn\n";
$sari = pick('Sari', ['interview', 'technical_test']);
$r = call('POST', "/candidates/$sari/technical-tests", [...$test, 'nik_assessor' => $fx['user']], true, true); check('test assessed by someone else (parallel to the interview)', $r['code'] === 200, $r);
$tt3 = $r['json']['data']['id'] ?? 0;
$stoken = portalLogin($sari);
call('POST', "/portal/technical-tests/$tt3/answer", ['jawaban' => file_of($zip, 'application/zip')], $stoken, true);
$r = call('POST', "/technical-tests/$tt3/assess", ['skor' => 70, 'hasil' => 'passed']); check('HR is not the assessor -> 403', $r['code'] === 403, $r);
$r = call('PATCH', "/technical-tests/$tt3", ['deadline' => date('Y-m-d H:i:s', strtotime('+5 days'))]); check('HR extends the deadline', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$sari/withdraw", ['kode_alasan' => $alasan]); check('Sari withdraws', $r['code'] === 200 && ($r['json']['data']['status_rekrutmen'] ?? '') === 'withdrawn', $r);
$r = call('POST', "/portal/technical-tests/$tt3/answer", ['jawaban' => file_of($zip2, 'application/zip')], $stoken, true); check('upload after withdrawing -> 409', $r['code'] === 409, $r);
$r = call('POST', '/interviews', ['kode_candidate' => $sari, 'waktu_mulai' => date('Y-m-d H:i:s', strtotime('+1 hour')), 'lokasi' => 'Ruang A']); check('interview after withdrawing -> 409', $r['code'] === 409, $r);
$r = call('POST', "/candidates/$sari/withdraw", ['kode_alasan' => $alasan]); check('withdraw twice -> 409', $r['code'] === 409, $r);
$r = call('POST', "/technical-tests/$tt3/cancel"); check('HR cancels the open test', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'cancelled', $r);
$r = call('POST', "/candidates/$sari/release", $release); check('release a withdrawn candidate', $r['code'] === 200, $r);
$tpSari = $r['json']['data']['talent_pool']['id'] ?? '';
$s = state($sari); check('released and still withdrawn', $s['status'] === 'released' && $s['rek'] === 'withdrawn');

echo "\n$pass passed, $fail failed. candidates: rina=$rina budi=$budi sari=$sari  tests: $tt $tt2 $tt3  talent pool: $tpBudi $tpSari\n";
exit($fail ? 1 : 0);
