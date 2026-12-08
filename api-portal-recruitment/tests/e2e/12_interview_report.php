<?php
// The written part of an interviewer's report (brief "Interview Report" items 6 to 9): kesimpulan_penilaian,
// informasi_tambahan, remarks, catatan_tambahan, only once the interview is done. Needs the migration that adds them.
// Usage: php tests/e2e/12_interview_report.php <login.json>
require __DIR__ . '/bootstrap.php';

$items = fn($r) => $r['json']['data'] ?? [];
$fields = ['kesimpulan_penilaian', 'informasi_tambahan', 'remarks', 'catatan_tambahan'];
$report = ['kesimpulan_penilaian' => 'Memenuhi sebagian besar kompetensi', 'informasi_tambahan' => 'Bersedia ditempatkan di site', 'remarks' => 'Komunikasi baik', 'catatan_tambahan' => 'Perlu cek referensi'];

$rani = pick('Rani', ['interview']);
$r = call('PATCH', "/candidates/$rani", ['status' => 'waiting_user_review']); check('the CV goes to the user', $r['code'] === 200, $r);
$r = call('POST', '/interviews', ['kode_candidate' => $rani, 'waktu_mulai' => date('Y-m-d H:i:s', strtotime('+1 hour')), 'lokasi' => 'Ruang A']); $iv = $r['json']['data']['id'] ?? 0;
check('HR schedules the interview', $r['code'] === 200, $r);

echo "\n=== Before the interview is done\n";
$r = call('POST', "/interviews/$iv/interviewers", ['nik' => $fx['user'], 'peran' => 'user', 'remarks' => 'terlalu dini']); check('adding an interviewer with a written report -> 409', $r['code'] === 409, $r);
$r = call('POST', "/interviews/$iv/interviewers", ['nik' => $fx['hr'], 'peran' => 'hr']); check('HR adds themselves as interviewer without a report', $r['code'] === 200, $r);
$r = call('PATCH', "/interviews/$iv/interviewers/{$fx['hr']}", ['kesimpulan_penilaian' => 'Baik']); check('the written report before the interview is done -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'done'), $r);
$r = call('PATCH', "/interviews/$iv/interviewers/{$fx['hr']}", ['rekomendasi' => 'pertimbangkan']); check('the decision (rekomendasi) is not held back: still allowed', $r['code'] === 200, $r);
$r = call('PATCH', "/interviews/$iv/interviewers/{$fx['hr']}", ['remarks' => '']); check('an empty text is not a write -> 200', $r['code'] === 200, $r);

echo "\n=== After the interview is done\n";
$r = call('PATCH', "/interviews/$iv", ['status' => 'done']); check('the interview is marked done', $r['code'] === 200, $r);
$r = call('PATCH', "/interviews/$iv/interviewers/{$fx['hr']}", $report); $d = $items($r);
check('the four texts are saved', $r['code'] === 200 && array_intersect_key($d, array_flip($fields)) === $report, $r);
$r = call('PATCH', "/interviews/$iv/interviewers/{$fx['hr']}", ['kesimpulan_penilaian' => str_repeat('x', 5001)]); check('more than 5000 characters -> 400', $r['code'] === 400 && isset($r['json']['data']['kesimpulan_penilaian']), $r);
$r = call('GET', "/interviews/$iv/interviewers/{$fx['hr']}"); check('GET one interviewer shows them', array_intersect_key($items($r), array_flip($fields)) === $report, $r);
$r = call('GET', "/interviews/$iv/interviewers"); check('GET the list shows them', ($items($r)[0]['remarks'] ?? '') === 'Komunikasi baik', $r);
$r = call('GET', "/interviews/$iv/result"); $row = $items($r)['rekomendasi'][0] ?? [];
check('the result shows each interviewer with decision and the four texts', ($row['rekomendasi'] ?? '') === 'pertimbangkan' && array_intersect_key($row, array_flip($fields)) === $report, $r);
$r = call('PATCH', "/interviews/$iv/interviewers/{$fx['hr']}", ['remarks' => null]); check('a text can be cleared', $r['code'] === 200 && array_key_exists('remarks', $items($r)) && $items($r)['remarks'] === null && ($items($r)['kesimpulan_penilaian'] ?? '') === $report['kesimpulan_penilaian'], $r);
$r = call('POST', "/interviews/$iv/interviewers", ['nik' => $fx['user'], 'peran' => 'user', 'remarks' => 'Cocok untuk tim', 'rekomendasi' => 'lanjut']); check('another interviewer can be added with a report now', $r['code'] === 200 && ($r['json']['data']['remarks'] ?? '') === 'Cocok untuk tim', $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
