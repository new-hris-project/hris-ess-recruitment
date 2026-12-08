<?php
// Candidate login for Portal 2: Generate, login, forced password change, sessions, Extend, expiry, one account per
// email, the deletion countdown (withdraw, MCU fail and reopen) and the daily purge.
// Needs api-recruitment-login running too (E2E_LOGIN_URL). Expiry and deletion dates are moved in the database
// (trn_candidate_account) to simulate time passing, and the purge runs with artisan in E2E_LOGIN_PROJECT.
// Usage: php tests/e2e/05_candidate_login.php <login.json>
require __DIR__ . '/bootstrap.php';

/** PDO on talent_recruitment, from this project's .env. */
function db(): PDO {
	static $pdo;
	if ($pdo) return $pdo;
	$env = [];
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^([A-Z_]+)=(.*)$/', trim($line), $m)) $env[$m[1]] = trim($m[2], "\"'");
	}
	$name = ($env['DB_PREFIX'] ?? '') . ($env['DB_TALENT_RECRUITMENT_DATABASE'] ?? 'talent_recruitment');
	return $pdo = new PDO("mysql:host={$env['DB_HOST']};port=" . ($env['DB_PORT'] ?? 3306) . ";dbname=$name;charset=utf8mb4", $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
function setAccount($cand, $column, $value) {
	db()->prepare("UPDATE trn_candidate_account SET $column = ? WHERE kode_candidate = ?")->execute([$value, $cand]);
}
function account($cand) { return call('GET', "/candidates/$cand")['json']['data']['account'] ?? null; }
$login = fn($email, $password) => loginCall('POST', '/candidate/login', ['email' => $email, 'password' => $password]);
$denied = 'Email or password is wrong, or your access has expired.';

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Lulu: Generate, login, forced password change, sessions\n";
$lulu = pick('Lulu', ['interview', 'mcu']);
$r = call('GET', '/portal', null, false); check('portal without a token -> 401', $r['code'] === 401, $r);
$r = call('GET', '/portal', null, 'x|nonsense'); check('portal with a made-up token -> 401', $r['code'] === 401, $r);
$r = call('GET', '/portal', null, true); check("portal with HR's token -> 401", $r['code'] === 401, $r);

$r = call('POST', "/candidates/$lulu/account");
$email = $r['json']['data']['email'] ?? ''; $temp = $r['json']['data']['password'] ?? '';
// the e2e server runs the queue on sync: the email was already tried, so email_status is sent or failed (never queued)
check('HR generates the account: lowercased email, 12-character password, expiry in 14 days, email_status reported',
	$r['code'] === 200 && $email === strtolower($email) && $email !== '' && strlen($temp) === 12 && in_array($r['json']['data']['email_status'] ?? null, ['sent', 'failed'], true)
	&& substr($r['json']['data']['expired_at'] ?? '', 0, 10) === date('Y-m-d', strtotime('+14 days')), $r);
echo "        email_status=" . json_encode($r['json']['data']['email_status'] ?? null) . "\n";
$r = call('GET', "/candidates/$lulu/account/password"); check('HR shows the temporary password', ($r['json']['data']['password'] ?? '') === $temp, $r);
$a = account($lulu); check('candidate detail shows the account, password still temporary, no password in it', ($a['is_password_temporary'] ?? null) === true && !array_key_exists('password', $a ?? []), ['code' => 0, 'raw' => json_encode($a)]);

$r = $login($email, 'wrong-password'); check('wrong password -> 401', $r['code'] === 401 && ($r['json']['message'] ?? '') === $denied, $r);
$r = $login("nobody.$run@example.com", $temp); check('unknown email -> 401, same message', $r['code'] === 401 && ($r['json']['message'] ?? '') === $denied, $r);
$r = $login('  ' . strtoupper($email) . ' ', $temp);
check('login with the email in capitals and spaces -> 200, must change the password', $r['code'] === 200 && ($r['json']['data']['must_change_password'] ?? null) === true && ($r['json']['data']['candidate']['kode'] ?? '') === $lulu, $r);
$t1 = $r['json']['data']['token'] ?? '';
$t2 = $login($email, $temp)['json']['data']['token'] ?? '';
$r = call('GET', '/portal', null, $t1); check('portal before changing the password -> 403 must_change_password', $r['code'] === 403 && ($r['json']['must_change_password'] ?? false) === true, $r);
$r = loginCall('GET', '/candidate/me', null, $t1); check('me works with a temporary password', $r['code'] === 200 && ($r['json']['data']['email'] ?? '') === $email, $r);
$r = loginCall('GET', '/candidate/me'); check('me without a token -> 401', $r['code'] === 401, $r);

$change = fn($token, $old, $new, $confirm = null) => loginCall('POST', '/candidate/change-password', ['old_password' => $old, 'new_password' => $new, 'new_password_confirmation' => $confirm ?? $new], $token);
$r = $change($t1, 'wrong', 'Lulu12345'); check('change with a wrong old password -> 400', $r['code'] === 400, $r);
$r = $change($t1, $temp, 'onlyletters'); check('new password without digits -> 400', $r['code'] === 400, $r);
$r = $change($t1, $temp, 'Lu1'); check('new password too short -> 400', $r['code'] === 400, $r);
$r = $change($t1, $temp, 'Lulu12345', 'Lulu99999'); check('confirmation does not match -> 400', $r['code'] === 400, $r);
$r = $change($t1, $temp, $temp); check('new password the same as the old -> 400', $r['code'] === 400, $r);
$r = $change($t1, $temp, 'Lulu12345'); check('Lulu changes her password', $r['code'] === 200, $r);
$r = loginCall('GET', '/candidate/me', null, $t2); check('her other session ended -> 401', $r['code'] === 401, $r);
$r = call('GET', '/portal', null, $t1);
check('portal works with the same token, shows when the account expires', $r['code'] === 200 && ($r['json']['data']['kode'] ?? '') === $lulu && !empty($r['json']['data']['account_expired_at']), $r);
$r = call('GET', "/candidates/$lulu/account/password"); check('HR can no longer see the password -> 409', $r['code'] === 409 && ($r['json']['password_changed'] ?? false) === true, $r);
$r = $login($email, $temp); check('the temporary password no longer works', $r['code'] === 401, $r);
$r = $login($email, 'Lulu12345'); check('the new one does', $r['code'] === 200 && ($r['json']['data']['must_change_password'] ?? null) === false, $r);
$t3 = $r['json']['data']['token'] ?? '';
$r = loginCall('POST', '/candidate/logout', null, $t1); check('logout', $r['code'] === 200, $r);
$r = call('GET', '/portal', null, $t1); check('portal after logout -> 401', $r['code'] === 401, $r);

echo "\n=== Lulu: Generate again (HR's reset), expiry, Extend\n";
$r = call('POST', "/candidates/$lulu/account"); $temp2 = $r['json']['data']['password'] ?? '';
check('HR generates again: a new temporary password', $r['code'] === 200 && $temp2 !== '' && $temp2 !== $temp, $r);
$r = call('GET', '/portal', null, $t3); check('her open session ended -> 401', $r['code'] === 401, $r);
$r = $login($email, 'Lulu12345'); check('her own password no longer works', $r['code'] === 401, $r);
$r = $login($email, $temp2); check('the new temporary one does, and must be changed again', $r['code'] === 200 && ($r['json']['data']['must_change_password'] ?? null) === true, $r);
$t4 = $r['json']['data']['token'] ?? '';
$change($t4, $temp2, 'Lulu54321');

setAccount($lulu, 'expired_at', date('Y-m-d H:i:s', strtotime('-1 minute')));
$r = call('GET', '/portal', null, $t4); check('account expired (14 days passed) -> portal 401', $r['code'] === 401, $r);
$r = $login($email, 'Lulu54321'); check('-> login 401, same message', $r['code'] === 401 && ($r['json']['message'] ?? '') === $denied, $r);
$r = call('POST', "/candidates/$lulu/account/extend");
check('HR extends the expired account: 14 days from now', $r['code'] === 200 && substr($r['json']['data']['expired_at'] ?? '', 0, 10) === date('Y-m-d', strtotime('+14 days')), $r);
$r = $login($email, 'Lulu54321'); check('she can log in again with her own password', $r['code'] === 200 && ($r['json']['data']['must_change_password'] ?? null) === false, $r);
$t5 = $r['json']['data']['token'] ?? '';

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Mila: one account per email (the same person applies again)\n";
$mila = pick('Mila', ['interview']);
$r = call('PATCH', "/candidates/$mila", ['email' => strtoupper($email)]); check("HR sets Mila's email to Lulu's (in capitals)", $r['code'] === 200, $r);
$luluAccountId = db()->query("SELECT id FROM trn_candidate_account WHERE kode_candidate = '$lulu'")->fetchColumn();
$r = call('POST', "/candidates/$mila/account"); $temp3 = $r['json']['data']['password'] ?? '';
check('Generate for Mila reuses the account of that email', $r['code'] === 200 && ($r['json']['data']['email'] ?? '') === $email, $r);
check('same account row, now pointing at Mila', db()->query("SELECT kode_candidate FROM trn_candidate_account WHERE id = " . (int) $luluAccountId)->fetchColumn() === $mila);
check("Lulu's candidate no longer has an account", account($lulu) === null);
$r = call('GET', '/portal', null, $t5); check("Lulu's session ended -> 401", $r['code'] === 401, $r);
$r = call('POST', "/candidates/$lulu/account/extend"); check('Extend on Lulu now -> 404', $r['code'] === 404, $r);
$r = $login($email, $temp3); $tm = $r['json']['data']['token'] ?? '';
check('login shows Mila as the candidate', ($r['json']['data']['candidate']['kode'] ?? '') === $mila, $r);
$change($tm, $temp3, 'Mila12345');
$r = call('GET', '/portal', null, $tm); check('portal shows Mila', ($r['json']['data']['kode'] ?? '') === $mila, $r);

$newEmail = "mila.new.$run@example.com";
call('PATCH', "/candidates/$mila", ['email' => $newEmail]);
$r = $login($email, 'Mila12345'); check('editing the email does not change the username until the next Generate', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$mila/account"); $temp4 = $r['json']['data']['password'] ?? '';
check('Generate moves the account to the new email', $r['code'] === 200 && ($r['json']['data']['email'] ?? '') === $newEmail, $r);
check('still one account row', (int) db()->query("SELECT COUNT(*) FROM trn_candidate_account WHERE id = " . (int) $luluAccountId . " AND email = " . db()->quote($newEmail))->fetchColumn() === 1);
$r = $login($email, $temp4); check('the old email no longer logs in', $r['code'] === 401, $r);
$r = $login($newEmail, $temp4); $tm = $r['json']['data']['token'] ?? ''; check('the new email does', $r['code'] === 200, $r);

echo "\n=== Mila withdraws: the 7-day countdown\n";
$alasan = call('GET', '/alasan/dropdown')['json']['data'][0]['kode'] ?? '';
$r = call('POST', "/candidates/$mila/withdraw", ['kode_alasan' => $alasan]); check('Mila withdraws', $r['code'] === 200, $r);
$a = account($mila);
check('the account is scheduled for deletion in 7 days', substr($a['delete_at'] ?? '', 0, 10) === date('Y-m-d', strtotime('+7 days')), ['code' => 0, 'raw' => json_encode($a)]);
$r = $login($newEmail, $temp4); check('she can still log in during the countdown', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$mila/account/extend"); check('Extend during the countdown -> 409', $r['code'] === 409, $r);
$r = call('POST', "/candidates/$mila/account"); check('Generate on a withdrawn candidate -> 409', $r['code'] === 409, $r);

setAccount($mila, 'delete_at', date('Y-m-d H:i:s', strtotime('-1 minute')));
$r = $login($newEmail, $temp4); check('past the deletion date -> login 401', $r['code'] === 401, $r);
$r = call('GET', '/portal', null, $tm); check('-> portal 401', $r['code'] === 401, $r);
$project = getenv('E2E_LOGIN_PROJECT') ?: realpath(__DIR__ . '/../../../api-recruitment-login');
$out = shell_exec('php ' . escapeshellarg("$project/artisan") . ' candidate-accounts:purge 2>&1');
echo '        purge: ' . trim(str_replace("\n", ' | ', (string) $out)) . "\n";
check('the purge command deletes the account', account($mila) === null && (int) db()->query("SELECT COUNT(*) FROM trn_candidate_account WHERE id = " . (int) $luluAccountId)->fetchColumn() === 0);
check('and its tokens', (int) db()->query("SELECT COUNT(*) FROM trn_candidate_personal_access_token WHERE id_candidate_account = " . (int) $luluAccountId)->fetchColumn() === 0);
$r = call('GET', "/candidates/$mila"); check("Mila's recruitment data stays", $r['code'] === 200 && ($r['json']['data']['status_rekrutmen'] ?? '') === 'withdrawn', $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Nina: MCU unfit (failed) starts the countdown, a fit second opinion (reopened) cancels it\n";
$nina = pick('Nina', ['mcu']);
$ninaTemp = call('POST', "/candidates/$nina/account")['json']['data']['password'] ?? '';
$mcu = ['tanggal' => date('Y-m-d H:i:s', strtotime('+2 days 09:00')), 'kode_lab' => 'LAB002', 'alamat' => 'Jl. Sehat 1'];
$m1 = call('POST', "/candidates/$nina/mcus", $mcu)['json']['data']['id'] ?? 0;
$r = call('POST', "/mcus/$m1/result", ['hasil' => 'unfit', 'catatan' => 'Sim', 'report' => file_of("$dir/cv.pdf", 'application/pdf')], true, true);
$s = state($nina); check('unfit -> failed', $s['rek'] === 'failed', $r);
$a = account($nina); check('the countdown starts', !empty($a['delete_at']), ['code' => 0, 'raw' => json_encode($a)]);
$m2 = call('POST', "/mcus/$m1/second-opinion", [...$mcu, 'kode_lab' => 'LAB005'])['json']['data']['id'] ?? 0;
$r = call('POST', "/mcus/$m2/result", ['hasil' => 'fit']); check('second clinic says fit', $r['code'] === 200, $r);
$s = state($nina); check('back in process', $s['rek'] !== 'failed');
$a = account($nina); check('the countdown is cancelled', $a !== null && $a['delete_at'] === null, ['code' => 0, 'raw' => json_encode($a)]);
$r = call('POST', "/candidates/$nina/account/extend"); check('Extend works again', $r['code'] === 200, $r);
$r = $login(account($nina)['email'] ?? '', $ninaTemp); check('Nina logs in', $r['code'] === 200, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Login lockout: 5 failed attempts per email per 15 minutes\n";
$lockEmail = account($nina)['email'] ?? '';
for ($i = 0; $i < 5; $i++) $login($lockEmail, "wrong$i");
$r = $login($lockEmail, $ninaTemp); check('the 6th attempt, even with the right password -> 429', $r['code'] === 429, $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
