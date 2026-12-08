<?php
// Document administration: uploads, the stale-review guard, rejections, pass, fail, withdraw.
// Usage: php tests/e2e/03_document_administration.php <login.json>
require __DIR__ . '/bootstrap.php';

// ===== Document administration end to end =====
$pdf = fn() => file_of("$dir/cv.pdf", 'application/pdf');
$pngPath = "$dir/ktp.png";
file_put_contents($pngPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
$png = fn() => file_of($pngPath, 'image/png');
$txt = fn() => file_of("$dir/cv.txt", 'text/plain');
$alasan = call('GET', '/alasan/dropdown')['json']['data'][0]['kode'] ?? '';
$past = date('Y-m-d H:i:s', strtotime('-1 day'));
$base = '/document-administrations';
/** The document row of a request by kode_dokumen. */
function doc($da, $kode) {
	foreach ($da['items'] ?? $da['documents'] ?? [] as $d) if ($d['kode_dokumen'] === $kode) return $d;
	return [];
}
function da($id) { return call('GET', "/document-administrations/$id")['json']['data'] ?? []; }
/** The status of the candidate's administration form (it follows the newest document request). */
function adminForm($cand) { foreach (call('GET', "/candidates/$cand/forms")['json']['data'] ?? [] as $f) if ($f['jenis_form'] === 'administration_form') return $f['status']; return null; }

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Master /dokumen\n";
$r = call('GET', '/dokumen?aktif=1');
$kodes = array_column($r['json']['data'] ?? [], 'kode');
check('11 seeded documents', $r['code'] === 200 && !array_diff(['NPWP', 'REKENING', 'KTP', 'KK', 'AKTA_LAHIR', 'AKTA_NIKAH', 'IJAZAH', 'TRANSKRIP', 'PAKLARING', 'BPJS_KES', 'BPJS_TK'], $kodes), $r);
$sim = 'S' . $run;
$r = call('POST', '/dokumen', ['kode' => $sim, 'nama' => 'Sim dokumen']); check('create without syarat -> 400', $r['code'] === 400 && isset($r['json']['data']['syarat']), $r);
$r = call('POST', '/dokumen', ['kode' => $sim, 'nama' => 'Sim dokumen', 'syarat' => 'kadang']); check('unknown syarat -> 400', $r['code'] === 400, $r);
$r = call('POST', '/dokumen', ['kode' => $sim, 'nama' => 'Sim dokumen', 'syarat' => 'manual', 'deskripsi' => 'Untuk tes']); check('HR creates a document type', $r['code'] === 200 && ($r['json']['data']['syarat'] ?? '') === 'manual', $r);
$r = call('PATCH', "/dokumen/$sim", ['aktif' => false]); check('HR deactivates it', $r['code'] === 200 && ($r['json']['data']['aktif'] ?? true) === false, $r);
$r = call('DELETE', "/dokumen/$sim"); check('deleting an unused document type works', $r['code'] === 200, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Hana: the full cycle\n";
$hana = pick('Hana', ['document_administration']);
$r = call('GET', "/candidates/$hana/document-administrations/suggestion");
$sug = array_column($r['json']['data']['dokumen'] ?? [], 'dipilih', 'kode');
check('suggestion: KTP and PAKLARING ticked (not a fresh graduate), AKTA_NIKAH and BPJS not', $r['code'] === 200 && $sug['KTP'] === true && $sug['PAKLARING'] === true && $sug['AKTA_NIKAH'] === false && $sug['BPJS_KES'] === false, $r);
check('suggestion: marital status unknown before the profile form', array_key_exists('status_pernikahan', $r['json']['data'] ?? []) && $r['json']['data']['status_pernikahan'] === null, $r);

$token = portalLogin($hana);
$r = call('PUT', "/portal/detail", ['jenis_kelamin' => 'P', 'alamat_saat_ini' => 'Jl. Sim', 'kode_status_pernikahan' => 'SP001'], $token); check('Hana fills in married on her profile', $r['code'] === 200, $r);
$r = call('GET', "/candidates/$hana/document-administrations/suggestion");
check('suggestion shows Nikah but still does not tick AKTA_NIKAH', ($r['json']['data']['status_pernikahan']['nama'] ?? '') === 'Nikah' && array_column($r['json']['data']['dokumen'] ?? [], 'dipilih', 'kode')['AKTA_NIKAH'] === false, $r);
$r = call('POST', "/portal/submit", null, $token); check('the application form is not in her process -> 409', $r['code'] === 409, $r);

$lina = pick('Lina', ['interview']);
$r = call('POST', "/candidates/$lina/document-administrations", ['kode_dokumen' => ['KTP']]); check('a candidate without the administration form -> 409', $r['code'] === 409, $r);
$r = call('POST', "/candidates/$hana/document-administrations", []); check('request without documents -> 400', $r['code'] === 400, $r);
$r = call('POST', "/candidates/$hana/document-administrations", ['kode_dokumen' => [$sim]]); check('unknown / deleted document -> 400', $r['code'] === 400, $r);
$r = call('POST', "/candidates/$hana/document-administrations", ['kode_dokumen' => ['KTP', 'KTP']]); check('duplicate document -> 400', $r['code'] === 400, $r);
$r = call('POST', "/candidates/$hana/document-administrations", ['kode_dokumen' => ['KTP', 'KK', 'IJAZAH'], 'deadline' => $past]);
$d1 = $r['json']['data']['id'] ?? 0;
check('HR asks for KTP, KK, IJAZAH with a deadline already past', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'open' && count($r['json']['data']['items'] ?? []) === 3 && (doc($r['json']['data'], 'KK')['status'] ?? '') === 'requested', $r);
check('the administration form is not started (nothing uploaded yet)', adminForm($hana) === 'not_started');
$r = call('POST', "/candidates/$hana/document-administrations", ['kode_dokumen' => ['NPWP']]); check('second request while one is open -> 409', $r['code'] === 409, $r);

$r = call('GET', "/portal/document-administrations", null, $token);
$p = $r['json']['data'][0] ?? [];
check('Hana sees her request, with names and instructions', $r['code'] === 200 && ($p['id'] ?? 0) === $d1 && count($p['documents'] ?? []) === 3 && (doc($p, 'KTP')['nama'] ?? '') === 'KTP' && !empty(doc($p, 'KTP')['deskripsi']), $r);
check('portal hides reviewer fields, the file path and alasan_gagal', !array_key_exists('alasan_gagal', $p) && !array_intersect(array_keys(doc($p, 'KTP')), ['reviewed_by', 'reviewed_at', 'uploaded_by', 'file_url']), $r);

$ktp = doc(da($d1), 'KTP')['id'] ?? 0; $kk = doc(da($d1), 'KK')['id'] ?? 0; $ijazah = doc(da($d1), 'IJAZAH')['id'] ?? 0;
$up = fn($item, $file) => call('POST', "/portal/document-administrations/$d1/documents/$item/upload", ['file' => $file], $token, true);
$r = $up($ktp, $txt()); check('upload a .txt -> 400', $r['code'] === 400, $r);
$r = $up($ktp, $pdf()); check('Hana uploads her KTP after the deadline (never blocked)', $r['code'] === 200 && (doc($r['json']['data'], 'KTP')['status'] ?? '') === 'uploaded', $r);
$seen = doc(da($d1), 'KTP')['uploaded_at'] ?? '';

$r = call('POST', "$base/$d1/documents/$ktp/approve", []); check('approve without uploaded_at -> 400', $r['code'] === 400, $r);
$r = call('POST', "$base/$d1/documents/$kk/approve", ['uploaded_at' => $seen]); check('approve a document never uploaded -> 409', $r['code'] === 409, $r);
sleep(1);
$r = $up($ktp, $png()); check('while HR looks, Hana replaces the KTP with a PNG', $r['code'] === 200, $r);
$r = call('POST', "$base/$d1/documents/$ktp/approve", ['uploaded_at' => $seen]); check('HR approves the file they saw -> 409 (stale)', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'new file'), $r);
$seen = doc(da($d1), 'KTP')['uploaded_at'] ?? '';
$r = call('GET', "$base/$d1/documents/$ktp/file"); check('HR downloads the new KTP (PNG) under its own name', $r['code'] === 200 && str_starts_with($r['raw'], "\x89PNG"), $r);
$r = call('POST', "$base/$d1/documents/$ktp/approve", ['uploaded_at' => $seen]); check('HR approves the current file', $r['code'] === 200 && (doc($r['json']['data'], 'KTP')['status'] ?? '') === 'approved', $r);
$r = $up($ktp, $pdf()); check('Hana cannot replace an approved document -> 409', $r['code'] === 409, $r);

$r = $up($kk, $pdf()); check('Hana uploads her KK', $r['code'] === 200, $r);
$seenKk = doc(da($d1), 'KK')['uploaded_at'] ?? '';
$r = call('POST', "$base/$d1/documents/$kk/reject", ['uploaded_at' => $seenKk]); check('reject without alasan -> 400', $r['code'] === 400, $r);
$r = call('POST', "$base/$d1/documents/$kk/reject", ['uploaded_at' => $seenKk, 'alasan' => 'Buram, tolong foto ulang']); check('HR rejects the KK with a reason', $r['code'] === 200 && (doc($r['json']['data'], 'KK')['status'] ?? '') === 'rejected', $r);
$r = call('GET', "/portal/document-administrations", null, $token);
check('Hana sees the rejection reason', (doc($r['json']['data'][0] ?? [], 'KK')['alasan_ditolak'] ?? '') === 'Buram, tolong foto ulang', $r);
sleep(1);
$r = $up($kk, $png()); check('Hana uploads the KK again; the reason is cleared', $r['code'] === 200 && (doc($r['json']['data'], 'KK')['status'] ?? '') === 'uploaded' && doc($r['json']['data'], 'KK')['alasan_ditolak'] === null, $r);
$r = call('POST', "$base/$d1/documents/$kk/approve", ['uploaded_at' => doc(da($d1), 'KK')['uploaded_at'] ?? '']); check('HR approves the new KK', $r['code'] === 200, $r);

$r = call('POST', "$base/$d1/documents/$ktp/reject", ['uploaded_at' => $seen, 'alasan' => 'NIK tidak cocok']); check('HR undoes the KTP approval (reject an approved document)', $r['code'] === 200 && (doc($r['json']['data'], 'KTP')['status'] ?? '') === 'rejected', $r);
sleep(1);
$r = $up($ktp, $pdf()); check('Hana uploads the KTP again', $r['code'] === 200, $r);
$r = call('POST', "$base/$d1/documents/$ktp/approve", ['uploaded_at' => doc(da($d1), 'KTP')['uploaded_at'] ?? '']); check('HR approves it', $r['code'] === 200, $r);
$r = call('GET', "/portal/document-administrations/$d1/documents/$ktp/file", null, $token); check('Hana downloads her own KTP', $r['code'] === 200 && str_starts_with($r['raw'], '%PDF'), $r);

$r = call('POST', "$base/$d1/documents", ['kode_dokumen' => ['KTP']]); check('adding a document already asked for -> 400', $r['code'] === 400, $r);
$r = call('POST', "$base/$d1/documents", ['kode_dokumen' => ['PAKLARING', 'AKTA_NIKAH']]); check('HR adds PAKLARING and AKTA_NIKAH', $r['code'] === 200 && count($r['json']['data']['items'] ?? []) === 5, $r);
$paklaring = doc(da($d1), 'PAKLARING')['id'] ?? 0; $nikah = doc(da($d1), 'AKTA_NIKAH')['id'] ?? 0;
$r = call('DELETE', "$base/$d1/documents/$ktp"); check('removing an approved document -> 409', $r['code'] === 409, $r);
$r = call('DELETE', "$base/$d1/documents/$paklaring"); check('HR removes PAKLARING again', $r['code'] === 200 && count($r['json']['data']['items'] ?? []) === 4, $r);
$r = call('PATCH', "$base/$d1", ['deadline' => null]); check('HR clears the deadline', $r['code'] === 200 && $r['json']['data']['deadline'] === null, $r);

$r = call('POST', "$base/$d1/documents/$nikah/upload", ['file' => $pdf(), 'approve' => '0'], true, true);
check('HR uploads AKTA_NIKAH for Hana without approving', $r['code'] === 200 && (doc($r['json']['data'], 'AKTA_NIKAH')['status'] ?? '') === 'uploaded' && (doc($r['json']['data'], 'AKTA_NIKAH')['uploaded_by'] ?? '') === $fx['hr'], $r);
$r = call('POST', "$base/$d1/documents/$nikah/approve", ['uploaded_at' => doc(da($d1), 'AKTA_NIKAH')['uploaded_at'] ?? '']); check('HR approves it', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'open', $r);
$s = state($hana); check('IJAZAH still missing -> the form is not confirmed, Hana in_process', adminForm($hana) !== 'confirmed' && $s['rek'] === 'in_process');
$r = call('POST', "$base/$d1/documents/$ijazah/upload", ['file' => $pdf()], true, true);
check('HR uploads the IJAZAH (approved at once) -> the request passes', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'passed' && !empty($r['json']['data']['closed_at']), $r);
$s = state($hana); check('the form is confirmed; Hana still in_process (screening is decided by HR)', adminForm($hana) === 'confirmed' && $s['rek'] === 'in_process');

$r = call('POST', "$base/$d1/documents/$ktp/reject", ['uploaded_at' => doc(da($d1), 'KTP')['uploaded_at'] ?? '', 'alasan' => 'x']); check('undo an approval after the pass -> 409', $r['code'] === 409, $r);
$r = call('POST', "$base/$d1/documents", ['kode_dokumen' => ['NPWP']]); check('add a document after the pass -> 409', $r['code'] === 409, $r);
$r = call('POST', "$base/$d1/cancel"); check('cancel a passed request -> 409', $r['code'] === 409, $r);
$r = call('POST', "$base/$d1/fail", ['alasan' => 'x']); check('fail a passed request -> 409', $r['code'] === 409, $r);
$r = $up($ijazah, $pdf()); check('portal upload after the pass -> 409', $r['code'] === 409, $r);
$r = call('DELETE', '/dokumen/KTP'); check('deleting a document type in use -> 409', $r['code'] === 409, $r);

$r = call('POST', "/candidates/$hana/document-administrations", ['kode_dokumen' => ['NPWP']]); check('HR forgot the NPWP: a new request after the pass', $r['code'] === 200, $r);
$d2 = $r['json']['data']['id'] ?? 0;
$s = state($hana); check('the form starts again (not_started), Hana in_process', adminForm($hana) === 'not_started' && $s['rek'] === 'in_process');
$npwp = doc(da($d2), 'NPWP')['id'] ?? 0;
$r = call('DELETE', "$base/$d2/documents/$npwp"); check('removing the last document -> 409', $r['code'] === 409, $r);
$r = call('POST', "/portal/document-administrations/$d2/documents/$npwp/upload", ['file' => $pdf()], $token, true); check('Hana uploads the NPWP', $r['code'] === 200, $r);
$r = call('POST', "$base/$d2/documents/$npwp/approve", ['uploaded_at' => doc(da($d2), 'NPWP')['uploaded_at'] ?? '']); check('HR approves -> passes', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'passed', $r);
check('the form is confirmed again', adminForm($hana) === 'confirmed');
$r = call('GET', "/candidates/$hana"); check('candidate show includes both requests with items', count($r['json']['data']['document_administrations'] ?? []) === 2 && count($r['json']['data']['document_administrations'][1]['items'] ?? $r['json']['data']['document_administrations'][0]['items'] ?? []) > 0, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Indra: removing the last unapproved document passes; cancel; fail\n";
$indra = pick('Indra', ['document_administration']);
$r = call('POST', "/candidates/$indra/document-administrations", ['kode_dokumen' => ['KTP', 'BPJS_TK']]); $i1 = $r['json']['data']['id'] ?? 0;
check('HR asks for KTP and BPJS_TK', $r['code'] === 200, $r);
$r = call('POST', "$base/$i1/documents/" . (doc(da($i1), 'KTP')['id'] ?? 0) . '/upload', ['file' => $pdf()], true, true); check('HR uploads his KTP (approved)', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'open', $r);
$r = call('DELETE', "$base/$i1/documents/" . (doc(da($i1), 'BPJS_TK')['id'] ?? 0)); check('Indra never had BPJS: HR removes it -> the request passes', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'passed', $r);
check('the form is confirmed', adminForm($indra) === 'confirmed');
$r = call('POST', "$base/$i1/documents/999999/upload", ['file' => $pdf()], true, true); check('a document id from nowhere -> 404', $r['code'] === 404, $r);

$r = call('POST', "/candidates/$indra/document-administrations", ['kode_dokumen' => ['NPWP']]); $i2 = $r['json']['data']['id'] ?? 0; check('a new request reopens him', $r['code'] === 200, $r);
$r = call('POST', "$base/$i2/cancel"); check('HR cancels it', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'cancelled', $r);
$s = state($indra); check('cancelled latest -> the form is not_started, in_process', adminForm($indra) === 'not_started' && $s['rek'] === 'in_process');
$itoken = portalLogin($indra);
$r = call('GET', "/portal/document-administrations", null, $itoken); check('portal leaves out the cancelled request', array_column($r['json']['data'] ?? [], 'id') === [$i1], $r);

$r = call('POST', "/candidates/$indra/document-administrations", ['kode_dokumen' => ['NPWP']]); $i3 = $r['json']['data']['id'] ?? 0; check('another request', $r['code'] === 200, $r);
$r = call('POST', "/portal/document-administrations/$i1/documents/" . (doc(da($i3), 'NPWP')['id'] ?? 0) . '/upload', ['file' => $pdf()], $itoken, true);
check("uploading request 3's document through request 1 -> 404", $r['code'] === 404, $r);
$r = call('POST', "$base/$i3/fail", []); check('fail without alasan -> 400', $r['code'] === 400, $r);
$r = call('POST', "$base/$i3/fail", ['alasan' => 'Dokumen palsu']); check('HR fails the request', $r['code'] === 200 && ($r['json']['data']['status'] ?? '') === 'failed' && ($r['json']['data']['alasan_gagal'] ?? '') === 'Dokumen palsu', $r);
$s = state($indra); check('the form is rejected; Indra stays in_process (a form never fails the candidate)', adminForm($indra) === 'rejected' && $s['rek'] === 'in_process');
$r = call('GET', "/portal/document-administrations", null, $itoken);
check('portal shows failed without the reason', ($r['json']['data'][0]['status'] ?? '') === 'failed' && !str_contains($r['raw'], 'palsu'), $r);
$r = call('POST', "/candidates/$indra/document-administrations", ['kode_dokumen' => ['NPWP']]); check('a new request after the failed one starts the form again', $r['code'] === 200 && adminForm($indra) === 'not_started', $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Joko: withdraws with a request open\n";
$joko = pick('Joko', ['document_administration']);
$r = call('POST', "/candidates/$joko/document-administrations", ['kode_dokumen' => ['KTP']]); $j1 = $r['json']['data']['id'] ?? 0; $jktp = doc($r['json']['data'] ?? [], 'KTP')['id'] ?? 0;
check('HR asks for his KTP', $r['code'] === 200, $r);
$jtoken = portalLogin($joko);
$r = call('POST', "/portal/document-administrations/$j1/documents/$jktp/upload", ['file' => $pdf()], $jtoken, true); check('Joko uploads it', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$joko/withdraw", ['kode_alasan' => $alasan]); check('Joko withdraws', $r['code'] === 200, $r);
$r = call('POST', "/portal/document-administrations/$j1/documents/$jktp/upload", ['file' => $pdf()], $jtoken, true); check('upload after withdrawing -> 409', $r['code'] === 409, $r);
$r = call('POST', "$base/$j1/documents/$jktp/approve", ['uploaded_at' => doc(da($j1), 'KTP')['uploaded_at'] ?? '']); check('HR approve after withdrawing -> 409', $r['code'] === 409, $r);
$r = call('POST', "$base/$j1/cancel"); check('HR can still cancel the request', $r['code'] === 200, $r);
$s = state($joko); check('still withdrawn', $s['rek'] === 'withdrawn');

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
