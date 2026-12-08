<?php
// KTP number + birth date: duplicate and blacklist check (POST /applied-candidates/check) and a blacklist that follows
// the person, not only the email. Needs the migration trn_talent_pool (no_identitas, tanggal_lahir).
// Usage: php tests/e2e/10_identity_check.php <login.json>
require __DIR__ . '/bootstrap.php';

$items = fn($r) => $r['json']['data'] ?? [];
$check = fn($body) => call('POST', '/applied-candidates/check', $body);
$summaryKeys = ['source', 'kode', 'nama', 'email', 'kode_talent_request'];
$dob = '1990-05-12';
$ktp = "9100{$run}01";                                  // 12 digits, new every run
$ktpTyped = '9100-' . $run . ' 01';                    // the same number typed with a dash and a space
$ktp2 = "9100{$run}02"; $ktp3 = "9100{$run}03";
$alasan = call('GET', '/alasan/dropdown')['json']['data'][0] ?? [];
$release = fn($blacklist) => ['kode_alasan' => $alasan['kode'] ?? '', 'blacklist' => $blacklist, 'nama_jabatan_ptk' => 'Staff', 'nama_organisasi_ptk' => 'IT'];

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== The check: input and a person nobody knows\n";
$r = call('POST', '/applied-candidates/check', ['no_identitas' => $ktp, 'tanggal_lahir' => $dob], false); check('without a token -> 401', $r['code'] === 401, $r);
$r = $check(['tanggal_lahir' => $dob]); check('KTP number missing -> 400', $r['code'] === 400 && isset($r['json']['data']['no_identitas']), $r);
$r = $check(['no_identitas' => $ktp]); check('birth date missing -> 400', $r['code'] === 400 && isset($r['json']['data']['tanggal_lahir']), $r);
$r = $check(['no_identitas' => $ktp, 'tanggal_lahir' => date('Y-m-d', strtotime('+1 day'))]); check('a birth date in the future -> 400', $r['code'] === 400 && isset($r['json']['data']['tanggal_lahir']), $r);
$r = $check(['no_identitas' => '--- ...', 'tanggal_lahir' => $dob]); check('a KTP number without any letter or digit -> 400', $r['code'] === 400 && isset($r['json']['data']['no_identitas']), $r);
$r = $check(['no_identitas' => $ktp, 'tanggal_lahir' => $dob]); check('nobody has this KTP number and birth date -> new, nothing else in the answer', $r['code'] === 200 && ($r['json']['data'] ?? null) === ['status' => 'new'], $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== A candidate whose detail HR filled in\n";
$fani = pick('Fani', ['interview']);
$faniEmail = "fani.sim.$run@example.com";
$r = call('PUT', "/candidates/$fani/detail", ['no_identitas' => $ktpTyped, 'tanggal_lahir' => $dob]); check('HR fills the detail: KTP number (typed with a dash and a space) and birth date', $r['code'] === 200, $r);
$r = $check(['no_identitas' => $ktp, 'tanggal_lahir' => $dob]); $d = $items($r);
check('the same number typed plainly -> exists, as a candidate, with a short summary', $r['code'] === 200 && ($d['status'] ?? '') === 'exists' && array_keys($d['candidate'] ?? []) === $summaryKeys && ($d['candidate']['source'] ?? '') === 'candidate' && ($d['candidate']['kode'] ?? '') === $fani && ($d['candidate']['email'] ?? '') === $faniEmail, $r);
check('the answer never contains the KTP number or the birth date', !str_contains($r['raw'], $ktp) && !str_contains($r['raw'], $dob), $r);
$r = $check(['no_identitas' => $ktpTyped, 'tanggal_lahir' => $dob]); check('typed with the dash and the space -> exists too', ($items($r)['status'] ?? '') === 'exists', $r);
$r = $check(['no_identitas' => $ktp, 'tanggal_lahir' => $dob, 'email' => "someone.else.$run@example.com"]); check('a different email does not matter, the pair matches -> exists', ($items($r)['status'] ?? '') === 'exists' && ($items($r)['candidate']['kode'] ?? '') === $fani, $r);
$r = $check(['no_identitas' => $ktp, 'tanggal_lahir' => '1990-05-13']); check('the same KTP number with another birth date -> new (the number alone is not a match)', ($items($r)['status'] ?? '') === 'new', $r);
$r = $check(['no_identitas' => $ktp2, 'tanggal_lahir' => $dob]); check('another KTP number, same birth date -> new', ($items($r)['status'] ?? '') === 'new', $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== An applicant who only has an email\n";
$gitaEmail = "gita.sim.$run@example.com";
$r = call('POST', '/apply', ['kode_talent_request' => $fx['tr'],  'kode_sumber_kandidat' => 'FRPORTAL', 'nama_depan' => 'Gita', 'nama_belakang' => 'Sim', 'no_hp' => '0811000000', 'email' => $gitaEmail,
	'kode_domisili' => $fx['prov'], 'tahun_pengalaman' => 2, 'tanggal_lahir' => '1995-01-01', 'pendidikan_terakhir' => 'S1', 'posisi_pengalaman' => 'Staff', 'cv' => file_of("$dir/cv.pdf", 'application/pdf')], false, true);
check('Gita applies in public (a birth date but no KTP number)', $r['code'] === 200, $r);
$r = $check(['no_identitas' => $ktp3, 'tanggal_lahir' => $dob]); check('her KTP number is unknown -> new', ($items($r)['status'] ?? '') === 'new', $r);
$r = $check(['no_identitas' => $ktp3, 'tanggal_lahir' => $dob, 'email' => $gitaEmail]); $d = $items($r);
check('with her email -> exists, as an applicant', ($d['status'] ?? '') === 'exists' && ($d['candidate']['source'] ?? '') === 'applicant' && ($d['candidate']['email'] ?? '') === $gitaEmail, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Release with blacklist: the person is remembered by KTP number + birth date\n";
$r = call('POST', "/candidates/$fani/withdraw", ['kode_alasan' => $alasan['kode'] ?? '']); check('Fani withdraws', $r['code'] === 200, $r);
$r = call('POST', "/candidates/$fani/release", $release(true)); check('HR releases and blacklists her', $r['code'] === 200, $r);
$r = call('GET', '/talent-pools?email=' . urlencode($faniEmail)); $pool = $items($r)[0] ?? [];
check('her pool row now holds the cleaned KTP number and the birth date, and is blacklisted', ($pool['no_identitas'] ?? '') === $ktp && ($pool['tanggal_lahir'] ?? '') === $dob && !empty($pool['blacklisted_at']), $r);
$r = $check(['no_identitas' => $ktp, 'tanggal_lahir' => $dob]); $d = $items($r);
check('the check says blacklisted, with the reason and the pool row', ($d['status'] ?? '') === 'blacklisted' && ($d['reason'] ?? '') === ($alasan['nama'] ?? 'x') && ($d['candidate']['source'] ?? '') === 'talent_pool' && array_keys($d['candidate'] ?? []) === $summaryKeys, $r);
check('and still no KTP number or birth date in the answer', !str_contains($r['raw'], $ktp) && !str_contains($r['raw'], $dob), $r);
$r = $check(['no_identitas' => $ktp, 'tanggal_lahir' => $dob, 'email' => "new.address.$run@example.com"]); check('with a brand new email she is still blacklisted (the pair matches)', ($items($r)['status'] ?? '') === 'blacklisted', $r);
$r = $check(['no_identitas' => $ktp2, 'tanggal_lahir' => '1980-01-01', 'email' => $faniEmail]); check('another KTP number but her old email -> blacklisted (the email rule still works)', ($items($r)['status'] ?? '') === 'blacklisted', $r);
$r = $check(['no_identitas' => $ktp, 'tanggal_lahir' => '1990-05-13']); check('the KTP number with another birth date -> not blacklisted', ($items($r)['status'] ?? '') !== 'blacklisted', $r);
$r = call('DELETE', "/talent-pools/{$pool['id']}/blacklist"); check('HR removes the blacklist', $r['code'] === 200 && ($r['json']['data']['rows_changed'] ?? 0) >= 1, $r);
$r = $check(['no_identitas' => $ktp, 'tanggal_lahir' => $dob]); check('she is back to exists (still a known person)', ($items($r)['status'] ?? '') === 'exists', $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Talent pool rows entered by hand\n";
$base = ['nama_jabatan_ptk' => 'Staff', 'nama_organisasi_ptk' => 'IT', 'nama' => 'Hana Sim', 'email' => "hana.sim.$run@example.com"];
$r = call('POST', '/talent-pools', [...$base, 'no_identitas' => $ktp2]); check('a KTP number without a birth date -> 400', $r['code'] === 400 && isset($r['json']['data']['no_identitas']), $r);
$r = call('POST', '/talent-pools', [...$base, 'tanggal_lahir' => $dob]); check('a birth date without a KTP number -> 400', $r['code'] === 400, $r);
$r = call('POST', '/talent-pools', [...$base, 'no_identitas' => '9100-' . $run . ' 02', 'tanggal_lahir' => $dob]); $hana = $r['json']['data'] ?? [];
check('both together -> created, the KTP number stored cleaned', $r['code'] === 200 && ($hana['no_identitas'] ?? '') === $ktp2 && ($hana['tanggal_lahir'] ?? '') === $dob && empty($hana['blacklisted_at']), $r);
$r = $check(['no_identitas' => $ktp2, 'tanggal_lahir' => $dob]); $d = $items($r);
check('released, not blacklisted -> exists, as a talent pool row', ($d['status'] ?? '') === 'exists' && ($d['candidate']['source'] ?? '') === 'talent_pool' && ($d['candidate']['kode'] ?? '') === ($hana['id'] ?? 'x'), $r);
$r = call('PATCH', "/talent-pools/{$hana['id']}", ['tanggal_lahir' => '1991-02-03']); check('a partial PUT that changes only the birth date of a row that has both -> 200', $r['code'] === 200 && ($r['json']['data']['tanggal_lahir'] ?? '') === '1991-02-03', $r);
$r = call('PATCH', "/talent-pools/{$hana['id']}", ['no_identitas' => null]); check('a partial PUT that would leave the birth date alone -> 400', $r['code'] === 400, $r);
call('PATCH', "/talent-pools/{$hana['id']}", ['tanggal_lahir' => $dob]);
$r = call('POST', "/talent-pools/{$hana['id']}/blacklist"); check('HR blacklists the row', $r['code'] === 200 && ($r['json']['data']['rows_changed'] ?? 0) >= 1, $r);
$r = call('POST', '/talent-pools', [...$base, 'email' => "hana.second.$run@example.com", 'no_identitas' => $ktp2, 'tanggal_lahir' => $dob]); $hana2 = $r['json']['data'] ?? [];
check('a new row of the same person under another email is created blacklisted already', $r['code'] === 200 && !empty($hana2['blacklisted_at']), $r);
$r = $check(['no_identitas' => $ktp2, 'tanggal_lahir' => $dob]); check('the check says blacklisted', ($items($r)['status'] ?? '') === 'blacklisted', $r);
// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Saving a candidate's detail with a blacklisted KTP number + birth date\n";
$jaya = pick('Jaya', ['interview']);
$r = call('PUT', "/candidates/$jaya/detail", ['no_identitas' => $ktp2, 'tanggal_lahir' => $dob]); check('HR sends the blacklisted pair -> 409 and is told why', $r['code'] === 409 && stripos($r['json']['message'] ?? '', 'blacklist') !== false, $r);
$r = call('GET', "/candidates/$jaya/detail"); check('nothing was saved', $r['code'] === 404, $r);
$r = call('PUT', "/candidates/$jaya/detail", ['jenis_kelamin' => 'L']); check('other detail fields still save (they are not checked)', $r['code'] === 200, $r);
$r = call('PUT', "/candidates/$jaya/detail", ['no_identitas' => $ktp2]); check('only the KTP number, no birth date stored: not a full pair -> saves', $r['code'] === 200, $r);
$r = call('PUT', "/candidates/$jaya/detail", ['tanggal_lahir' => $dob]); check('now the birth date completes the blacklisted pair -> 409 (the stored KTP number counts)', $r['code'] === 409, $r);
$jayaToken = portalLogin($jaya);
$r = call('PUT', '/portal/detail', ['no_identitas' => $ktp2, 'tanggal_lahir' => $dob], $jayaToken); check('Jaya sends it in Portal 2 -> 409 with a neutral message (no word blacklist)', $r['code'] === 409 && stripos($r['raw'], 'blacklist') === false, $r);
$r = call('PUT', '/portal/detail', ['no_identitas' => "9100{$run}09", 'tanggal_lahir' => $dob], $jayaToken); check('her own, unblacklisted number saves in Portal 2', $r['code'] === 200, $r);
$r = call('POST', "/talent-pools/{$pool['id']}/blacklist"); check('HR blacklists Fani again', $r['code'] === 200, $r);
$r = $check(['no_identitas' => $ktp, 'tanggal_lahir' => $dob]); check('she is blacklisted by the check', ($items($r)['status'] ?? '') === 'blacklisted', $r);
$r = call('PUT', "/candidates/$fani/detail", ['no_identitas' => $ktpTyped, 'tanggal_lahir' => $dob]); check('Fani, blacklisted herself, can still have her own detail corrected by HR (her own pool row does not count)', $r['code'] === 200, $r);
call('DELETE', "/talent-pools/{$pool['id']}/blacklist");

$r = call('DELETE', "/talent-pools/{$hana['id']}/blacklist"); $changed = $r['json']['data']['rows_changed'] ?? 0;
check('un-blacklisting one row clears both rows of the person', $r['code'] === 200 && $changed === 2, $r);
$r = $check(['no_identitas' => $ktp2, 'tanggal_lahir' => $dob]); check('and the check says exists again', ($items($r)['status'] ?? '') === 'exists', $r);

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
