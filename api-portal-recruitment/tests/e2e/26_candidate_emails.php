<?php
// Emails to the candidate on recruitment events (spec 2026-10-22-candidate-event-emails-design.md). Run against an API started with
// MAIL_MAILER=log (as the README says): the messages land in storage/logs, which this suite reads (subject, recipient, reply-to,
// attachments). Checks email_status on the timeline entries (sent for an emailed event, null for a portal-only one), the .ics invite
// and its update on a reschedule, the MCU address change as a reschedule, cancellations, "process ended" once (also after a
// reopen), the reopen email, withdraw, email_status in /portal/notifications. With E2E_FAIL_BASE_URL (a second API whose
// mailer cannot connect, e.g. MAIL_MAILER=smtp MAIL_HOST=127.0.0.1 MAIL_PORT=1 on port 8125) it also checks a failed email.
// Usage: php tests/e2e/26_candidate_emails.php <login.json>
require __DIR__ . '/bootstrap.php';

$data = fn($r) => $r['json']['data'] ?? [];
$logFile = __DIR__ . '/../../storage/logs/laravel-' . date('Y-m-d') . '.log';
$logStart = is_file($logFile) ? filesize($logFile) : 0;
/** The mail log written since the suite started (or since $from). */
function mailLog(int $from): string { global $logFile; clearstatcache(); return is_file($logFile) ? (string) file_get_contents($logFile, false, null, $from) : ''; }
/** The decoded interview.ics attachments in a piece of the mail log (the mailer writes them base64-encoded). */
function icsText(string $log): string {
	preg_match_all('/filename=interview\.ics\r?\n\r?\n([A-Za-z0-9+\/=\r\n]+?)\r?\n--/', $log, $m);
	return implode("\n", array_map(fn($b64) => (string) base64_decode(preg_replace('/\s+/', '', $b64)), $m[1]));
}
/** The newest timeline entry of the candidate with that aksi (and that ke when given). */
function entry(string $cand, string $aksi, ?string $ke = null): array {
	$rows = array_values(array_filter(call('GET', "/candidates/$cand/history")['json']['data'] ?? [], fn($x) => $x['aksi'] === $aksi && ($ke === null || $x['ke'] === $ke)));
	return $rows ? $rows[count($rows) - 1] : [];
}
function entries(string $cand, string $aksi, ?string $ke = null): array {
	return array_values(array_filter(call('GET', "/candidates/$cand/history")['json']['data'] ?? [], fn($x) => $x['aksi'] === $aksi && ($ke === null || $x['ke'] === $ke)));
}
$mcuBody = fn($when = '+3 days 09:00') => ['tanggal' => date('Y-m-d H:i:s', strtotime($when)), 'kode_lab' => 'LAB001', 'alamat' => 'Jl. Sehat 1'];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Ayu: interview, technical test, form sent back, MCU (recruiter assigned)\n";
$ayu = pick('Ayu', ['interview', 'technical_test', 'mcu'], [], ['interview' => ['application_form']]);
$ptk = $data(call('GET', "/candidates/$ayu"))['kode_talent_request'] ?? '';
$r = call('PUT', "/talent-requests/$ptk/recruiter", ['nik_recruiter' => $fx['hr']]); check('HR assigns a recruiter to the PTK', $r['code'] === 200, $r);
$recruiterEmail = e2eRows('SELECT email_kantor e FROM ' . str_replace('talent_recruitment', 'hr_master_2026', e2eTr()) . '.mst_biodata WHERE nik = ?', [$fx['hr']])[0]['e'] ?? null;
$email = $data(call('GET', "/candidates/$ayu"))['email'] ?? '';

$mark = mailLog(0) === '' ? 0 : filesize($logFile);
$r = call('POST', '/interviews', ['kode_candidate' => $ayu, 'waktu_mulai' => date('Y-m-d H:i:s', strtotime('+1 day 10:00')), 'link' => 'https://meet.example.com/ayu']);
$iv = $data($r)['id'] ?? 0;
check('HR schedules an online interview', $r['code'] === 200, $r);
$e = entry($ayu, 'interview_scheduled'); check('timeline: interview_scheduled email_status sent', ($e['email_status'] ?? null) === 'sent', $e);
$log = mailLog($mark);
check('the mail went to Ayu with the invitation subject', str_contains($log, "To: $email") && str_contains($log, 'Subject: Undangan Interview'), ['code' => 0, 'raw' => substr($log, 0, 400)]);
check('an interview.ics is attached (METHOD:REQUEST, UID of this interview)', str_contains($log, 'interview.ics') && str_contains(icsText($log), 'METHOD:REQUEST') && str_contains(icsText($log), "UID:interview-$iv@"), ['code' => 0, 'raw' => substr(icsText($log), 0, 300)]);
if ($recruiterEmail) check('reply-to is the recruiter', str_contains($log, "Reply-To:") && str_contains($log, $recruiterEmail), ['code' => 0, 'raw' => '']);
else echo "        (the recruiter NIK has no office email in mst_biodata: reply-to not checked)\n";

$mark = filesize($logFile);
$r = call('POST', "/interviews/$iv/reschedule", ['waktu_mulai' => date('Y-m-d H:i:s', strtotime('+2 days 10:00')), 'link' => 'https://meet.example.com/ayu2']);
check('HR reschedules it', $r['code'] === 200, $r);
$e = entry($ayu, 'interview_rescheduled'); check('interview_rescheduled sent', ($e['email_status'] ?? null) === 'sent', $e);
$log = mailLog($mark);
check('the update keeps the first UID with SEQUENCE:1', str_contains($log, 'Subject: Perubahan Jadwal Interview') && str_contains(icsText($log), "UID:interview-$iv@") && str_contains(icsText($log), 'SEQUENCE:1'), ['code' => 0, 'raw' => substr(icsText($log), 0, 300)]);

$r = call('POST', "/candidates/$ayu/technical-tests", ['deskripsi' => 'Buat REST API sederhana', 'deadline' => date('Y-m-d H:i:s', strtotime('+3 days')), 'nik_assessor' => $fx['hr']], true, true);
check('HR assigns a technical test', $r['code'] === 200, $r);
check('technical_test_assigned sent', (entry($ayu, 'technical_test_assigned')['email_status'] ?? null) === 'sent');

$token = portalLogin($ayu);
call('PUT', '/portal/detail', ['jenis_kelamin' => 'P', 'alamat_saat_ini' => 'Jl. Sim', 'alamat_ktp_sama' => true], $token);
call('POST', '/portal/submit', null, $token);
$af = array_values(array_filter($data(call('GET', "/candidates/$ayu/forms")), fn($f) => $f['jenis_form'] === 'application_form'))[0] ?? [];
$mark = filesize($logFile);
call('POST', "/candidates/$ayu/forms/application_form/review", ['keputusan' => 'rejected', 'submitted_at' => $af['submitted_at'] ?? '', 'catatan' => 'Alamat belum lengkap']);
check('form_rejected sent, with the form and HR\'s note in the mail', (entry($ayu, 'form_rejected')['email_status'] ?? null) === 'sent' && str_contains(mailLog($mark), 'Form Lamaran') && str_contains(mailLog($mark), 'Alamat belum lengkap'));
call('POST', '/portal/submit', null, $token);
$af = array_values(array_filter($data(call('GET', "/candidates/$ayu/forms")), fn($f) => $f['jenis_form'] === 'application_form'))[0] ?? [];
call('POST', "/candidates/$ayu/forms/application_form/review", ['keputusan' => 'confirmed', 'submitted_at' => $af['submitted_at'] ?? '']);
$e = entry($ayu, 'form_confirmed'); check('form_confirmed is portal-only: email_status null', $e && array_key_exists('email_status', $e) && $e['email_status'] === null, $e);

$r = call('POST', "/candidates/$ayu/mcus", $mcuBody()); $m = $data($r)['id'] ?? 0;
check('mcu_scheduled sent', $r['code'] === 200 && (entry($ayu, 'mcu_scheduled')['email_status'] ?? null) === 'sent', $r);
$r = call('PATCH', "/mcus/$m", ['alamat' => 'Jl. Sehat 2']);
$all = entries($ayu, 'mcu_rescheduled');
check('a new address alone is a reschedule: an entry, emailed', $r['code'] === 200 && count($all) === 1 && ($all[0]['email_status'] ?? null) === 'sent', $all);
$r = call('PATCH', "/mcus/$m", ['alamat' => 'Jl. Sehat 2']); check('the same address again: no new entry', count(entries($ayu, 'mcu_rescheduled')) === 1, $r);
$mark = filesize($logFile);
call('POST', "/mcus/$m/cancel");
check('mcu_cancelled sent ("Medical Check-Up Dibatalkan")', (entry($ayu, 'mcu_cancelled')['email_status'] ?? null) === 'sent' && str_contains(mailLog($mark), 'Medical Check-Up Dibatalkan'));
$n = $data(call('GET', '/portal/notifications', null, $token));
check('portal notifications carry email_status', $n && array_key_exists('email_status', $n[0]) && in_array('sent', array_column($n, 'email_status'), true), $n[0] ?? null);
$r = call('PATCH', "/interviews/" . ($data(call('GET', "/candidates/$ayu"))['interviews'][0]['id'] ?? 0), ['status' => 'done']);
$e = entry($ayu, 'interview_done'); check('interview_done is not emailed', !$e || $e['email_status'] === null, $e);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Bayu: fails, then released: one 'process ended' email\n";
$bayu = pick('Bayu', ['technical_test']);
$r = call('POST', "/candidates/$bayu/technical-tests", ['deskripsi' => 'Sim', 'deadline' => date('Y-m-d H:i:s', time() + 15), 'nik_assessor' => $fx['hr']], true, true);
$tt = $data($r)['id'] ?? 0; $deadline = strtotime($data($r)['deadline'] ?? 'now');
while (time() <= $deadline) sleep(1);
$mark = filesize($logFile);
call('POST', "/technical-tests/$tt/assess", ['hasil' => 'failed']);
$failed = entries($bayu, 'status_changed', 'failed');
check('failed: one status_changed entry, emailed (neutral, no reason)', count($failed) === 1 && $failed[0]['email_status'] === 'sent' && str_contains(mailLog($mark), 'telah **selesai**') === false && str_contains(mailLog($mark), 'Proses Rekrutmen'), $failed);
$alasan = call('GET', '/alasan/dropdown')['json']['data'][0]['kode'] ?? '';
call('POST', "/candidates/$bayu/release", ['kode_alasan' => $alasan, 'blacklist' => false, 'nama_jabatan_ptk' => 'Staff', 'nama_organisasi_ptk' => 'IT']);
$e = entry($bayu, 'released'); check('release after failing: no email', $e && $e['email_status'] === null, $e);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Citra: unfit, reopened by a second opinion, unfit again\n";
$citra = pick('Citra', ['mcu']);
$m1 = $data(call('POST', "/candidates/$citra/mcus", $mcuBody()))['id'] ?? 0;
call('POST', "/mcus/$m1/result", ['hasil' => 'unfit'], true, true);
check('unfit -> failed, emailed', (entry($citra, 'status_changed', 'failed')['email_status'] ?? null) === 'sent');
$mark = filesize($logFile);
$m2 = $data(call('POST', "/mcus/$m1/second-opinion", $mcuBody('+4 days 09:00')))['id'] ?? 0;
$re = entry($citra, 'status_changed', 'in_process');
check('the reopen is emailed ("Proses Rekrutmen Dilanjutkan")', ($re['email_status'] ?? null) === 'sent' && str_contains(mailLog($mark), 'Dilanjutkan'), $re);
call('POST', "/mcus/$m2/result", ['hasil' => 'unfit'], true, true);
$failed = entries($citra, 'status_changed', 'failed');
check('failing again: a second failed entry, but no second email', count($failed) === 2 && $failed[0]['email_status'] === 'sent' && $failed[1]['email_status'] === null, $failed);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Dodi: withdraws in the portal\n";
$dodi = pick('Dodi', ['interview']);
$dtoken = portalLogin($dodi);
call('POST', '/portal/withdraw', ['alasan' => 'Sudah bekerja di tempat lain'], $dtoken);
check('withdrawn sent ("Pengunduran Diri Diterima")', (entry($dodi, 'withdrawn')['email_status'] ?? null) === 'sent' && str_contains(mailLog($logStart), 'Pengunduran Diri Diterima'));

// ---------------------------------------------------------------------------------------------------------------
$failBase = getenv('E2E_FAIL_BASE_URL');
if ($failBase) {
	echo "\n=== A mailer that cannot connect ($failBase)\n";
	$eko = pick('Eko', ['mcu']);
	$r = call('POST', "/candidates/$eko/mcus", $mcuBody(), true, false, rtrim($failBase, '/'));
	check('the action still answers 200', $r['code'] === 200, $r);
	$e = entry($eko, 'mcu_scheduled');
	check('email_status failed with a reason', ($e['email_status'] ?? null) === 'failed' && !empty($e['email_error']), $e);
} else {
	echo "\n        (E2E_FAIL_BASE_URL not set: the failed-email checks are skipped)\n";
}

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
