<?php
// Turns the records of 27_endpoint_proof.php into PNG cards (one per call) with headless Chrome, plus a summary image and
// summary.md. Checks the coverage against `php artisan route:list`: a route neither called nor skipped is listed as not called.
// Usage: php tests/e2e/proof_render.php [tests/e2e/proof/<date>]   (CHROME = the browser, default: Chrome's usual path)
date_default_timezone_set('Asia/Jakarta');
$dir = rtrim($argv[1] ?? __DIR__ . '/proof/' . date('Y-m-d'), '/\\');
$data = json_decode(file_get_contents("$dir/records.json"), true);
$chrome = getenv('CHROME') ?: 'C:/Program Files/Google/Chrome/Application/chrome.exe';
@mkdir("$dir/html", 0777, true);
$profile = sys_get_temp_dir() . '/proof-chrome-profile'; // never the user's own Chrome profile

// ----- Coverage
$routes = json_decode(shell_exec('php ' . escapeshellarg(dirname(__DIR__, 2) . '/artisan') . ' route:list --path=api --json'), true) ?? [];
$norm = fn($m) => str_replace('|HEAD', '', $m);
$called = [];
foreach ($data['records'] as $i => $r) $called[$norm($r['route_method'] ?? $r['method']) . ' ' . $r['route']] = $i;
$skipped = [];
foreach ($data['skipped'] as $s) $skipped[$norm($s['method']) . ' ' . $s['route']] = $s['reason'];
$rows = []; // the summary table, in route-list order
foreach ($routes as $route) {
	$key = $norm($route['method']) . ' ' . substr($route['uri'], 4);
	if (isset($called[$key])) { $r = $data['records'][$called[$key]]; $rows[] = [$key, $r['ok'] ? 'passed' : 'failed', $r['status'], sprintf('%03d', $called[$key] + 1)]; }
	elseif (isset($skipped[$key])) $rows[] = [$key, 'skipped', '', $skipped[$key]];
	else $rows[] = [$key, 'not called', '', 'Not reached by the run.'];
}
$count = array_count_values(array_column($rows, 1));

// ----- Cards
$esc = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE);
/** Pretty JSON cut to $max lines; returns [text, visual line count]. */
function block($value, $max = 45) {
	if ($value === null) return ['(no body)', 1];
	$text = is_string($value) ? $value : json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	$lines = explode("\n", $text);
	if (count($lines) > $max) { $more = count($lines) - $max; $lines = array_slice($lines, 0, $max); $lines[] = "… $more more lines"; }
	$visual = 0;
	foreach ($lines as $l) $visual += max(1, (int) ceil(mb_strlen($l) / 118));
	return [implode("\n", $lines), $visual];
}
$css = <<<CSS
*{box-sizing:border-box}body{margin:0;background:#eef0f3;font-family:Segoe UI,Arial,sans-serif;color:#1f2328}
.card{margin:16px;background:#fff;border:1px solid #d0d7de;border-radius:8px;overflow:hidden}
.bar{display:flex;align-items:center;gap:10px;padding:12px 16px;border-bottom:1px solid #d0d7de;background:#f6f8fa}
.m{font:700 13px Consolas,monospace;padding:3px 8px;border-radius:4px;color:#fff}
.GET{background:#1a7f37}.POST{background:#bf8700}.PUT,.PATCH{background:#0969da}.DELETE{background:#cf222e}
.url{font:13px Consolas,monospace;word-break:break-all;flex:1}
.st{font:700 13px Consolas,monospace;padding:3px 8px;border-radius:4px}.ok{background:#dafbe1;color:#1a7f37}.bad{background:#ffebe9;color:#cf222e}
.meta{padding:8px 16px;font-size:12px;color:#57606a;border-bottom:1px solid #d0d7de;display:flex;flex-wrap:wrap;gap:18px}
.meta b{color:#1f2328}
h3{margin:0;padding:8px 16px 4px;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#57606a}
pre{margin:0 16px 12px;padding:10px 12px;background:#f6f8fa;border:1px solid #d8dee4;border-radius:6px;font:12.5px/17px Consolas,monospace;white-space:pre-wrap;word-break:break-all}
.foot{padding:6px 16px;font-size:11px;color:#8c959f;border-top:1px solid #d0d7de}
table{border-collapse:collapse;width:100%;font-size:12.5px}td,th{padding:4px 8px;border-bottom:1px solid #eaeef2;text-align:left;vertical-align:top}
th{background:#f6f8fa}td.k{font-family:Consolas,monospace}.passed{color:#1a7f37;font-weight:700}.failed,.not{color:#cf222e;font-weight:700}.skipped{color:#9a6700;font-weight:700}
CSS;
$jobs = [];
foreach ($data['records'] as $i => $r) {
	$n = sprintf('%03d', $i + 1);
	[$req, $reqLines] = block($r['request'], 30);
	if ($r['body'] === null && $r['bytes']) { $resp = "<file download: {$r['content_type']}, {$r['bytes']} bytes>" . ($r['disposition'] ? "\nContent-Disposition: {$r['disposition']}" : ''); $respLines = 2; }
	else [$resp, $respLines] = block($r['body']);
	$height = 70 + 52 + 34 + 30 + max(1, $reqLines) * 17 + 34 + 30 + $respLines * 17 + 30 + 20;
	$ms = $r['ms'] === null ? '' : " · {$r['ms']} ms";
	$html = "<!doctype html><meta charset=utf-8><style>$css</style><div class=card>"
		. "<div class=bar><span class='m {$r['method']}'>{$r['method']}</span><span class=url>{$esc($r['url'])}</span><span class='st " . ($r['ok'] ? 'ok' : 'bad') . "'>{$r['status']}$ms</span></div>"
		. "<div class=meta><span>Route <b>{$esc($r['route'])}</b></span><span>Auth <b>{$esc($r['auth'])}</b></span><span>Sent <b>{$r['at']}</b></span><span>Body <b>" . ($r['request'] === null ? '-' : ($r['multipart'] ? 'multipart/form-data' : 'JSON')) . "</b></span><span>Response <b>{$esc($r['content_type'] ?: '-')}</b></span></div>"
		. "<h3>Request body</h3><pre>{$esc($req)}</pre><h3>Response</h3><pre>{$esc($resp)}</pre>"
		. "<div class=foot>api-portal-recruitment · endpoint proof run {$data['date']} · #$n · response captured by tests/e2e/27_endpoint_proof.php and drawn as this card (not a screenshot of the Postman app)</div></div>";
	$slug = trim(preg_replace('/[^a-z0-9]+/i', '_', $r['route']), '_');
	file_put_contents("$dir/html/$n.html", $html);
	$jobs[] = ["$dir/html/$n.html", "$dir/{$n}_{$r['method']}_$slug.png", $height];
}

// ----- Summary
$tr = '';
foreach ($rows as [$key, $state, $code, $note]) {
	[$m, $u] = explode(' ', $key, 2);
	$cls = $state === 'not called' ? 'not' : $state;
	$tr .= "<tr><td class=k>{$esc($m)}</td><td class=k>{$esc($u)}</td><td class=$cls>$state</td><td>$code</td><td>" . ($state === 'passed' || $state === 'failed' ? "image #$note" : $esc($note)) . '</td></tr>';
}
$head = "Endpoint proof · api-portal-recruitment · {$data['date']}";
$stats = count($rows) . ' routes: ' . ($count['passed'] ?? 0) . ' passed, ' . ($count['failed'] ?? 0) . ' failed, ' . ($count['skipped'] ?? 0) . ' skipped, ' . ($count['not called'] ?? 0) . ' not called';
$summary = "<!doctype html><meta charset=utf-8><style>$css</style><div class=card><div class=bar><b>$head</b></div>"
	. "<div class=meta><span><b>$stats</b></span><span>PTK <b>{$esc($data['ptk'])}</b></span><span>Candidates <b>{$esc(implode(', ', $data['candidates']))}</b></span><span>Success cases only. Each passed route has its own image (#).</span></div>"
	. "<table><tr><th>Method</th><th>Route (/api/…)</th><th>Result</th><th>HTTP</th><th>Proof / reason</th></tr>$tr</table></div>";
file_put_contents("$dir/html/000_summary.html", $summary);
array_unshift($jobs, ["$dir/html/000_summary.html", "$dir/000_summary.png", 150 + count($rows) * 27 + (int) (array_sum(array_map(fn($r) => mb_strlen($r[3]) > 90 ? 17 : 0, $rows)))]);

$md = "# $head\n\n$stats.\n\nPTK `{$data['ptk']}`, candidates " . implode(', ', array_map(fn($c) => "`$c`", $data['candidates'])) . ".\n\n| method | route | result | HTTP | proof / reason |\n|---|---|---|---|---|\n";
foreach ($rows as [$key, $state, $code, $note]) { [$m, $u] = explode(' ', $key, 2); $md .= "| $m | `$u` | $state | $code | " . ($state === 'passed' || $state === 'failed' ? "#$note" : str_replace('|', '\|', $note)) . " |\n"; }
file_put_contents("$dir/summary.md", $md);

// ----- Screenshots, 6 at a time
$running = []; $free = range(0, 5); // slot => process; each slot has its own Chrome profile
while ($jobs || $running) {
	while ($jobs && $free) {
		[$html, $png, $h] = array_shift($jobs);
		$slot = array_pop($free);
		$cmd = '"' . $chrome . '" --headless=new --disable-gpu --hide-scrollbars --no-first-run --user-data-dir="' . $profile . $slot . '"'
			. ' --window-size=1000,' . min(16000, $h) . ' --screenshot="' . $png . '" "file:///' . str_replace('\\', '/', $html) . '"';
		$running[$slot] = proc_open($cmd, [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
	}
	foreach ($running as $slot => $p) if (!proc_get_status($p)['running']) { proc_close($p); unset($running[$slot]); $free[] = $slot; }
	usleep(100000);
}
echo "$stats\nImages and summary.md in $dir\n";
