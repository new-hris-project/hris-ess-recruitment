<?php
// Filing a PTK in this API: GET /talent-requests/prefill (the form's starting text from mst_posisi_detail) and POST /talent-requests
// (checks, approvers snapshot, languages, texts stored as edited, headcount fixed at 1, replacement flow), plus the new fields on
// GET /talent-requests/{kode}. Slot 77 = position JD000 (three master rows), under slot 15 whose two holders are its approvers;
// 9900000004 holds slots 25, 15 and 77. Needs tests/e2e/fixtures/ptk_approvers.sql and approval_chain.sql. The PTKs it files are
// cancelled again with SQL (a pending PTK blocks the slot), so the suite can run again; the PTKs stay in the table.
// Usage: php tests/e2e/20_ptk_create.php <login.json>
require __DIR__ . '/bootstrap.php';

function db(): PDO {
	static $pdo;
	if ($pdo) return $pdo;
	$env = [];
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^([A-Z_]+)=(.*)$/', trim($line), $m)) $env[$m[1]] = trim($m[2], "\"'");
	}
	return $pdo = new PDO("mysql:host={$env['DB_HOST']};port=" . ($env['DB_PORT'] ?? 3306) . ';charset=utf8mb4', $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
function prefix(): string {
	foreach (file(__DIR__ . '/../../.env', FILE_IGNORE_NEW_LINES) as $line) if (preg_match('/^DB_PREFIX=(.*)$/', trim($line), $m)) return trim($m[1], "\"'");
	return '';
}
/** Cancels every PTK still waiting on the slot, so the next one can be filed. */
function freeSlot(int $slot): void {
	$t = prefix() . 'talent_recruitment';
	db()->prepare("UPDATE $t.trn_talent_request r SET canceled_at = NOW(), canceled_by = '2099200001' WHERE id_struktur_organisasi_detail = ? AND canceled_at IS NULL
		AND (SELECT COUNT(*) FROM $t.trn_talent_request_approver ap WHERE ap.kode_talent_request = r.kode AND ap.approved_at IS NOT NULL) < 2")->execute([$slot]);
}
function dbRow(string $sql, array $args = []): array {
	$s = db()->prepare($sql); $s->execute($args);
	return $s->fetchAll(PDO::FETCH_ASSOC);
}
$t = prefix() . 'talent_recruitment';
$slot = 77;
freeSlot($slot);

$form = fn(array $extra = []) => [
	'id_struktur_organisasi_detail' => $slot, 'tanggal_dibutuhkan' => date('Y-m-d', strtotime('+30 days')),
	'kategori_kebutuhan' => 'penambahan', 'alasan_kebutuhan' => 'posisi_baru', 'alasan_permohonan' => '[E2E] PTK create suite',
	'kode_tipe_karyawan' => 'PMN', 'is_dianggarkan' => true, 'is_rahasia' => false, 'is_diiklankan' => true, 'pengalaman_minimum_tahun' => 2,
	...$extra,
];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Prefill: the form's starting text from the master\n";
$r = call('GET', "/talent-requests/prefill?id_struktur_organisasi_detail=$slot"); $p = $r['json']['data'] ?? [];
check('slot 77: position JD000 and the three texts', $r['code'] === 200 && ($p['posisi_kode'] ?? '') === 'JD000' && $p['deskripsi_pekerjaan'] && $p['kompetensi_wajib'] && $p['kompetensi_tambahan'], $r);
check('the description is main then job description of the master rows', str_starts_with($p['deskripsi_pekerjaan'] ?? '', $p['uraian_pekerjaan'][0]['main_desc'] ?? "\0"), $r);
check('must-have = General / Core / Managerial / Teknikal blocks, nice-to-have = Sertifikasi', str_starts_with($p['kompetensi_wajib'] ?? '', 'General:') && str_starts_with($p['kompetensi_tambahan'] ?? '', 'Sertifikasi:')
	&& !str_contains($p['kompetensi_wajib'] ?? '', 'Sertifikasi') && !str_contains($p['kompetensi_tambahan'] ?? '', 'General'), $r);
check('the raw master rows come with it (three, for a reset)', count($p['uraian_pekerjaan'] ?? []) === 3, $r);
$r = call('GET', '/talent-requests/prefill?id_struktur_organisasi_detail=22'); $q = $r['json']['data'] ?? [];
check('a position without master text: three nulls and no rows', $r['code'] === 200 && $q['deskripsi_pekerjaan'] === null && $q['kompetensi_wajib'] === null && $q['kompetensi_tambahan'] === null && $q['uraian_pekerjaan'] === [], $r);
$r = call('GET', '/talent-requests/prefill'); check('no slot -> 400', $r['code'] === 400, $r);
$r = call('GET', '/talent-requests/prefill?id_struktur_organisasi_detail=99999999'); check('unknown slot -> 404', $r['code'] === 404, $r);
$r = call('GET', '/talent-requests/prefill?nik_digantikan=9900000004'); check('a replacement by a person who holds several slots -> 422 asking for the slot', $r['code'] === 422 && str_contains($r['json']['message'] ?? '', 'id_struktur_organisasi_detail'), $r);
$r = call('GET', "/talent-requests/prefill?nik_digantikan=9900000004&id_struktur_organisasi_detail=$slot");
check('with the slot he holds -> the same text', $r['code'] === 200 && ($r['json']['data']['kompetensi_wajib'] ?? '') === $p['kompetensi_wajib'], $r);
$r = call('GET', '/talent-requests/prefill?nik_digantikan=2099200001'); check('a person who holds no position -> 422', $r['code'] === 422, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Validation (400) and the slot checks\n";
$r = call('POST', '/talent-requests', []); check('an empty body -> 400', $r['code'] === 400 && isset($r['json']['data']['tanggal_dibutuhkan']), $r);
$r = call('POST', '/talent-requests', $form(['kategori_kebutuhan' => 'penggantian'])); check('the two reason fields must agree -> 400', $r['code'] === 400 && isset($r['json']['data']['kategori_kebutuhan']), $r);
$r = call('POST', '/talent-requests', $form(['alasan_kebutuhan' => 'penggantian', 'kategori_kebutuhan' => 'penggantian'])); check('a replacement needs nik_digantikan and the why -> 400', $r['code'] === 400 && isset($r['json']['data']['nik_digantikan']) && isset($r['json']['data']['keterangan_penggantian']), $r);
$r = call('POST', '/talent-requests', $form(['tanggal_dibutuhkan' => date('Y-m-d', strtotime('-1 day'))])); check('a needed date in the past -> 400', $r['code'] === 400 && isset($r['json']['data']['tanggal_dibutuhkan']), $r);
$r = call('POST', '/talent-requests', $form(['kode_tipe_karyawan' => 'PRB'])); check('a kind of hire outside PMN/CON/TRN/MHS -> 400', $r['code'] === 400 && isset($r['json']['data']['kode_tipe_karyawan']), $r);
$r = call('POST', '/talent-requests', $form(['usia_min' => 40, 'usia_maks' => 30])); check('maximum age below minimum age -> 400', $r['code'] === 400 && isset($r['json']['data']['usia_maks']), $r);
$r = call('POST', '/talent-requests', $form(['bahasa' => [['bahasa' => 'Klingon', 'level_tertulis' => 'dasar', 'level_lisan' => 'dasar']]])); check('an unknown language -> 400', $r['code'] === 400, $r);
$r = call('POST', '/talent-requests', $form(['bahasa' => [['bahasa' => 'English', 'level_tertulis' => 'dasar']]])); check('a language needs both levels -> 400', $r['code'] === 400, $r);
$r = call('POST', '/talent-requests', $form(['bahasa' => [['bahasa' => 'English', 'level_tertulis' => 'dasar', 'level_lisan' => 'mahir'], ['bahasa' => 'English', 'level_tertulis' => 'dasar', 'level_lisan' => 'mahir']]])); check('the same language twice -> 400', $r['code'] === 400, $r);
$r = call('POST', '/talent-requests', $form(['id_struktur_organisasi_detail' => null])); check('a new position without a slot -> 400', $r['code'] === 400 && isset($r['json']['data']['id_struktur_organisasi_detail']), $r);
$r = call('POST', '/talent-requests', $form(['id_struktur_organisasi_detail' => 25])); check('a full slot (2 of 2 seats) -> 422', $r['code'] === 422 && str_contains($r['json']['message'] ?? '', 'free seat'), $r);
$r = call('POST', '/talent-requests', $form(['id_struktur_organisasi_detail' => 4])); check('a vacant slot without two approvers above it -> 422', $r['code'] === 422 && str_contains($r['json']['message'] ?? '', 'approvers'), $r);
$r = call('POST', '/talent-requests', $form(['id_struktur_organisasi_detail' => 22])); check('a slot with a PTK waiting for approval -> 409 naming it', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'PTK'), $r);
echo "        nothing was written by the failed calls: " . dbRow("SELECT COUNT(*) c FROM $t.trn_talent_request WHERE alasan_permohonan = '[E2E] PTK create suite'")[0]['c'] . " rows so far\n";

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== A new position, the texts edited from the prefill\n";
$wajib = $p['kompetensi_wajib'] . "\n4. Bersedia lembur"; $desk = "Teks sendiri dari pemohon\n" . $p['deskripsi_pekerjaan'];
$r = call('POST', '/talent-requests', $form([
	'jumlah_kebutuhan' => 5, 'durasi_bulan' => 12, 'deskripsi_pekerjaan' => $desk, 'kompetensi_wajib' => $wajib, 'kompetensi_tambahan' => $p['kompetensi_tambahan'],
	'pendidikan_minimum' => 'D4/S1', 'jurusan' => 'Sistem Informasi', 'status_pernikahan' => 'tidak_ditentukan', 'usia_min' => 21, 'usia_maks' => 35,
	'preferensi_industri' => 'Teknologi', 'informasi_lain' => 'Penempatan di kantor pusat',
	'bahasa' => [['bahasa' => 'English', 'level_tertulis' => 'menengah', 'level_lisan' => 'dasar'], ['bahasa' => 'Mandarin', 'level_tertulis' => 'tidak_perlu', 'level_lisan' => 'tidak_perlu']],
])); $d = $r['json']['data'] ?? []; $kode = $d['kode'] ?? '';
check('PTK created', $r['code'] === 200 && preg_match('/^PTK\d{6}\d{4}$/', $kode) === 1, $r);
check('headcount is 1 whatever was sent', ($d['jumlah_kebutuhan'] ?? null) === 1, $r);
check('waiting for approval, 0 of 2, with its two approvers (the holders of slot 15)', ($d['status'] ?? '') === 'waiting_approval' && ($d['approvals'] ?? []) === ['approved' => 0, 'required' => 2]
	&& count($d['approvers'] ?? []) === 2 && array_column($d['approvers'] ?? [], 'nik') === ['9900000004', '9900000002'], $r);
check('the texts are stored as edited, not replaced by the master', ($d['deskripsi_pekerjaan'] ?? '') === $desk && ($d['kompetensi_wajib'] ?? '') === $wajib && ($d['kompetensi_tambahan'] ?? '') === $p['kompetensi_tambahan'], $r);
check('the live master is still next to it, unchanged', count($d['uraian_pekerjaan'] ?? []) === 3 && ($d['uraian_pekerjaan'][0]['main_desc'] ?? '') === $p['uraian_pekerjaan'][0]['main_desc'], $r);
check('the form fields come back', ($d['tipe_karyawan']['kode'] ?? '') === 'PMN' && $d['durasi_bulan'] === 12 && $d['pendidikan_minimum'] === 'D4/S1' && $d['jurusan'] === 'Sistem Informasi'
	&& $d['pengalaman_minimum_tahun'] == 2 && $d['usia_min'] === 21 && $d['usia_maks'] === 35 && $d['is_dianggarkan'] === true && $d['is_rahasia'] === false && $d['is_diiklankan'] === true
	&& $d['preferensi_industri'] === 'Teknologi' && $d['informasi_lain'] === 'Penempatan di kantor pusat' && $d['digantikan'] === null, $r);
check('two languages with both levels', ($d['bahasa'] ?? []) === [['bahasa' => 'English', 'level_tertulis' => 'menengah', 'level_lisan' => 'dasar'], ['bahasa' => 'Mandarin', 'level_tertulis' => 'tidak_perlu', 'level_lisan' => 'tidak_perlu']], $r);
check('the slot, position and requester', ($d['posisi']['kode'] ?? '') === 'JD000' && !empty($d['requester']['nik']), $r);
$r = call('GET', "/talent-requests/$kode"); check('GET /talent-requests/{kode} returns the same', $r['code'] === 200 && ($r['json']['data']['kompetensi_wajib'] ?? '') === $wajib && count($r['json']['data']['bahasa'] ?? []) === 2, $r);
$row = dbRow("SELECT jumlah_kebutuhan, aktif, kategori_kebutuhan, alasan_kebutuhan, nik_digantikan, created_by FROM $t.trn_talent_request WHERE kode = ?", [$kode])[0] ?? [];
check('stored: headcount 1, active, penambahan / posisi_baru, no person replaced', ($row['jumlah_kebutuhan'] ?? 0) == 1 && ($row['aktif'] ?? 0) == 1 && ($row['kategori_kebutuhan'] ?? '') === 'penambahan' && ($row['alasan_kebutuhan'] ?? '') === 'posisi_baru' && $row['nik_digantikan'] === null, $r);
check('two approver rows, none approved yet', dbRow("SELECT COUNT(*) c FROM $t.trn_talent_request_approver WHERE kode_talent_request = ? AND approved_at IS NULL", [$kode])[0]['c'] == 2, $r);
$r = call('GET', "/talent-requests/prefill?id_struktur_organisasi_detail=$slot"); check('the master is untouched by the edit: prefill gives the same text', ($r['json']['data']['kompetensi_wajib'] ?? '') === $p['kompetensi_wajib'], $r);
$r = call('GET', "/talent-requests?text=$kode"); check('the PTK is in the list as waiting_approval', ($r['json']['data'][0]['kode'] ?? '') === $kode && ($r['json']['data'][0]['status'] ?? '') === 'waiting_approval', $r);

echo "\n=== A second PTK for the slot while the first waits\n";
$r = call('POST', '/talent-requests', $form()); check('-> 409 naming the first', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', $kode), $r);
$r = call('POST', '/talent-requests', $form(['alasan_kebutuhan' => 'penggantian', 'kategori_kebutuhan' => 'penggantian', 'nik_digantikan' => '9900000004', 'keterangan_penggantian' => 'resign']));
check('a replacement for the same slot is blocked too -> 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', $kode), $r);
freeSlot($slot);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== A replacement: the slot comes from the person leaving\n";
$rep = fn(array $extra = []) => $form([
	'id_struktur_organisasi_detail' => null, 'alasan_kebutuhan' => 'penggantian', 'kategori_kebutuhan' => 'penggantian', 'nik_digantikan' => '9900000004',
	'keterangan_penggantian' => 'resign', 'tanggal_terakhir_bekerja' => date('Y-m-d', strtotime('+20 days')), ...$extra,
]);
$r = call('POST', '/talent-requests', $rep()); check('he holds two slots and none was named -> 422', $r['code'] === 422 && str_contains($r['json']['message'] ?? '', 'several'), $r);
$r = call('POST', '/talent-requests', $rep(['id_struktur_organisasi_detail' => 22])); check('a slot he does not hold -> 422', $r['code'] === 422 && str_contains($r['json']['message'] ?? '', 'does not hold'), $r);
$r = call('POST', '/talent-requests', $rep(['nik_digantikan' => '2099200001'])); check('a person who holds no position -> 422', $r['code'] === 422, $r);
$r = call('POST', '/talent-requests', $rep(['nik_digantikan' => '0000000000'])); check('a NIK not in the biodata -> 400, not a database error', $r['code'] === 400 && isset($r['json']['data']['nik_digantikan']), $r);
$r = call('POST', '/talent-requests', $rep(['id_struktur_organisasi_detail' => $slot])); $d = $r['json']['data'] ?? []; $kode2 = $d['kode'] ?? '';
check('with the slot he holds -> created on slot 77 (a held slot is fine for a replacement)', $r['code'] === 200 && $kode2 !== '' && ($d['posisi']['kode'] ?? '') === 'JD000', $r);
check('replacement details come back, person with his name', ($d['alasan_kebutuhan'] ?? '') === 'penggantian' && ($d['digantikan']['nik'] ?? '') === '9900000004' && !empty($d['digantikan']['nama'])
	&& ($d['keterangan_penggantian'] ?? '') === 'resign' && ($d['tanggal_terakhir_bekerja'] ?? '') === date('Y-m-d', strtotime('+20 days')), $r);
check('no texts sent: null, no languages', $d['deskripsi_pekerjaan'] === null && $d['kompetensi_wajib'] === null && $d['kompetensi_tambahan'] === null && $d['bahasa'] === [], $r);
check('kategori_kebutuhan stored as penggantian', dbRow("SELECT kategori_kebutuhan k FROM $t.trn_talent_request WHERE kode = ?", [$kode2])[0]['k'] === 'penggantian', $r);
freeSlot($slot);

// a new position drops replacement details even if the FE sends them
$r = call('POST', '/talent-requests', $form(['nik_digantikan' => '9900000004', 'keterangan_penggantian' => 'resign']));
$d = $r['json']['data'] ?? [];
check('a new position stores no replacement details', $r['code'] === 200 && $d['digantikan'] === null && $d['keterangan_penggantian'] === null, $r);
freeSlot($slot);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
