<?php
// Recruitment process templates (spec 2026-10-22-recruitment-process-template-design.md, phase 1): the template rules (onboarding
// last and alone, a form once, document administration not a step, stage numbers compacted), generated kodes, slot links by
// tanggal_efektif (no past dates, one per slot and date, the general template as the fallback, a future link not applied yet,
// cancelling only a future link), the slot picker, the preview, a PTK getting and keeping its template, the frozen template
// (steps 409, rename OK, delete 409), duplicate, delete rules. Files a PTK on slot 77 like suite 20 (needs fixtures/ptk_approvers.sql
// and approval_chain.sql); links slots 77, 1 and 2 and the general template. At the end it removes the links it made and cancels
// its PTK with SQL, so it can run again; the templates a PTK used stay.
// Usage: php tests/e2e/23_recruitment_template.php <login.json>
require __DIR__ . '/bootstrap.php';

// a new connection each time: the dummy server drops idle ones while the suite waits on HTTP calls
function db(): PDO {
	$env = [];
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^([A-Z_]+)=(.*)$/', trim($line), $m)) $env[$m[1]] = trim($m[2], "\"'");
	}
	return new PDO("mysql:host={$env['DB_HOST']};port=" . ($env['DB_PORT'] ?? 3306) . ';charset=utf8mb4', $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
function prefix(): string {
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) if (preg_match('/^DB_PREFIX=(.*)$/', trim($line), $m)) return trim($m[1], "\"'");
	return '';
}
function dbRows(string $sql, array $args = []): array {
	$s = db()->prepare($sql); $s->execute($args);
	return $s->fetchAll(PDO::FETCH_ASSOC);
}
$t = prefix() . 'talent_recruitment';
$today = date('Y-m-d'); $tomorrow = date('Y-m-d', strtotime('+1 day'));
$slotPtk = 77; $slotA = 1; $slotB = 2;
$madeLinks = [];

// links of its slots from today on, left by an earlier run or by the other suites (pick() links slot 77), would make the link
// checks 409: they are test fixtures, removed first
db()->prepare("DELETE FROM $t.mst_recruitment_template_so_detail WHERE id_struktur_organisasi_detail IN (?, ?, ?) AND tanggal_efektif >= CURDATE()")->execute([$slotA, $slotB, $slotPtk]);
$hadGeneral = (int) dbRows("SELECT COUNT(*) c FROM $t.mst_recruitment_template_so_detail WHERE id_struktur_organisasi_detail IS NULL AND tanggal_efektif <= CURDATE()")[0]['c'] > 0;
db()->prepare("UPDATE $t.trn_talent_request r SET canceled_at = NOW(), canceled_by = '2099200001' WHERE id_struktur_organisasi_detail = ? AND canceled_at IS NULL
	AND (SELECT COUNT(*) FROM $t.trn_talent_request_approver ap WHERE ap.kode_talent_request = r.kode AND ap.approved_at IS NOT NULL) < 2")->execute([$slotPtk]);

$steps = [
	['tahapan' => 'screening', 'urutan' => 10, 'forms' => ['profile_form']],
	['tahapan' => 'interview', 'urutan' => 20, 'forms' => ['application_form']],
	['tahapan' => 'psychotest', 'urutan' => 30],
	['tahapan' => 'technical_test', 'urutan' => 30, 'forms' => ['administration_form']],
	['tahapan' => 'offering', 'urutan' => 40, 'forms' => ['cnb_form']],
	['tahapan' => 'onboarding', 'urutan' => 50],
];
$simple = [['tahapan' => 'interview', 'urutan' => 1], ['tahapan' => 'onboarding', 'urutan' => 2]];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== The template rules (400)\n";
$r = call('POST', '/recruitment-templates', []); check('an empty body -> 400 (nama, steps)', $r['code'] === 400 && isset($r['json']['data']['nama'], $r['json']['data']['steps']), $r);
$r = call('POST', '/recruitment-templates', ['nama' => "E2E $run", 'steps' => [['tahapan' => 'interview', 'urutan' => 1], ['tahapan' => 'mcu', 'urutan' => 2]]]);
check('no onboarding -> 400', $r['code'] === 400 && str_contains(json_encode($r['json']['data'] ?? []), 'onboarding'), $r);
$r = call('POST', '/recruitment-templates', ['nama' => "E2E $run", 'steps' => [['tahapan' => 'interview', 'urutan' => 2], ['tahapan' => 'onboarding', 'urutan' => 1]]]);
check('onboarding before another step -> 400', $r['code'] === 400, $r);
$r = call('POST', '/recruitment-templates', ['nama' => "E2E $run", 'steps' => [['tahapan' => 'interview', 'urutan' => 1], ['tahapan' => 'mcu', 'urutan' => 2], ['tahapan' => 'onboarding', 'urutan' => 2]]]);
check('onboarding in parallel with another step -> 400', $r['code'] === 400, $r);
$r = call('POST', '/recruitment-templates', ['nama' => "E2E $run", 'steps' => [['tahapan' => 'onboarding', 'urutan' => 1]]]);
check('onboarding alone, no stage before it -> 400', $r['code'] === 400, $r);
$r = call('POST', '/recruitment-templates', ['nama' => "E2E $run", 'steps' => [['tahapan' => 'interview', 'urutan' => 1, 'forms' => ['cnb_form']], ['tahapan' => 'onboarding', 'urutan' => 2, 'forms' => ['cnb_form']]]]);
check('the same form on two steps -> 400', $r['code'] === 400 && str_contains(json_encode($r['json']['data'] ?? []), 'one step'), $r);
$r = call('POST', '/recruitment-templates', ['nama' => "E2E $run", 'steps' => [['tahapan' => 'document_administration', 'urutan' => 1], ['tahapan' => 'onboarding', 'urutan' => 2]]]);
check('document administration is not a step -> 400', $r['code'] === 400, $r);
$r = call('POST', '/recruitment-templates', ['nama' => "E2E $run", 'steps' => [['tahapan' => 'interview', 'urutan' => 1], ['tahapan' => 'interview', 'urutan' => 2], ['tahapan' => 'onboarding', 'urutan' => 3]]]);
check('the same step twice -> 400', $r['code'] === 400, $r);
$r = call('POST', '/recruitment-templates', ['nama' => "E2E $run", 'steps' => [['tahapan' => 'interview', 'urutan' => 1, 'forms' => ['passport']], ['tahapan' => 'onboarding', 'urutan' => 2]]]);
check('an unknown form -> 400', $r['code'] === 400, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Create, read, edit\n";
$r = call('POST', '/recruitment-templates', ['nama' => "E2E Staff $run", 'steps' => $steps]); $a = $r['json']['data'] ?? []; $kodeA = $a['kode'] ?? '';
check('template created with a generated kode RTPnnn', $r['code'] === 200 && preg_match('/^RTP\d{3,}$/', $kodeA) === 1, $r);
$stages = $a['stages'] ?? [];
check('five stages, numbered 1..5 (10, 20, 30, 40, 50 compacted)', array_column($stages, 'urutan') === [1, 2, 3, 4, 5], $r);
check('stage 3 holds psychotest and technical test in parallel', array_column($stages[2]['steps'] ?? [], 'tahapan') === ['technical_test', 'psychotest'], $r);
check('the forms sit on their steps', ($stages[0]['steps'][0]['forms'] ?? []) === ['profile_form'] && ($stages[3]['steps'][0]['forms'] ?? []) === ['cnb_form']
	&& ($stages[2]['steps'][0]['forms'] ?? []) === ['administration_form'] && ($stages[2]['steps'][1]['forms'] ?? null) === [], $r);
check('onboarding is the last stage, alone', array_column($stages[4]['steps'] ?? [], 'tahapan') === ['onboarding'], $r);
check('not used yet, no PTK, active', ($a['digunakan'] ?? null) === false && ($a['jumlah_ptk'] ?? null) === 0 && ($a['aktif'] ?? null) === true, $r);
$nik = $a['created_by'] ?? '';
check('created_by / updated_by are the login (a NIK)', preg_match('/^\d{10}$/', $nik) === 1 && ($a['updated_by'] ?? '') === $nik, $r);
$rows = dbRows("SELECT s.kode, s.created_by, f.kode fkode, f.kode_template FROM $t.mst_recruitment_template_step s LEFT JOIN $t.mst_recruitment_template_step_form f ON f.kode_template_step = s.kode WHERE s.kode_template = ?", [$kodeA]);
check('steps and forms have generated kodes (RTSnnn, RTFnnn) and audit columns', $rows && !array_filter($rows, fn($x) => !preg_match('/^RTS\d{3,}$/', $x['kode']) || $x['created_by'] !== $nik || ($x['fkode'] !== null && !preg_match('/^RTF\d{3,}$/', $x['fkode']))), ['code' => 0, 'raw' => json_encode($rows)]);

$r = call('GET', "/recruitment-templates/$kodeA"); check('GET one: same stages, no slot links yet', $r['code'] === 200 && ($r['json']['data']['stages'] ?? null) === $stages && ($r['json']['data']['slots'] ?? null) === [], $r);
$r = call('GET', '/recruitment-templates/RTP999999'); check('an unknown kode -> 404', $r['code'] === 404, $r);
$r = call('GET', "/recruitment-templates?search=" . urlencode("E2E Staff $run")); check('the list finds it by name, with meta', ($r['json']['data'][0]['kode'] ?? '') === $kodeA && isset($r['json']['meta']['total']), $r);
$r = call('GET', '/recruitment-templates/dropdown'); check('the dropdown has it (kode, nama)', in_array($kodeA, array_column($r['json']['data'] ?? [], 'kode'), true), $r);
$r = call('PATCH', "/recruitment-templates/$kodeA", ['steps' => [...$steps, ['tahapan' => 'mcu', 'urutan' => 45]]]);
check('an unused template may change its steps: MCU added between offering and onboarding', $r['code'] === 200 && array_column($r['json']['data']['stages'][4]['steps'] ?? [], 'tahapan') === ['mcu'] && count($r['json']['data']['stages'] ?? []) === 6, $r);

$r = call('POST', '/recruitment-templates', ['nama' => "E2E General $run", 'steps' => $simple]); $kodeG = $r['json']['data']['kode'] ?? '';
check('a second template for the general fallback', $r['code'] === 200 && $kodeG !== '' && $kodeG !== $kodeA, $r);
$r = call('POST', '/recruitment-templates', ['nama' => "E2E Next $run", 'steps' => $simple]); $kodeN = $r['json']['data']['kode'] ?? '';
$r = call('POST', '/recruitment-templates', ['nama' => "E2E Off $run", 'aktif' => false, 'steps' => $simple]); $kodeOff = $r['json']['data']['kode'] ?? '';
check('an inactive one', $r['code'] === 200 && ($r['json']['data']['aktif'] ?? null) === false, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Slot links by tanggal_efektif\n";
if (!$hadGeneral) {
	$r = call('GET', "/recruitment-templates/preview?id_struktur_organisasi_detail=$slotB"); check('no link and no general template -> preview 404', $r['code'] === 404, $r);
	$r = call('GET', "/talent-requests/prefill?id_struktur_organisasi_detail=$slotPtk"); check('prefill: recruitment_process is null', $r['code'] === 200 && array_key_exists('recruitment_process', $r['json']['data'] ?? []) && $r['json']['data']['recruitment_process'] === null, $r);
} else {
	echo "        (a general template is already linked on the server: the no-template checks are skipped)\n";
}
$r = call('POST', "/recruitment-templates/$kodeA/slots", ['id_struktur_organisasi_detail' => [$slotA], 'tanggal_efektif' => date('Y-m-d', strtotime('-1 day'))]);
check('a past date -> 400', $r['code'] === 400 && isset($r['json']['data']['tanggal_efektif']), $r);
$r = call('POST', "/recruitment-templates/$kodeA/slots", ['tanggal_efektif' => $today]); check('neither slots nor umum -> 400', $r['code'] === 400, $r);
$r = call('POST', "/recruitment-templates/$kodeA/slots", ['id_struktur_organisasi_detail' => [99999999], 'tanggal_efektif' => $today]); check('an unknown slot -> 400', $r['code'] === 400, $r);
$r = call('POST', "/recruitment-templates/$kodeOff/slots", ['id_struktur_organisasi_detail' => [$slotA], 'tanggal_efektif' => $today]); check('an inactive template gets no links -> 409', $r['code'] === 409, $r);

$r = call('POST', "/recruitment-templates/$kodeA/slots", ['id_struktur_organisasi_detail' => [$slotA, $slotPtk], 'tanggal_efektif' => $today]);
check('slots 1 and 77 use template A from today', $r['code'] === 200 && count($r['json']['data'] ?? []) === 2, $r);
foreach ($r['json']['data'] ?? [] as $link) { $madeLinks[] = $link['kode']; }
check('the links have generated kodes RTLnnn and are in force', !array_filter($r['json']['data'] ?? [1], fn($x) => !preg_match('/^RTL\d{3,}$/', $x['kode'] ?? '') || ($x['status'] ?? '') !== 'in_force'), $r);
$r = call('POST', "/recruitment-templates/$kodeG/slots", ['id_struktur_organisasi_detail' => [$slotA], 'tanggal_efektif' => $today]);
check('slot 1 again on the same date (another template) -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', "slot $slotA"), $r);
$r = call('POST', "/recruitment-templates/$kodeG/slots", ['umum' => true, 'tanggal_efektif' => $today]);
$generalToday = $r['code'] === 200;
if ($generalToday) { foreach ($r['json']['data'] ?? [] as $link) if ($link['umum']) $madeLinks[] = $link['kode']; }
check('template G is the general template from today', $generalToday || $hadGeneral, $r);
if ($generalToday) {
	$r = call('POST', "/recruitment-templates/$kodeA/slots", ['umum' => true, 'tanggal_efektif' => $today]);
	check('a second general template on the same date -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'general'), $r);
}
$r = call('POST', "/recruitment-templates/$kodeN/slots", ['id_struktur_organisasi_detail' => [$slotA], 'tanggal_efektif' => $tomorrow]);
check('slot 1 moves to template N from tomorrow', $r['code'] === 200 && ($r['json']['data'][0]['status'] ?? '') === 'scheduled', $r);
$futureLink = $r['json']['data'][0]['kode'] ?? ''; $madeLinks[] = $futureLink;

$r = call('GET', "/recruitment-templates/preview?id_struktur_organisasi_detail=$slotA"); check('preview slot 1 today: still A (the move starts tomorrow)', $r['code'] === 200 && ($r['json']['data']['kode'] ?? '') === $kodeA, $r);
if ($generalToday) {
	$r = call('GET', "/recruitment-templates/preview?id_struktur_organisasi_detail=$slotB"); check('preview slot 2 (no link): the general template G', $r['code'] === 200 && ($r['json']['data']['kode'] ?? '') === $kodeG, $r);
	$r = call('GET', '/recruitment-templates/preview'); check('preview with no slot: the general template', ($r['json']['data']['kode'] ?? '') === $kodeG, $r);
}
$r = call('GET', '/recruitment-templates/preview?id_struktur_organisasi_detail=abc'); check('a non-numeric slot -> 400', $r['code'] === 400, $r);

$r = call('GET', '/recruitment-templates/slots?per_page=100'); $rows = collect_slots($r['json']['data'] ?? []);
function collect_slots(array $rows): array { $out = []; foreach ($rows as $row) $out[$row['id']] = $row; return $out; }
$s1 = $rows[$slotA] ?? [];
check('slot picker: slot 1 with template A today and N from tomorrow', ($s1['template']['kode'] ?? '') === $kodeA && ($s1['template_berikutnya']['kode'] ?? '') === $kodeN && ($s1['template_berikutnya']['tanggal_efektif'] ?? '') === $tomorrow, $r);
check('slot picker: position, department, location and grade group keys', array_key_exists('posisi', $s1) && array_key_exists('department', $s1) && array_key_exists('lokasi', $s1) && array_key_exists('grup_tingkat_jabatan', $s1), $r);
if ($generalToday) check('slot picker: slot 2 has no template of its own and shows the general one', array_key_exists('template', $rows[$slotB] ?? []) && $rows[$slotB]['template'] === null && ($rows[$slotB]['template_umum']['kode'] ?? '') === $kodeG, $r);

$r = call('DELETE', "/recruitment-templates/$kodeA/slots/{$madeLinks[0]}"); check('cancelling a link that already started -> 409 (it is history)', $r['code'] === 409, $r);
$r = call('DELETE', "/recruitment-templates/$kodeA/slots/$futureLink"); check("another template's link -> 404", $r['code'] === 404, $r);
$r = call('DELETE', "/recruitment-templates/$kodeN/slots/$futureLink"); check('cancelling the future link -> 200', $r['code'] === 200 && ($r['json']['data'] ?? null) === [], $r);
$madeLinks = array_values(array_diff($madeLinks, [$futureLink]));
$r = call('GET', "/recruitment-templates/$kodeA"); check('template A shows its two links', count($r['json']['data']['slots'] ?? []) === 2, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== A PTK gets its template and keeps it; the template freezes\n";
$r = call('GET', "/talent-requests/prefill?id_struktur_organisasi_detail=$slotPtk"); check('prefill of slot 77: the read-only process of template A', ($r['json']['data']['recruitment_process']['kode'] ?? '') === $kodeA && count($r['json']['data']['recruitment_process']['stages'] ?? []) === 6, $r);
$r = call('POST', '/talent-requests', [
	'id_struktur_organisasi_detail' => $slotPtk, 'tanggal_dibutuhkan' => date('Y-m-d', strtotime('+30 days')),
	'kategori_kebutuhan' => 'penambahan', 'alasan_kebutuhan' => 'posisi_baru', 'alasan_permohonan' => '[E2E] recruitment template suite',
	'kode_tipe_karyawan' => 'PMN', 'is_dianggarkan' => true, 'is_rahasia' => false, 'is_diiklankan' => true, 'pengalaman_minimum_tahun' => 2,
]); $ptk = $r['json']['data']['kode'] ?? '';
check('PTK filed on slot 77', $r['code'] === 200 && $ptk !== '', $r);
check('its detail carries template A as recruitment_process', ($r['json']['data']['recruitment_process']['kode'] ?? '') === $kodeA, $r);
check('stored: kode_recruitment_template = A', (dbRows("SELECT kode_recruitment_template k FROM $t.trn_talent_request WHERE kode = ?", [$ptk])[0]['k'] ?? '') === $kodeA);

$r = call('GET', "/recruitment-templates/$kodeA"); check('A is now used by 1 PTK', ($r['json']['data']['digunakan'] ?? null) === true && ($r['json']['data']['jumlah_ptk'] ?? 0) === 1, $r);
$r = call('PATCH', "/recruitment-templates/$kodeA", ['steps' => $simple]); check('changing the steps of a used template -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'Duplicate'), $r);
$r = call('PATCH', "/recruitment-templates/$kodeA", ['nama' => "E2E Staff renamed $run"]); check('renaming it is still allowed', $r['code'] === 200 && ($r['json']['data']['nama'] ?? '') === "E2E Staff renamed $run", $r);
$r = call('DELETE', "/recruitment-templates/$kodeA"); check('deleting a used template -> 409', $r['code'] === 409, $r);
$r = call('GET', "/talent-requests/$ptk"); check('the PTK still shows the six stages of A', count($r['json']['data']['recruitment_process']['stages'] ?? []) === 6, $r);

$r = call('POST', "/recruitment-templates/$kodeA/duplicate", ['nama' => "E2E Staff v2 $run"]); $kodeCopy = $r['json']['data']['kode'] ?? '';
check('duplicate: a new kode with the same stages, unused, active, no links', $r['code'] === 200 && $kodeCopy !== $kodeA && ($r['json']['data']['stages'] ?? null) == (call('GET', "/recruitment-templates/$kodeA")['json']['data']['stages'] ?? 'x')
	&& ($r['json']['data']['digunakan'] ?? null) === false && ($r['json']['data']['aktif'] ?? null) === true, $r);
$r = call('PATCH', "/recruitment-templates/$kodeCopy", ['steps' => $simple]); check('the copy can be edited', $r['code'] === 200 && count($r['json']['data']['stages'] ?? []) === 2, $r);
$r = call('POST', "/recruitment-templates/$kodeA/duplicate"); $kodeCopy2 = $r['json']['data']['kode'] ?? '';
check('duplicate without a name: "<name> (copy)"', $r['code'] === 200 && ($r['json']['data']['nama'] ?? '') === "E2E Staff renamed $run (copy)", $r);

// a new link moves the slot for later PTKs; the filed one keeps A
$r = call('POST', "/recruitment-templates/$kodeCopy/slots", ['id_struktur_organisasi_detail' => [$slotPtk], 'tanggal_efektif' => $tomorrow]);
check('slot 77 moves to the copy from tomorrow (allowed while its PTK is open)', $r['code'] === 200, $r);
$madeLinks[] = $r['json']['data'][0]['kode'] ?? '';
$r = call('GET', "/talent-requests/$ptk"); check('the filed PTK keeps template A', ($r['json']['data']['recruitment_process']['kode'] ?? '') === $kodeA, $r);

echo "\n=== Delete rules\n";
$r = call('DELETE', "/recruitment-templates/$kodeCopy"); check('a template with a link -> 409', $r['code'] === 409, $r);
$r = call('DELETE', "/recruitment-templates/$kodeCopy2"); check('an unused template with no links -> deleted', $r['code'] === 200, $r);
$r = call('GET', "/recruitment-templates/$kodeCopy2"); check('...and gone (404)', $r['code'] === 404, $r);
check('its steps and forms went with it', (int) dbRows("SELECT COUNT(*) c FROM $t.mst_recruitment_template_step WHERE kode_template = ?", [$kodeCopy2])[0]['c'] === 0);

// ---------------------------------------------------------------------------------------------------------------
// clean-up: our links, our PTK, the templates nobody uses
db()->prepare("UPDATE $t.trn_talent_request SET canceled_at = NOW(), canceled_by = '2099200001' WHERE kode = ?")->execute([$ptk]);
foreach (array_filter($madeLinks) as $link) db()->prepare("DELETE FROM $t.mst_recruitment_template_so_detail WHERE kode = ?")->execute([$link]);
foreach ([$kodeG, $kodeN, $kodeOff, $kodeCopy] as $kode) if ($kode) call('DELETE', "/recruitment-templates/$kode");
echo "        clean-up: removed " . count(array_filter($madeLinks)) . " links, cancelled $ptk\n";

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
