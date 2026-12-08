<?php
// Shared setup and helpers for the end-to-end suites in this folder. They call a running api-users-new over HTTP and
// write real rows to the database it points at (the shared dummy server); every suite deletes what it created.
// Usage: E2E_PASSWORD=... php tests/e2e/01_access.php   (see README.md)
date_default_timezone_set('Asia/Jakarta');
define('BASE', rtrim(getenv('E2E_BASE_URL') ?: 'http://127.0.0.1:8125/api', '/'));
$run = date('His'); // makes the throwaway catalog codes unique per run
$pass = 0; $fail = 0; $bearer = null;

/** $auth: true = the logged-in admin's token, false = none, a string = that bearer. */
function call($method, $path, $body = null, $auth = true) {
	global $bearer;
	$ch = curl_init(BASE . $path);
	$h = ['User-Agent: PostmanRuntime/7.0', 'Accept: application/json'];
	if ($auth !== false) $h[] = 'Authorization: Bearer ' . (is_string($auth) ? $auth : $bearer);
	if ($body !== null) { $h[] = 'Content-Type: application/json'; $body = json_encode($body); }
	curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_HEADER => true]);
	if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
	$raw = curl_exec($ch);
	$content = substr($raw, curl_getinfo($ch, CURLINFO_HEADER_SIZE));
	return ['code' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'json' => json_decode($content, true), 'raw' => $content];
}
function check($label, $ok, $r = null) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	$extra = (!$ok && $r) ? '  -> ' . $r['code'] . ' ' . substr($r['raw'], 0, 400) : '';
	echo ($ok ? '  PASS ' : '  FAIL ') . $label . $extra . "\n";
}
/** Logs in as hris_web; returns the login response. */
function login($nik, $password) {
	return call('POST', '/login', ['nik' => $nik, 'password' => $password, 'app_name' => 'hris_web', 'notification_id' => ''], false);
}
function summary() {
	global $pass, $fail;
	echo "\n$pass passed, $fail failed\n";
	exit($fail ? 1 : 0);
}
