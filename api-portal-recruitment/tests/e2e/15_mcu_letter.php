<?php
// MCU cover letter (since 2026-11-03): MCU templates (/mcu-template), generating the letter as a PDF (POST /mcus/{id}/letter),
// the candidate's number (trn_candidate.nomor_mcu), the portal copy and the 409/422 rules.
// Needs the migrations 2026_11_03_00000{1,2,3,4} (letterheads in hr_master, nomor_mcu, MCU templates, the new labs, the candidate's company) and the
// candidate login service on 8124.
// Usage: php tests/e2e/15_mcu_letter.php <login.json>
require __DIR__ . '/bootstrap.php';

$t = e2eTr();
$at = fn($rel) => date('Y-m-d H:i:s', strtotime($rel));
$mcu = ['tanggal' => $at('+2 days 09:00'), 'kode_lab' => 'LAB002', 'alamat' => 'Jl. Sehat 1'];
$suffix = '/C-Rec/MED/' . date('m-y');

/** What the letter needs and a new candidate lacks besides the company (picked with the letter): gender and birth date. */
function letterData($cand, $birth) {
	$t = e2eTr();
	e2eRun("INSERT INTO $t.trn_candidate_detail (kode_candidate, jenis_kelamin, tanggal_lahir) VALUES (?, 'L', ?)
		ON DUPLICATE KEY UPDATE jenis_kelamin = 'L', tanggal_lahir = VALUES(tanggal_lahir)", [$cand, $birth]);
}
function nomorOf($cand) { return call('GET', "/candidates/$cand")['json']['data']['nomor_mcu'] ?? null; }
function isPdf($r) { return $r['code'] === 200 && str_contains(strtolower($r['headers']), 'content-type: application/pdf') && str_starts_with($r['raw'], '%PDF'); }
function serial($nomor) { return (int) strtok((string) $nomor, '/'); }

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== MCU templates\n";
$r = call('GET', '/mcu-template?per_page=50');
$default = null; foreach ($r['json']['data'] ?? [] as $x) if ($x['is_default'] ?? false) $default = $x;
check('the list has a default template with its examinations', $r['code'] === 200 && $default && ($default['jumlah_item'] ?? 0) > 0, $r);
$r = call('DELETE', '/mcu-template/' . ($default['id'] ?? 0)); check('the default template cannot be deleted -> 409', $r['code'] === 409, $r);
$r = call('POST', '/mcu-template', ['nama' => "E2E MCU $run", 'items' => [['nama' => '']]]); check('an examination without a name -> 400', $r['code'] === 400, $r);
$r = call('POST', '/mcu-template', ['nama' => "E2E MCU $run", 'items' => [['nama' => 'Darah', 'usia_di_atas' => 150]]]); check('an age limit over 99 -> 400', $r['code'] === 400, $r);
$r = call('POST', '/mcu-template', ['nama' => "E2E MCU $run", 'copy_from' => $default['id'] ?? 0]);
$copy = $r['json']['data'] ?? [];
check('copy_from copies the examinations of the default', $r['code'] === 200 && count($copy['items'] ?? []) === ($default['jumlah_item'] ?? -1) && ($copy['is_default'] ?? true) === false, $r);
$r = call('PUT', '/mcu-template/' . ($copy['id'] ?? 0), ['items' => [['nama' => 'Darah'], ['nama' => 'EKG', 'usia_di_atas' => 40]], 'recruiters' => []]);
check('items replace the list, in order, with the age limit', $r['code'] === 200 && array_column($r['json']['data']['items'] ?? [], 'nama') === ['Darah', 'EKG'] && ($r['json']['data']['items'][1]['usia_di_atas'] ?? null) === 40, $r);
$r = call('DELETE', '/mcu-template/' . ($copy['id'] ?? 0)); check('a template that is not the default is deleted', $r['code'] === 200, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Gita: the first letter makes the number\n";
$gita = pick('Gita', ['mcu'], ['is_fresh_graduate' => 1, 'kode_posisi' => 'JD000']);
$r = call('POST', "/candidates/$gita/mcus", $mcu); $m = $r['json']['data']['id'] ?? 0; check('HR schedules the MCU', $r['code'] === 200, $r);
$r = call('POST', "/mcus/$m/letter");
check('without a company, gender and birth date -> 422 listing them', $r['code'] === 422
	&& !array_diff(['perusahaan', 'jenis_kelamin', 'tanggal_lahir'], array_keys($r['json']['data']['missing'] ?? [])), $r);
check('no number yet', nomorOf($gita) === null);
letterData($gita, date('Y-m-d', strtotime('-45 years')));
$r = call('POST', "/mcus/$m/letter", ['kode_perusahaan' => 'ZZZ']); check('an unknown company -> 400', $r['code'] === 400, $r);
$r = call('POST', "/mcus/$m/letter", ['kode_perusahaan' => 'B01']); check('HR picks the company and generates the letter: a PDF', isPdf($r), ['code' => $r['code'], 'raw' => substr($r['raw'], 0, 300)]);
$company = call('GET', "/candidates/$gita")['json']['data']['perusahaan'] ?? [];
check('the company is saved on the candidate', ($company['kode'] ?? null) === 'B01', $company);
$nomor = nomorOf($gita);
check("the candidate gets <n>$suffix", preg_match('#^\d+' . preg_quote($suffix, '#') . '$#', (string) $nomor) === 1, ['code' => 0, 'raw' => (string) $nomor]);
$r = call('POST', "/mcus/$m/letter", ['kode_perusahaan' => 'B02']);
check('a second letter: a PDF, the number stays', isPdf($r) && nomorOf($gita) === $nomor, ['code' => $r['code'], 'raw' => (string) nomorOf($gita)]);
check('a set company does not change', (call('GET', "/candidates/$gita")['json']['data']['kode_perusahaan'] ?? null) === 'B01');
$hist = call('GET', "/candidates/$gita/history")['raw'];
check('timeline has mcu_letter_issued once', substr_count($hist, 'mcu_letter_issued') === 1);

$token = portalLogin($gita);
$row = array_values(array_filter(call('GET', '/portal/mcus', null, $token)['json']['data'] ?? [], fn($x) => $x['id'] === $m))[0] ?? [];
check('portal: has_letter true', ($row['has_letter'] ?? null) === true, $row);
$r = call('GET', "/portal/mcus/$m/letter", null, $token); check('portal: the candidate gets the same PDF', isPdf($r), ['code' => $r['code'], 'raw' => substr($r['raw'], 0, 300)]);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Hari: the next number, then the rules\n";
$hari = pick('Hari', ['mcu'], ['is_fresh_graduate' => 1, 'kode_posisi' => 'JD000']);
$m2 = call('POST', "/candidates/$hari/mcus", $mcu)['json']['data']['id'] ?? 0;
letterData($hari, date('Y-m-d', strtotime('-25 years')));
$r = call('POST', "/mcus/$m2/letter", ['kode_perusahaan' => 'B01']);
check('the next candidate gets the next number', isPdf($r) && serial(nomorOf($hari)) === serial($nomor) + 1, ['code' => $r['code'], 'raw' => (string) nomorOf($hari)]);
$r = call('POST', "/mcus/$m2/result", ['hasil' => 'fit']); check('MCU result fit', $r['code'] === 200, $r);
$r = call('POST', "/mcus/$m2/letter"); check('a letter after the result is still generated', isPdf($r), ['code' => $r['code'], 'raw' => substr($r['raw'], 0, 300)]);
$r = call('POST', "/mcus/$m/cancel"); check('HR cancels Gita\'s MCU', $r['code'] === 200, $r);
$r = call('POST', "/mcus/$m/letter"); check('a cancelled MCU -> 409', $r['code'] === 409, $r);
$r = call('GET', "/portal/mcus/$m/letter", null, $token); check('portal: a cancelled MCU -> 404', $r['code'] === 404, $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
