<?php
// Screening approved by the PTK's users in MSS (spec 2026-11-04-screening-user-approval-design.md): HR's Pass sends the CV to the
// PTK creator and approvers (pending, status unchanged, screening in progress), HR can no longer Pass / Fail it, the internal
// routes MSS uses through ESS (key header, 404 / 400 / 403), approve opens the next step and a second decision is refused, a reject
// without a reason is refused and a reject keeps the candidate at screening (the Rejected tab, `screening_rejected` filter) until HR sends the CV again, a withdraw cancels a pending approval, and a
// template edit dropping screening asks for confirmation first. Start the API with INTERNAL_API_KEY = E2E_INTERNAL_KEY
// (default e2e-internal-key) and ESS_API_URL empty (the MSS pushes are skipped and logged).
require __DIR__ . '/bootstrap.php';

echo "\n=== Ani: Pass sends the CV to the PTK users\n";
$ani = pick('Ani', ['screening', 'interview']);
$r = call('POST', "/candidates/$ani/steps/screening/result", ['hasil' => 'passed']); $p = $r['json']['data'] ?? [];
$review = $p['screening_review'] ?? [];
check('Pass -> 200, a pending approval with the PTK users', $r['code'] === 200 && ($review['status'] ?? '') === 'pending' && count($review['users'] ?? []) >= 1, $r);
check('the PTK creator is the first user (requester)', ($review['users'][0]['peran'] ?? '') === 'requester', $r);
check('screening is in progress and still the tab', ($p['tahap'] ?? '') === 'screening' && ($p['stages'][0]['steps'][0]['progress'] ?? '') === 'in_progress', $r);
check('the candidate status stays reviewed_by_hr (so the joint interview cannot confirm them by itself)', (call('GET', "/candidates/$ani")['json']['data']['status'] ?? '') === 'reviewed_by_hr');
$r = call('POST', "/candidates/$ani/steps/screening/result", ['hasil' => 'passed']); check('Pass again -> 409 waiting_user', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'waiting_user', $r);
$r = call('POST', "/candidates/$ani/steps/screening/result", ['hasil' => 'failed']); check('HR cannot Fail it either -> 409 waiting_user', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'waiting_user', $r);

echo "\n=== The internal routes (what ESS calls for MSS)\n";
$id = $review['id'] ?? 0;
$user = $review['users'][0]['nik'] ?? '';
$other = $review['users'][1]['nik'] ?? null;
$ch = curl_init(BASE . "/internal/screening-reviews?nik=$user"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true]); curl_exec($ch);
check('no key -> 404', curl_getinfo($ch, CURLINFO_HTTP_CODE) === 404);
$r = internalCall('GET', '/internal/screening-reviews'); check('no nik -> 400', $r['code'] === 400, $r);
$r = internalCall('GET', "/internal/screening-reviews?nik=$user"); $ids = array_column($r['json']['data'] ?? [], 'id');
check("the user's pending list has Ani", $r['code'] === 200 && in_array($id, $ids, true) && ($r['json']['counts']['pending'] ?? 0) >= 1, $r);
$r = internalCall('GET', "/internal/screening-reviews/$id?nik=$user");
check('detail: can_decide, the candidate and the CV flag', $r['code'] === 200 && ($r['json']['data']['can_decide'] ?? false) === true && ($r['json']['data']['candidate']['has_cv'] ?? false) === true, $r);
$r = internalCall('GET', "/internal/screening-reviews/$id?nik=1000000001"); check('someone else -> 403', $r['code'] === 403, $r);
$r = internalCall('POST', "/internal/screening-reviews/$id/approve", ['nik' => '1000000001']); check('someone else approving -> 403', $r['code'] === 403, $r);
$r = internalCall('GET', "/internal/screening-reviews/$id/cv?nik=$user"); check('the CV -> 200 (PDF)', $r['code'] === 200, $r);

echo "\n=== Ani: approval 1 approves (not final), then approval 2 approves and the next step opens\n";
$top = topReviewer($review);
$low = null; foreach ($review['users'] ?? [] as $u) if ($u['nik'] !== $top) { $low = $u['nik']; break; }
check('exactly one user is approval 2, labelled', count(array_filter($review['users'] ?? [], fn($u) => $u['level'] === 2)) === 1 && ($review['users'][array_search($top, array_column($review['users'], 'nik'))]['label'] ?? '') === 'Approval 2', $review);
if ($low) {
	$r = internalCall('POST', "/internal/screening-reviews/$id/approve", ['nik' => $low]);
	check('approval 1 approves -> 200 but still pending', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'pending', $r);
	$p = call('GET', "/candidates/$ani/steps")['json']['data'] ?? [];
	check('screening is still open: tahap screening', ($p['tahap'] ?? '') === 'screening', ['code' => 0, 'raw' => json_encode($p)]);
	$r = internalCall('GET', "/internal/screening-reviews/$id?nik=$low");
	check('approval 1 has wait_state decided_by_me and my_diputuskan_at', ($r['json']['data']['wait_state'] ?? '') === 'decided_by_me' && !empty($r['json']['data']['my_diputuskan_at']), $r);
	check('approval 1 sees my_keputusan approved and can no longer decide, but it stays pending',($r['json']['data']['my_keputusan'] ?? '') === 'approved' && ($r['json']['data']['can_decide'] ?? true) === false && ($r['json']['data']['status'] ?? '') === 'pending', $r);
	$r = internalCall('POST', "/internal/screening-reviews/$id/approve", ['nik' => $low]);
	check('approval 1 again -> 409 already_decided_by_you', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'already_decided_by_you', $r);
}
$r = internalCall('POST', "/internal/screening-reviews/$id/approve", ['nik' => $top]);
check('approval 2 approves -> 200 approved', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'approved' && ($r['json']['data']['diputuskan_by'] ?? '') === $top, $r);
$p = call('GET', "/candidates/$ani/steps")['json']['data'] ?? [];
check('screening passed: tahap interview', ($p['tahap'] ?? '') === 'interview' && ($p['current_steps'] ?? []) === ['interview'], ['code' => 0, 'raw' => json_encode($p)]);
$r = internalCall('POST', "/internal/screening-reviews/$id/reject", ['nik' => $low ?? $top, 'alasan' => 'Terlambat memutuskan']);
check('a decision after it ended -> 409 already_decided', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'already_decided', $r);
$h = call('GET', "/candidates/$ani/history")['json']['data'] ?? [];
$approved = array_values(array_filter($h, fn($e) => $e['aksi'] === 'screening_approved_by_user'));
check('timeline: approved by approval 2 (actor user, with the NIK)', ($approved[0]['pelaku']['tipe'] ?? '') === 'user' && ($approved[0]['pelaku']['nik'] ?? '') === $top, ['code' => 0, 'raw' => json_encode($approved)]);
if ($low) check('timeline: approval 1 is on it too', count(array_filter($h, fn($e) => $e['aksi'] === 'screening_level1_approved_by_user')) === 1, ['code' => 0, 'raw' => json_encode($h)]);

echo "\n=== Eka: approval 2 may approve first (auto approve); approval 1 then cannot decide\n";
$eka = pick('Eka', ['screening', 'interview']);
$r = call('POST', "/candidates/$eka/steps/screening/result", ['hasil' => 'passed']); $rv = $r['json']['data']['screening_review'] ?? [];
$id2 = $rv['id'] ?? 0; $top2 = topReviewer($rv);
$r = internalCall('POST', "/internal/screening-reviews/$id2/approve", ['nik' => $top2]);
check('approval 2 approves alone -> approved', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'approved', $r);
$p = call('GET', "/candidates/$eka/steps")['json']['data'] ?? [];
check('Eka is at the interview', ($p['tahap'] ?? '') === 'interview', ['code' => 0, 'raw' => json_encode($p)]);

echo "\n=== Fani: a reject keeps the candidate at screening, in the Rejected tab until HR sends the CV again\n";
$fani = pick('Fani', ['screening', 'interview']);
$r = call('POST', "/candidates/$fani/steps/screening/result", ['hasil' => 'passed']); $rv = $r['json']['data']['screening_review'] ?? [];
$id3 = $rv['id'] ?? 0; $top3 = topReviewer($rv);
$low3 = null; foreach ($rv['users'] ?? [] as $u) if ($u['nik'] !== $top3) { $low3 = $u['nik']; break; }
$rejecter = $low3 ?? $top3;
$r = internalCall('POST', "/internal/screening-reviews/$id3/reject", ['nik' => $rejecter, 'alasan' => 'Tidak sesuai kebutuhan']);
check('reject -> 200 rejected', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'rejected', $r);
$p = call('GET', "/candidates/$fani/steps")['json']['data'] ?? [];
check('the candidate is still in process at screening', ($p['status_rekrutmen'] ?? '') === 'in_process' && ($p['tahap'] ?? '') === 'screening', ['code' => 0, 'raw' => json_encode($p)]);
$r = call('GET', "/candidates?screening_rejected=1&per_page=100"); $rows = array_column($r['json']['data'] ?? [], null, 'kode');
check('screening_rejected=1 lists Fani with the reason, who and when', ($rows[$fani]['screening_rejection']['alasan'] ?? '') === 'Tidak sesuai kebutuhan'
	&& ($rows[$fani]['screening_rejection']['diputuskan_by'] ?? '') === $rejecter && !empty($rows[$fani]['screening_rejection']['diputuskan_at']), $r);
check('screening_rejected_count counts at least one', ($r['json']['screening_rejected_count'] ?? 0) >= 1, $r);
$r = call('GET', "/candidates?screening_rejected=0&tahap=screening&per_page=100");
check('screening_rejected=0 (the Screening tab) leaves Fani out', !in_array($fani, array_column($r['json']['data'] ?? [], 'kode'), true), $r);
$r = call('POST', "/candidates/$fani/steps/screening/result", ['hasil' => 'passed']);
check('HR sends the CV again -> 200, a new pending approval', $r['code'] === 200 && ($r['json']['data']['screening_review']['status'] ?? '') === 'pending' && ($r['json']['data']['screening_review']['id'] ?? 0) !== $id3, $r);
$r = call('GET', "/candidates?screening_rejected=1&per_page=100");
check('Fani left the Rejected tab', !in_array($fani, array_column($r['json']['data'] ?? [], 'kode'), true), $r);
$r = call('GET', "/candidates?screening_rejected=0&tahap=screening&per_page=100");
check('and is back in the Screening tab', in_array($fani, array_column($r['json']['data'] ?? [], 'kode'), true), $r);

echo "\n=== Bayu: a reject needs a reason and does not fail the candidate\n";
$bayu = pick('Bayu', ['screening', 'interview']);
$r = call('POST', "/candidates/$bayu/steps/screening/result", ['hasil' => 'passed']); $id = $r['json']['data']['screening_review']['id'] ?? 0;
$user = $r['json']['data']['screening_review']['users'][0]['nik'] ?? '';
$r = internalCall('POST', "/internal/screening-reviews/$id/reject", ['nik' => $user]); check('reject without a reason -> 400', $r['code'] === 400, $r);
$r = internalCall('POST', "/internal/screening-reviews/$id/reject", ['nik' => $user, 'alasan' => 'abc']); check('a reason under 5 characters -> 400', $r['code'] === 400, $r);
$r = internalCall('POST', "/internal/screening-reviews/$id/reject", ['nik' => $user, 'alasan' => 'Pengalaman kurang relevan']);
check('reject -> 200 rejected with the reason', $r['code'] === 200 && ($r['json']['data']['alasan'] ?? '') === 'Pengalaman kurang relevan', $r);
$p = call('GET', "/candidates/$bayu/steps")['json']['data'] ?? [];
check('not failed: in process, tahap screening', ($p['status_rekrutmen'] ?? '') === 'in_process' && ($p['tahap'] ?? '') === 'screening', ['code' => 0, 'raw' => json_encode($p)]);
$h = call('GET', "/candidates/$bayu/history")['json']['data'] ?? [];
check('timeline: screening_rejected_by_user, and no status_changed to failed', count(array_filter($h, fn($e) => $e['aksi'] === 'screening_rejected_by_user')) === 1
	&& !array_filter($h, fn($e) => $e['aksi'] === 'status_changed' && $e['ke'] === 'failed'), ['code' => 0, 'raw' => json_encode($h)]);
$r = call('POST', "/candidates/$bayu/steps/screening/result", ['hasil' => 'failed']);
check('HR can still Fail the rejected candidate by hand -> 200 failed', $r['code'] === 200 && ($r['json']['data']['status_rekrutmen'] ?? '') === 'failed', $r);
$r = call('GET', "/candidates?screening_rejected=1&per_page=100");
check('a failed candidate is not in the Rejected tab', !in_array($bayu, array_column($r['json']['data'] ?? [], 'kode'), true), $r);

echo "\n=== Cici: a withdraw cancels the pending approval\n";
$cici = pick('Cici', ['screening', 'interview']);
$r = call('POST', "/candidates/$cici/steps/screening/result", ['hasil' => 'passed']); $id = $r['json']['data']['screening_review']['id'] ?? 0;
$user = $r['json']['data']['screening_review']['users'][0]['nik'] ?? '';
$r = call('POST', "/candidates/$cici/withdraw", ['kode_alasan' => e2eAlasan('E2EWD', 'E2E withdraw')]); check('HR withdraws Cici', $r['code'] === 200, $r);
$r = internalCall('POST', "/internal/screening-reviews/$id/approve", ['nik' => $user]); check('approving it now -> 409 cancelled', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'cancelled', $r);
$r = internalCall('GET', "/internal/screening-reviews?nik=$user&status=decided"); $row = array_values(array_filter($r['json']['data'] ?? [], fn($x) => $x['id'] === $id));
check("it moved to the user's history as cancelled", ($row[0]['status'] ?? '') === 'cancelled', $r);

echo "\n=== Dedi: a template edit dropping screening asks first\n";
$dedi = pick('Dedi', ['screening', 'interview']);
$r = call('POST', "/candidates/$dedi/steps/screening/result", ['hasil' => 'passed']); $id = $r['json']['data']['screening_review']['id'] ?? 0;
$user = $r['json']['data']['screening_review']['users'][0]['nik'] ?? '';
$template = call('GET', "/candidates/$dedi")['json']['data']['kode_recruitment_template'] ?? '';
$steps = [['tahapan' => 'interview', 'urutan' => 1], ['tahapan' => 'onboarding', 'urutan' => 2]];
$r = call('PUT', "/recruitment-templates/$template", ['steps' => $steps]);
$listed = array_column($r['json']['data']['candidates'] ?? [], 'kode');
check('without the flag -> 409 pending_screening_reviews listing Dedi', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'pending_screening_reviews' && in_array($dedi, $listed, true), $r);
$r = call('PUT', "/recruitment-templates/$template", ['steps' => $steps, 'cancel_pending_reviews' => true]); check('with cancel_pending_reviews -> 200', $r['code'] === 200, $r);
$r = internalCall('GET', "/internal/screening-reviews/$id?nik=$user"); check('the approval is cancelled', ($r['json']['data']['status'] ?? '') === 'cancelled', $r);
$p = call('GET', "/candidates/$dedi/steps")['json']['data'] ?? [];
check('Dedi is at the interview now', ($p['tahap'] ?? '') === 'interview', ['code' => 0, 'raw' => json_encode($p)]);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
