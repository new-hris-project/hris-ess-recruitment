<?php
// PTK cancel and close (spec 2026-11-05-ptk-cancel-and-close-design.md): the recruiter's cancel with its reason and candidate check,
// Post only by the recruiter and from the join date, no NIK, a posted onboarding closing the PTK and failing its other candidates, a failed one opening it again.
require __DIR__ . '/bootstrap.php';

$t = e2eTr();
$reason = e2eAlasan("E2E$run", "E2E cancel $run");
$other = '2099200002';

echo "\n=== Cancel\n";
$first = pick('Cancel', ['screening']);
$ptk = e2eRows("SELECT kode_talent_request k FROM $t.trn_candidate WHERE kode = ?", [$first])[0]['k'] ?? '';
$r = call('POST', "/talent-requests/$ptk/cancel", []); check('no reason -> 400', $r['code'] === 400, $r);
$r = call('POST', "/talent-requests/$ptk/cancel", ['kode_alasan' => $reason]);
check('a candidate in process -> 409 with the candidates', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'candidates_in_process' && array_column($r['json']['data']['candidates'] ?? [], 'kode') === [$first], $r);
call('PUT', "/talent-requests/$ptk/recruiter", ['nik_recruiter' => $other]);
$r = call('POST', "/talent-requests/$ptk/cancel", ['kode_alasan' => $reason]); check('not the recruiter -> 403', $r['code'] === 403, $r);
call('PUT', "/talent-requests/$ptk/recruiter", ['nik_recruiter' => $fx['hr']]);
e2eRun("UPDATE $t.trn_candidate SET status_rekrutmen = 'failed' WHERE kode = ?", [$first]);
$r = call('POST', "/talent-requests/$ptk/cancel", ['kode_alasan' => $reason, 'catatan' => 'E2E']); $d = $r['json']['data'] ?? [];
check('the recruiter cancels: cancelled, with the reason', $r['code'] === 200 && ($d['status'] ?? '') === 'cancelled' && ($d['cancellation']['alasan']['kode'] ?? '') === $reason && ($d['cancellation']['catatan'] ?? '') === 'E2E', $r);
$r = call('POST', "/talent-requests/$ptk/cancel", ['kode_alasan' => $reason]); check('cancelling again -> 409', $r['code'] === 409, $r);

echo "\n=== Close\n";
$accepted = pick('Accepted', ['screening']);
$ptk2 = e2eRows("SELECT kode_talent_request k FROM $t.trn_candidate WHERE kode = ?", [$accepted])[0]['k'] ?? '';
$rest = pick('Rest', ['screening'], ['kode_talent_request' => $ptk2]);
// the screening itself is suite 31's: passed directly here so the onboarding opens
e2eRun("UPDATE $t.trn_candidate_step SET hasil = 'passed', diputuskan_at = NOW() WHERE kode_candidate = ? AND tahapan = 'screening'", [$accepted]);
$r = call('POST', "/candidates/$accepted/onboarding", []); $ob = $r['json']['data']['id'] ?? 0;
call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => date('Y-m-d', strtotime('+1 day')), 'kode_tipe_karyawan' => 'PMN']);
call('PUT', "/talent-requests/$ptk2/recruiter", ['nik_recruiter' => $other]);
$r = call('POST', "/onboardings/$ob/post"); check('Post by someone else -> 403', $r['code'] === 403, $r);
call('PUT', "/talent-requests/$ptk2/recruiter", ['nik_recruiter' => $fx['hr']]);
$r = call('POST', "/onboardings/$ob/post", ['tanggal_bergabung' => date('Y-m-d', strtotime('-1 day'))]); check('Post with a join date before today -> 400', $r['code'] === 400 && isset($r['json']['data']['tanggal_bergabung']), $r);
$r = call('POST', "/onboardings/$ob/post", ['nik_manual' => '9600000001']); check('a typed NIK -> 400 (HRIS gives it)', $r['code'] === 400 && isset($r['json']['data']['nik_manual']), $r);
$r = call('POST', "/onboardings/$ob/post"); check('Post before the join date (tomorrow) -> 409 join_date_not_reached', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'join_date_not_reached', $r);
$r = call('GET', "/onboardings/$ob"); check('can_accept is false before the join date', ($r['json']['data']['can_accept'] ?? null) === false && in_array('join_date_not_reached', $r['json']['data']['accept_blockers'] ?? [], true), $r);
call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => date('Y-m-d')]);
$r = call('GET', "/onboardings/$ob"); check('can_accept is true on the join date', ($r['json']['data']['can_accept'] ?? null) === true, $r);
$r = call('POST', "/onboardings/$ob/post"); check('Post by the recruiter on the join date', $r['code'] === 200 && ($r['json']['data']['nik'] ?? null) === null, $r);
$r = call('GET', "/talent-requests/$ptk2"); check('Accept does not close the PTK (2026-11-21)', ($r['json']['data']['status'] ?? '') !== 'closed' && empty($r['json']['data']['closed_at']), $r);
$r = call('POST', '/onboardings/pkwtt', ['onboarding_ids' => [$ob]]); check('the bulk PKWTT closes the PTK (its HRIS step may fail here)', ($r['json']['data']['rows'][0]['steps']['ptk'] ?? '') === 'done', $r);
$r = call('GET', "/talent-requests/$ptk2"); check('the PTK is closed', ($r['json']['data']['status'] ?? '') === 'closed' && !empty($r['json']['data']['closed_at']), $r);
check('the other candidate failed', (e2eRows("SELECT status_rekrutmen s FROM $t.trn_candidate WHERE kode = ?", [$rest])[0]['s'] ?? '') === 'failed');
$r = call('POST', "/talent-requests/$ptk2/cancel", ['kode_alasan' => $reason]); check('a closed PTK cannot be cancelled -> 409', $r['code'] === 409, $r);

echo "\n=== Onboarding failed\n";
$r = call('POST', "/onboardings/$ob/reject", ['kode_alasan' => $reason]); check('the posted onboarding fails', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'failed', $r);
$r = call('GET', "/talent-requests/$ptk2"); check('the PTK is open again', ($r['json']['data']['closed_at'] ?? 'x') === null && ($r['json']['data']['aktif'] ?? false) === true && ($r['json']['data']['status'] ?? '') !== 'closed', $r);
check('the candidate failed by the close stays failed', (e2eRows("SELECT status_rekrutmen s FROM $t.trn_candidate WHERE kode = ?", [$rest])[0]['s'] ?? '') === 'failed');

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
