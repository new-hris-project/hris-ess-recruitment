<?php
// The five Portal 2 endpoints web-career calls (spec 2026-10-22-portal-candidate-endpoints-design.md): GET /portal/status,
// GET /portal/notifications (the whitelist), GET /portal/masters and /portal/masters/{kota|institusi}, GET /portal/mcus/{id}/letter
// (+ has_letter), POST /portal/withdraw. The MCU letter needs the candidate's company (picked with the letter) and the candidate's gender and birth date: the
// suite sets them with SQL (a test fixture). Needs the candidate login service on 8124, fixtures/ptk_approvers.sql and approval_chain.sql.
// Usage: php tests/e2e/25_portal_candidate_endpoints.php <login.json>
require __DIR__ . '/bootstrap.php';

$t = e2eTr();
$nora = pick('Nora', ['interview', 'mcu'], ['kode_posisi' => 'JD000']);
$token = portalLogin($nora);
$data = fn($r) => $r['json']['data'] ?? [];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== GET /portal/status\n";
$r = call('GET', '/portal/status', null, $token); $s = $data($r);
check('the keys web-career reads (+ stages)', $r['code'] === 200 && array_keys($s) === ['kode', 'nama_depan', 'nama_belakang', 'email', 'status_rekrutmen', 'tahap', 'applied_at',
	'portal_submitted_at', 'account_expired_at', 'lowongan', 'steps', 'stages', 'interviews', 'onboarding'], $r);
check('her own candidate, in process, tab interview, applied and account dates set', ($s['kode'] ?? '') === $nora && ($s['status_rekrutmen'] ?? '') === 'in_process' && ($s['tahap'] ?? '') === 'interview'
	&& !empty($s['applied_at']) && !empty($s['account_expired_at']) && $s['portal_submitted_at'] === null, $r);
$l = $s['lowongan'] ?? [];
check('lowongan: the PTK, position of slot 77, location with its city, kind of hire', !empty($l['kode_talent_request']) && ($l['posisi']['kode'] ?? '') === 'JD000' && array_key_exists('kota', $l['lokasi'] ?? [])
	&& ($l['tipe_karyawan']['kode'] ?? '') === 'PMN' && array_key_exists('perusahaan', $l) && array_key_exists('job_id', $l), $l);
check('steps flat with urutan: interview and mcu in stage 1, onboarding in stage 2', array_map(fn($x) => [$x['tahapan'], $x['urutan'], $x['progress']], $s['steps'] ?? [])
	=== [['interview', 1, 'not_started'], ['mcu', 1, 'not_started'], ['onboarding', 2, 'not_started']], $s['steps'] ?? null);
check('stages as /portal/process shows them', ($s['stages'] ?? null) === ($data(call('GET', '/portal/process', null, $token))['stages'] ?? 'x'), $r);
check('no interviews, no onboarding yet', ($s['interviews'] ?? null) === [] && array_key_exists('onboarding', $s) && $s['onboarding'] === null, $r);
$r = call('GET', '/portal/status', null, false); check('without a token -> 401', $r['code'] === 401, $r);

call('PATCH', "/candidates/$nora", ['status' => 'waiting_user_review']);
$r = call('POST', '/interviews', ['kode_candidate' => $nora, 'waktu_mulai' => date('Y-m-d H:i:s', strtotime('+1 day 10:00')), 'link' => 'https://meet.example.com/x']);
check('HR schedules an online interview (a link)', $r['code'] === 200, $r);
$iv = $data(call('GET', '/portal/status', null, $token))['interviews'][0] ?? [];
check("the interview shows the safe fields only, mode from HR's rule (a link -> online)", array_keys($iv) === ['id', 'waktu_mulai', 'waktu_selesai', 'mode', 'lokasi', 'link', 'status']
	&& $iv['mode'] === 'online' && $iv['status'] === 'scheduled' && $iv['link'] === 'https://meet.example.com/x' && $iv['lokasi'] === null, $iv);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== GET /portal/notifications\n";
$r = call('GET', '/portal/notifications', null, $token); $n = $data($r); $aksi = array_column($n, 'aksi');
check('the interview is a notification, shape {id, at, aksi, tahapan, ke, email_status}', $r['code'] === 200 && in_array('interview_scheduled', $aksi, true) && array_keys($n[0] ?? []) === ['id', 'at', 'aksi', 'tahapan', 'ke', 'email_status'], $r);
check('internal actions are left out (picked, account generated, CV sent to the user)', !array_intersect($aksi, ['picked', 'account_generated', 'cv_sent_to_user']), ['code' => 0, 'raw' => json_encode($aksi)]);
check('newest first', array_column($n, 'at') === array_values(collect_sorted(array_column($n, 'at'))), ['code' => 0, 'raw' => json_encode(array_column($n, 'at'))]);
function collect_sorted(array $a): array { rsort($a); return $a; }

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== MCU letter\n";
$r = call('POST', "/candidates/$nora/mcus", ['tanggal' => date('Y-m-d H:i:s', strtotime('+3 days 09:00')), 'kode_lab' => 'LAB001']); $m = $data($r)['id'] ?? 0;
check('HR schedules the MCU (in parallel with the interview)', $r['code'] === 200 && $m, $r);
$row = array_values(array_filter($data(call('GET', '/portal/mcus', null, $token)), fn($x) => $x['id'] === $m))[0] ?? [];
check('portal: has_letter false before the letter', ($row['has_letter'] ?? null) === false, $row);
$r = call('GET', "/portal/mcus/$m/letter", null, $token); check('the letter before HR made one -> 404', $r['code'] === 404, $r);
// what the letter needs besides the company (picked with the letter): the candidate's gender and birth date
e2eRun("INSERT INTO $t.trn_candidate_detail (kode_candidate, jenis_kelamin, tanggal_lahir) VALUES (?, 'P', '1995-01-01')
	ON DUPLICATE KEY UPDATE jenis_kelamin = 'P', tanggal_lahir = '1995-01-01'", [$nora]);
$r = call('POST', "/mcus/$m/letter", ['kode_perusahaan' => 'B01']); check('HR generates the letter (PDF)', $r['code'] === 200 && str_starts_with($r['raw'], '%PDF'), ['code' => $r['code'], 'raw' => substr($r['raw'], 0, 300)]);
$row = array_values(array_filter($data(call('GET', '/portal/mcus', null, $token)), fn($x) => $x['id'] === $m))[0] ?? [];
check('portal: has_letter true once HR made it', ($row['has_letter'] ?? null) === true, $row);
$r = call('GET', "/portal/mcus/$m/letter", null, $token);
check('the candidate gets the letter as a PDF', $r['code'] === 200 && str_starts_with($r['raw'], '%PDF'), ['code' => $r['code'], 'raw' => substr($r['raw'], 0, 300)]);
$other = pick('Omi', ['mcu']);
$r = call('POST', "/candidates/$other/mcus", ['tanggal' => date('Y-m-d H:i:s', strtotime('+3 days 09:00')), 'kode_lab' => 'LAB001']); $m2 = $data($r)['id'] ?? 0;
$r = call('GET', "/portal/mcus/$m2/letter", null, $token); check("another candidate's MCU -> 404", $r['code'] === 404, $r);
call('POST', "/mcus/$m/cancel");
$r = call('GET', "/portal/mcus/$m/letter", null, $token); check('a cancelled MCU -> 404, has_letter false', $r['code'] === 404
	&& (array_values(array_filter($data(call('GET', '/portal/mcus', null, $token)), fn($x) => $x['id'] === $m))[0]['has_letter'] ?? null) === false, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== GET /portal/masters\n";
$r = call('GET', '/portal/masters', null, $token); $ms = $data($r);
check('the lists web-career reads', $r['code'] === 200 && array_keys($ms) === ['jenis_kelamin', 'jenjang', 'agama', 'status_pernikahan', 'negara', 'hubungan', 'jurusan', 'tipe_ptkp', 'cnb_komponen'], $r);
check('every list has rows of {kode, nama}', !array_filter(['jenis_kelamin', 'jenjang', 'agama', 'status_pernikahan', 'negara', 'hubungan', 'jurusan', 'tipe_ptkp'],
	fn($k) => !$ms[$k] || array_keys($ms[$k][0]) !== ['kode', 'nama']), $r);
check('jenis_kelamin L / P, jurusan only E codes', array_column($ms['jenis_kelamin'] ?? [], 'kode') === ['L', 'P'] && !array_filter($ms['jurusan'] ?? [], fn($x) => !str_starts_with($x['kode'], 'E')), $r);
$gp = array_values(array_filter($ms['cnb_komponen'] ?? [], fn($x) => $x['kode'] === 'gaji_pokok'))[0] ?? [];
check('cnb_komponen: 23 components, gaji_pokok = section A, amount', count($ms['cnb_komponen'] ?? []) === 23 && ($gp['seksi'] ?? '') === 'A' && ($gp['tipe'] ?? '') === 'amount' && is_array($gp['kolom'] ?? null), $gp);
$tl = array_values(array_filter($ms['cnb_komponen'] ?? [], fn($x) => $x['kode'] === 'tunjangan_lainnya'))[0] ?? [];
check('cnb_komponen: basis_default (the Excel form) and the number of lines', ($gp['basis_default'] ?? null) === [['current' => 'gross', 'expected' => 'gross']] && ($gp['maks_baris'] ?? 0) === 1 && ($tl['maks_baris'] ?? 0) === 7 && count($tl['basis_default'] ?? []) === 7 && in_array('keterangan', $tl['kolom'] ?? [], true), $tl);
$r = call('GET', '/portal/masters/kota?search=jakarta&limit=5', null, $token); $k = $data($r);
check('kota search: at most 5, every name matches', $r['code'] === 200 && count($k) <= 5 && count($k) > 0 && !array_filter($k, fn($x) => stripos($x['nama'], 'jakarta') === false), $r);
$one = $k[0]['kode'] ?? '';
$r = call('GET', "/portal/masters/kota?kode=$one", null, $token); check('kota by kode: that one row', $r['code'] === 200 && array_column($data($r), 'kode') === [$one], $r);
$r = call('GET', '/portal/masters/institusi?limit=999', null, $token); check('institusi: limit capped at 50', $r['code'] === 200 && count($data($r)) === 50, $r);
$r = call('GET', '/portal/masters/agama', null, $token); check('another list name -> 404', $r['code'] === 404, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== POST /portal/submit: a reason on the 409\n";
$r = call('POST', '/portal/submit', null, $token); check('Nora\'s process has no application form -> 409, reason not_in_process', $r['code'] === 409 && ($r['json']['data']['reason'] ?? '') === 'not_in_process', $r);

echo "\n=== POST /portal/withdraw\n";
$r = call('POST', '/portal/withdraw', [], $token); check('without alasan -> 400', $r['code'] === 400 && isset($r['json']['data']['alasan']), $r);
$r = call('POST', '/portal/withdraw', ['alasan' => str_repeat('x', 501)], $token); check('alasan over 500 -> 400', $r['code'] === 400, $r);
$r = call('POST', '/portal/withdraw', ['alasan' => 'Sudah diterima di tempat lain'], $token);
check('Nora withdraws', $r['code'] === 200 && ($data($r)['status_rekrutmen'] ?? '') === 'withdrawn', $r);
$r = call('POST', '/portal/withdraw', ['alasan' => 'lagi'], $token); check('withdrawing again -> 409', $r['code'] === 409, $r);
$h = array_values(array_filter($data(call('GET', "/candidates/$nora/history")), fn($x) => $x['aksi'] === 'withdrawn'))[0] ?? [];
check('the timeline: withdrawn by the candidate, with her text', ($h['pelaku']['tipe'] ?? '') === 'candidate' && ($h['catatan'] ?? '') === 'Sudah diterima di tempat lain' && ($h['ke'] ?? '') === 'withdrawn', $h);
$rc = call('GET', "/candidates/$nora"); $c = $data($rc);
check('no reason code, the account deletion countdown started', array_key_exists('kode_alasan_withdraw', $c) && $c['kode_alasan_withdraw'] === null && !empty($c['account']['delete_at']), $rc);
check('the withdrawal is a notification', in_array('withdrawn', array_column($data(call('GET', '/portal/notifications', null, $token)), 'aksi'), true));
check('status says withdrawn, tab closed', ($data(call('GET', '/portal/status', null, $token))['status_rekrutmen'] ?? '') === 'withdrawn');

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
