<?php
// trn_candidate.sumber (career_portal for everyone picked from an applicant) and tahap_at (when the candidate entered the
// current tahap, moved forward whenever tahap changes, and not touched when it stays). Needs the migration
// 2026_10_21_000003_add_sumber_and_tahap_at_to_trn_candidate.
// Usage: php tests/e2e/22_candidate_source_and_stage_time.php <login.json>
require __DIR__ . '/bootstrap.php';

echo "\n=== sumber and tahap_at on a new candidate\n";
// tahap = the first unfinished step of the open stage (recruitment templates): screening, then the technical test
$cand = pick('Src', ['screening', 'technical_test']);
$r = call('GET', "/candidates/$cand"); $d = $r['json']['data'] ?? [];
check('detail: sumber = career_portal', ($d['sumber'] ?? '') === 'career_portal', $r);
check('detail: tahap = screening and tahap_at is set', ($d['tahap'] ?? '') === 'screening' && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $d['tahap_at'] ?? '') === 1, $r);
$first = $d['tahap_at'] ?? '';

$r = call('GET', '/candidates?search=Src&per_page=100'); $row = null;
foreach ($r['json']['data'] ?? [] as $x) if ($x['kode'] === $cand) $row = $x;
check('list: the row carries sumber and tahap_at', $row !== null && $row['sumber'] === 'career_portal' && $row['tahap_at'] === $first, $r);

echo "\n=== tahap_at moves when the stage changes, not otherwise\n";
sleep(1);
passScreening($cand);
$d = call('GET', "/candidates/$cand")['json']['data'] ?? [];
check('screening -> technical_test: tahap_at moved forward', ($d['tahap'] ?? '') === 'technical_test' && $d['tahap_at'] > $first, $d);
$second = $d['tahap_at'];
sleep(1);
$r = call('PATCH', "/candidates/$cand", ['status' => 'waiting_user_review']); check('HR sends the CV to the user (the status, not the stage)', $r['code'] === 200, $r);
$d = call('GET', "/candidates/$cand")['json']['data'] ?? [];
check('an update that keeps the stage leaves tahap_at alone', ($d['tahap'] ?? '') === 'technical_test' && $d['tahap_at'] === $second, $d);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
