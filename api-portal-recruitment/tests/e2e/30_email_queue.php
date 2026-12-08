<?php
// The email queue (spec 2026-10-26-email-queue-design.md). Needs, besides the usual sync server on 8123 (picks) and the login service:
// - E2E_QUEUE_BASE_URL (default http://127.0.0.1:8126/api): this project with QUEUE_CONNECTION=database DB_QUEUE=e2e
//   MAIL_MAILER=log CRON_KEY=<E2E_CRON_KEY, default e2e-cron-key>;
// - E2E_QUEUE_FAIL_BASE_URL (default http://127.0.0.1:8127/api): the same with DB_QUEUE=e2e-fail and a mailer that cannot connect
//   (MAIL_MAILER=smtp MAIL_HOST=127.0.0.1 MAIL_PORT=1).
// Checks: POST /cron/run (404 without / with a wrong key, the schedule run in the request), Generate answering `queued` and the email going out after the answer (no
// job left), no password in jobs / failed_jobs, an interview email, an invalid address failing at once, a failing mailer retried
// by queue:work (what the cron's schedule:run does; 3 tries) then failed with the job in failed_jobs, the psikotes invitations
// queued. Usage: php tests/e2e/30_email_queue.php <login.json>
require __DIR__ . '/bootstrap.php';

$q = rtrim(getenv('E2E_QUEUE_BASE_URL') ?: 'http://127.0.0.1:8126/api', '/');
$f = rtrim(getenv('E2E_QUEUE_FAIL_BASE_URL') ?: 'http://127.0.0.1:8127/api', '/');
$tr = e2eTr();
$dump = fn($x) => ['code' => 0, 'raw' => json_encode($x)];
$logFile = __DIR__ . '/../../storage/logs/laravel-' . date('Y-m-d') . '.log';
$artisan = PHP_BINARY . ' ' . escapeshellarg(__DIR__ . '/../../artisan');

/** One queue:work run on the e2e-fail queue with the failing mailer, as the cron's schedule:run would start it. */
function workFailQueue(): string {
	global $artisan;
	foreach (['QUEUE_CONNECTION' => 'database', 'DB_QUEUE' => 'e2e-fail', 'MAIL_MAILER' => 'smtp', 'MAIL_HOST' => '127.0.0.1', 'MAIL_PORT' => '1'] as $k => $v) putenv("$k=$v");
	return (string) shell_exec("$artisan queue:work database --queue=e2e-fail --stop-when-empty --tries=3 2>&1");
}
/** The newest timeline entry of the candidate with that aksi. */
function lastEntry(string $cand, string $aksi): array {
	$rows = array_values(array_filter(call('GET', "/candidates/$cand/history")['json']['data'] ?? [], fn($x) => $x['aksi'] === $aksi));
	return $rows ? $rows[count($rows) - 1] : [];
}
/** Waits (up to $seconds) until the entry's email_status is no longer queued; returns the entry. */
function settled(string $cand, string $aksi, int $seconds = 20): array {
	$end = time() + $seconds;
	do { $e = lastEntry($cand, $aksi); if (($e['email_status'] ?? 'queued') !== 'queued') return $e; sleep(1); } while (time() < $end);
	return $e;
}
$jobs = fn(string $queue) => e2eRows("SELECT id, attempts, payload FROM $tr.jobs WHERE queue = ?", [$queue]);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== POST /cron/run (the host's cron curls it)\n";
/** POST /cron/run as the cron's curl sends it: no User-Agent, the key in X-Cron-Key (null = no header). */
$cron = function (?string $key) use ($q): array {
	$ch = curl_init("$q/cron/run");
	curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_USERAGENT => '',
		CURLOPT_HTTPHEADER => $key === null ? [] : ["X-Cron-Key: $key"]]);
	$raw = (string) curl_exec($ch);
	return ['code' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'json' => json_decode($raw, true), 'raw' => $raw];
};
$cronKey = getenv('E2E_CRON_KEY') ?: 'e2e-cron-key';
check('no key: 404', $cron(null)['code'] === 404);
check('a wrong key: 404', $cron('wrong')['code'] === 404);
$r = $cron($cronKey);
check('the key: 200 {ran: true}, the schedule ran the email queue in the request', $r['code'] === 200 && ($r['json']['data']['ran'] ?? null) === true
	&& str_contains($r['json']['data']['output'] ?? '', 'email-queue'), $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Qila: Generate and an interview, sent after the answer\n";
$qila = pick('Qila', ['interview']);
$mark = is_file($logFile) ? filesize($logFile) : 0;
$r = call('POST', "/candidates/$qila/account", null, true, false, $q);
$password = $r['json']['data']['password'] ?? '';
check('Generate answers email_status queued and says the email is being sent',
	$r['code'] === 200 && ($r['json']['data']['email_status'] ?? null) === 'queued' && !array_key_exists('email_sent', $r['json']['data'] ?? [])
	&& str_contains($r['json']['message'] ?? '', 'being emailed') && strlen($password) === 12, $r);
$e = settled($qila, 'account_generated');
check('the account_generated entry ends sent (after the answer)', ($e['email_status'] ?? null) === 'sent', $dump($e));
clearstatcache();
$log = is_file($logFile) ? (string) file_get_contents($logFile, false, null, $mark) : '';
check('the account email is in the mail log (subject "Akses Portal Rekrutmen")', str_contains($log, 'Subject: Akses Portal Rekrutmen'), $dump(substr($log, 0, 300)));
check('no job left on the queue', $jobs('e2e') === [], $dump($jobs('e2e')));
$withPassword = e2eRows("SELECT 'jobs' t, id FROM $tr.jobs WHERE payload LIKE ? UNION ALL SELECT 'failed_jobs', id FROM $tr.failed_jobs WHERE payload LIKE ?", ["%$password%", "%$password%"]);
check('no jobs / failed_jobs payload holds the password', $password !== '' && $withPassword === [], $dump($withPassword));

$r = call('POST', '/interviews', ['kode_candidate' => $qila, 'waktu_mulai' => date('Y-m-d H:i:s', strtotime('+1 day 10:00')), 'link' => 'https://meet.example.com/qila'], true, false, $q);
check('HR schedules an interview on the queue server', $r['code'] === 200, $r);
check('interview_scheduled ends sent', (settled($qila, 'interview_scheduled')['email_status'] ?? null) === 'sent');

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Gina: an address that can never work fails at once\n";
$gina = pick('Gina', ['interview']);
e2eRun("UPDATE $tr.trn_candidate SET email = 'not-an-email' WHERE kode = ?", [$gina]);
$failedBefore = (int) (e2eRows("SELECT COUNT(*) n FROM $tr.failed_jobs")[0]['n'] ?? 0);
$r = call('POST', "/candidates/$gina/account", null, true, false, $q);
check('Generate still answers 200 (queued)', $r['code'] === 200 && ($r['json']['data']['email_status'] ?? null) === 'queued', $r);
$e = settled($gina, 'account_generated');
check('email_status failed with "no valid email address", no retries', ($e['email_status'] ?? null) === 'failed' && str_contains((string) ($e['email_error'] ?? ''), 'no valid email address'), $dump($e));
check('nothing left on the queue, nothing in failed_jobs', $jobs('e2e') === [] && (int) (e2eRows("SELECT COUNT(*) n FROM $tr.failed_jobs")[0]['n'] ?? 0) === $failedBefore);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Fajar: a mailer that cannot connect ($f), retried by queue:work\n";
$fajar = pick('Fajar', ['interview']);
$r = call('POST', "/candidates/$fajar/account", null, true, false, $f);
$fPassword = $r['json']['data']['password'] ?? '';
check('Generate answers 200 queued', $r['code'] === 200 && ($r['json']['data']['email_status'] ?? null) === 'queued', $r);
sleep(3);
$job = $jobs('e2e-fail')[0] ?? null;
check('after the first try: still queued, the job waits its minute (attempts 1)', ($job['attempts'] ?? null) == 1 && (lastEntry($fajar, 'account_generated')['email_status'] ?? null) === 'queued', $dump($job ? ['attempts' => $job['attempts']] : null));
for ($try = 2; $try <= 3; $try++) {
	e2eRun("UPDATE $tr.jobs SET available_at = UNIX_TIMESTAMP() - 1 WHERE queue = 'e2e-fail'");
	$out = workFailQueue();
	check("queue:work runs try $try", str_contains($out, 'SendCandidateEmail'), $dump(substr($out, 0, 300)));
}
$e = lastEntry($fajar, 'account_generated');
check('after 3 tries: email_status failed with the reason', ($e['email_status'] ?? null) === 'failed' && !empty($e['email_error']), $dump($e));
$failed = e2eRows("SELECT id, payload FROM $tr.failed_jobs WHERE queue = 'e2e-fail' ORDER BY id DESC LIMIT 1");
check('the job moved to failed_jobs, none left on the queue', $failed !== [] && $jobs('e2e-fail') === [], $dump(['failed' => count($failed), 'left' => count($jobs('e2e-fail'))]));
check('the failed job holds no password', $fPassword !== '' && !str_contains($failed[0]['payload'] ?? '', $fPassword));

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Psikotes invitations are queued\n";
$r = call('POST', '/psikotes/invitations', ['email' => ["nobody.$run@example.com"]], true, false, $q);
check('the answer says they are being sent', $r['code'] === 200 && str_contains($r['json']['message'] ?? '', 'being sent'), $r);
sleep(3);
check('the job ran after the answer (no psikotes account: logged and dropped)', $jobs('e2e') === [], $dump($jobs('e2e')));

// clean-up: the suite's failed jobs
e2eRun("DELETE FROM $tr.failed_jobs WHERE queue IN ('e2e', 'e2e-fail')");

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
