<?php
// Onboarding list, Accept on the join date and the bulk PKWTT (spec 2026-11-21-onboarding-bulk-pkwtt-design.md): GET /onboardings,
// Accept refused before the join date and for a second candidate of the PTK, POST /onboardings/pkwtt (letter with a generated number,
// then the PTK closes, then HRIS; PKWT and unknown ids skipped, a re-run skips what is done), cancel refused once sent to HRIS.
// The HRIS step usually fails here (the candidates have no full profile, or HRIS_API_URL is empty): the suite only needs the letter and
// the PTK steps to work and the HRIS failure to keep them. No migration is needed.
// Usage: php tests/e2e/40_onboarding_bulk_pkwtt.php <login.json>
require __DIR__ . '/bootstrap.php';

e2eEnsureRecruiterSlot($fx['hr']);
$t = e2eTr();
$reason = e2eAlasan("E2E$run", "E2E bulk $run");
$today = date('Y-m-d');
$terms = ['kode_perusahaan' => 'B01', 'kode_tingkat_jabatan' => 'A1', 'kode_lokasi' => 'DR01', 'kode_posisi' => 'JD000', 'nik_atasan' => $fx['hr']];

/** A candidate whose onboarding is a draft with the terms typed (screening passed directly: it is suite 31's). Returns [candidate, onboarding id, ptk]. */
function draftOnboarding(string $name, string $tipe, array $extra = [], ?string $ptk = null, string $ownPtk = ''): array {
	global $t, $fx, $terms, $today;
	// pick() shares one PTK per step list: $ptk joins that of another candidate, $ownPtk files one of its own
	$cand = pick($name, ['screening'], $ptk ? ['kode_talent_request' => $ptk] : [], $ownPtk ? ['_ptk' => $ownPtk] : []);
	$ptk = e2eRows("SELECT kode_talent_request k FROM $t.trn_candidate WHERE kode = ?", [$cand])[0]['k'] ?? '';
	call('PUT', "/talent-requests/$ptk/recruiter", ['nik_recruiter' => $fx['hr']]);
	e2eRun("UPDATE $t.trn_candidate_step SET hasil = 'passed', diputuskan_at = NOW() WHERE kode_candidate = ? AND tahapan = 'screening'", [$cand]);
	$ob = call('POST', "/candidates/$cand/onboarding", [])['json']['data']['id'] ?? 0;
	call('PATCH', "/onboardings/$ob", ['tanggal_bergabung' => $today, 'kode_tipe_karyawan' => $tipe, ...$terms, ...$extra]);

	return [$cand, $ob, $ptk];
}

echo "\n=== Accept and the list\n";
[$cX, $obX, $ptkX] = draftOnboarding('Xena', 'PMN');
[$cY, $obY] = draftOnboarding('Yara', 'PMN', [], $ptkX); // the same PTK as Xena
[$cZ, $obZ, $ptkZ] = draftOnboarding('Zane', 'CON', ['durasi_kontrak_bulan' => 6], null, ' (Zane)'); // Zane's PTK is not Xena's

call('PATCH', "/onboardings/$obX", ['tanggal_bergabung' => date('Y-m-d', strtotime('+2 days'))]);
$r = call('POST', "/onboardings/$obX/post"); check('Accept before the join date -> 409 join_date_not_reached', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'join_date_not_reached', $r);
$r = call('GET', "/onboardings/$obX"); check('can_accept false, with the reason', ($r['json']['data']['can_accept'] ?? null) === false && in_array('join_date_not_reached', $r['json']['data']['accept_blockers'] ?? [], true), $r);
call('PATCH', "/onboardings/$obX", ['tanggal_bergabung' => $today]);
$r = call('GET', "/onboardings/$obX"); check('can_accept true on the join date', ($r['json']['data']['can_accept'] ?? null) === true && ($r['json']['data']['accept_blockers'] ?? null) === [], $r);

$r = call('GET', '/onboardings?status=draft'); $rows = array_column($r['json']['data'] ?? [], null, 'id');
check('the list shows the drafts with their fields', $r['code'] === 200 && isset($rows[$obX], $rows[$obY], $rows[$obZ]) && ($rows[$obX]['status'] ?? '') === 'draft'
	&& ($rows[$obX]['jenis_kontrak'] ?? '') === 'PKWTT' && ($rows[$obZ]['jenis_kontrak'] ?? '') === 'PKWT' && ($rows[$obX]['can_accept'] ?? null) === true && isset($r['json']['meta']['total']), $r);
$r = call('GET', '/onboardings?status=bogus'); check('an unknown status shows draft and posted (no 400)', $r['code'] === 200, $r);

$r = call('POST', "/onboardings/$obX/post"); check('Accept Xena', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'posted', $r);
$r = call('GET', "/talent-requests/$ptkX"); check('Accept did not close the PTK', empty($r['json']['data']['closed_at']), $r);
$r = call('POST', "/onboardings/$obY/post"); check('a second Accept for the same PTK -> 409 ptk_already_has_posted', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'ptk_already_has_posted', $r);
$r = call('POST', "/onboardings/$obZ/post"); check('Accept Zane (another PTK)', $r['code'] === 200, $r);
$r = call('GET', '/onboardings?status=posted'); $rows = array_column($r['json']['data'] ?? [], null, 'id');
check('the posted list has Xena and Zane, not the draft', isset($rows[$obX], $rows[$obZ]) && !isset($rows[$obY]) && ($rows[$obX]['ptk_closed'] ?? null) === false, $r);

echo "\n=== Bulk PKWTT\n";
$over = range(900000001, 900000051); // one more than recruitment.pkwtt_bulk_max (50)
$r = call('POST', '/onboardings/pkwtt', ['onboarding_ids' => $over]); check('more ids than the cap -> 422', $r['code'] === 422, $r);
$r = call('POST', '/onboardings/pkwtt', ['onboarding_ids' => 'x']); check('ids that are not a list -> 400', $r['code'] === 400, $r);

// the letter needs a basic salary (letter_incomplete without one): Xena's typed terms carry none, so she gets a seeded offer first
$r = call('POST', '/onboardings/pkwtt', ['onboarding_ids' => [$obX]]); $row = $r['json']['data']['rows'][0] ?? [];
check('Xena without a salary: failed letter_incomplete, gaji_pokok listed, nothing issued', ($row['reason'] ?? '') === 'letter_incomplete' && in_array('gaji_pokok', $row['missing'] ?? [], true)
	&& (call('GET', "/onboardings/$obX/letter")['code'] ?? 0) === 404, $r);
e2eSeedOffer($cX, $obX, 'PMN');

$r = call('POST', '/onboardings/pkwtt', ['onboarding_ids' => [$obX, $obZ, $obY, 999999999]]); $d = $r['json']['data'] ?? [];
$byId = array_column($d['rows'] ?? [], null, 'onboarding_id');
check('the report has a row per id and a summary', $r['code'] === 200 && count($d['rows'] ?? []) === 4 && isset($d['summary']['done'], $d['summary']['skipped'], $d['summary']['failed']), $r);
check('Xena: letter done and PTK done', ($byId[$obX]['steps']['letter'] ?? '') === 'done' && ($byId[$obX]['steps']['ptk'] ?? '') === 'done', $r);
check('Xena: HRIS is done or failed with a reason, never silent', in_array($byId[$obX]['steps']['hris'] ?? '', ['done', 'failed'], true) && (($byId[$obX]['steps']['hris'] ?? '') === 'done' || !empty($byId[$obX]['reason'])), $r);
check('Zane (PKWT) skipped: fixed_term', ($byId[$obZ]['result'] ?? '') === 'skipped' && ($byId[$obZ]['reason'] ?? '') === 'fixed_term', $r);
check('Yara (a draft) skipped: not_posted', ($byId[$obY]['result'] ?? '') === 'skipped' && ($byId[$obY]['reason'] ?? '') === 'not_posted', $r);
check('an unknown id skipped: not_found', ($byId[999999999]['reason'] ?? '') === 'not_found', $r);

$letter = call('GET', "/onboardings/$obX/letter")['json']['data'] ?? [];
check('the generated number follows the pattern, date today, revision 0', preg_match('#^PKWTT/[A-Z0-9]+/' . date('Y') . '/\d{4}$#', $letter['nomor_spk'] ?? '') === 1 && ($letter['tanggal_pembuatan'] ?? '') === $today && ($letter['revisi'] ?? -1) === 0, ['code' => 200, 'raw' => json_encode($letter)]);
$r = call('GET', "/talent-requests/$ptkX"); check('the PTK is closed', ($r['json']['data']['status'] ?? '') === 'closed' && !empty($r['json']['data']['closed_at']), $r);
check('the PTK is not closed for Zane', empty(call('GET', "/talent-requests/$ptkZ")['json']['data']['closed_at']));
check('Yara (same PTK, still in process) failed by the close', (e2eRows("SELECT status_rekrutmen s FROM $t.trn_candidate WHERE kode = ?", [$cY])[0]['s'] ?? '') === 'failed');
check('a PTK history: status -> closed once', (int) (e2eRows("SELECT COUNT(*) c FROM $t.trn_talent_request_history WHERE kode_talent_request = ? AND kolom = 'status' AND ke = 'closed'", [$ptkX])[0]['c'] ?? 0) === 1);

echo "\n=== The same call again\n";
$r = call('POST', '/onboardings/pkwtt', ['onboarding_ids' => [$obX]]); $row = $r['json']['data']['rows'][0] ?? [];
check('letter and PTK skipped (nothing issued twice)', ($row['steps']['letter'] ?? '') === 'skipped' && ($row['steps']['ptk'] ?? '') === 'skipped', $r);
check('the revision is still 0 and the number unchanged', (call('GET', "/onboardings/$obX/letter")['json']['data']['nomor_spk'] ?? '') === ($letter['nomor_spk'] ?? 'x') && (call('GET', "/onboardings/$obX/letter")['json']['data']['revisi'] ?? -1) === 0);
$r = call('POST', '/onboardings/pkwtt', []); $d = $r['json']['data'] ?? [];
check('no ids = the posted ones (Zane skipped as fixed_term), with remaining', $r['code'] === 200 && isset($d['remaining']) && in_array('fixed_term', array_column($d['rows'] ?? [], 'reason'), true), $r);

echo "\n=== Not the recruiter, and cancel after HRIS\n";
// another current holder of the recruitment tree (slot 17 on the dummy server; the recruiter must hold a slot of it)
$other = e2eRows("SELECT nik FROM " . e2eHrTrn() . ".trn_struktur_organisasi WHERE id_so_detail = 17 AND nik <> ? AND start_date <= CURDATE() AND (end_date IS NULL OR end_date > CURDATE()) LIMIT 1", [$fx['hr']])[0]['nik'] ?? '';
// the PTK is closed by now and the API refuses a recruiter on a closed PTK, so the recruiter (kept on the vacancy) is changed with SQL
check('fixture: another current holder of the tree exists', $other !== '');
e2eRun("UPDATE $t.trn_job_vacancy SET nik_recruiter = ? WHERE kode_talent_request = ?", [$other, $ptkX]);
$r = call('POST', '/onboardings/pkwtt', ['onboarding_ids' => [$obX]]); check('another PTK recruiter: skipped not_recruiter', ($r['json']['data']['rows'][0]['reason'] ?? '') === 'not_recruiter', $r);
e2eRun("UPDATE $t.trn_job_vacancy SET nik_recruiter = ? WHERE kode_talent_request = ?", [$fx['hr'], $ptkX]);
e2eRun("UPDATE $t.trn_onboarding SET hris_draft_id = 999999 WHERE id = ?", [$obX]);
$r = call('POST', "/onboardings/$obX/reject", ['kode_alasan' => $reason]); check('reject after the HRIS send -> 409', $r['code'] === 409, $r);
$r = call('POST', '/onboardings/pkwtt', ['onboarding_ids' => [$obX]]); check('with the HRIS draft set every step is skipped: already_done', ($r['json']['data']['rows'][0]['reason'] ?? '') === 'already_done', $r);
e2eRun("UPDATE $t.trn_onboarding SET hris_draft_id = NULL WHERE id = ?", [$obX]);
$r = call('POST', "/onboardings/$obX/reject", ['kode_alasan' => $reason]); check('without it the posted onboarding can fail (the PTK opens again)', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'failed', $r);
$r = call('GET', "/talent-requests/$ptkX"); check('the PTK is open again', array_key_exists('closed_at', $r['json']['data'] ?? []) && $r['json']['data']['closed_at'] === null, $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
