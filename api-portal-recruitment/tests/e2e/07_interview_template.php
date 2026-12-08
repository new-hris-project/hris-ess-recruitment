<?php
// Interview criteria templates per org-structure slot: the slot dropdown, templates, the default, pre-filling
// interviewers, reschedule copies, and deleting criteria that sit in a template.
// Uses slots 1 and 2 (both must have no template); Gita's fixture PTK is moved to slot 1 with SQL. The current default
// template, if any, is restored at the end.
// Usage: php tests/e2e/07_interview_template.php <login.json>
require __DIR__ . '/bootstrap.php';

$at = fn($rel) => date('Y-m-d H:i:s', strtotime($rel));
$items = fn($r) => $r['json']['data'] ?? [];
$ptkB = getenv('E2E_TALENT_REQUEST_B') ?: 'PTK2026100002';
/** kode_kriteria of an interviewer's score rows on a session, in order, and whether every skor is empty. */
$picked = function ($iv, $nik) use ($items) {
	$rows = $items(call('GET', "/interviews/$iv/scores?nik=$nik"));
	return [array_column($rows, 'kode_kriteria'), !array_filter(array_column($rows, 'skor'), fn($s) => $s !== null)];
};

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Slots\n";
$r = call('GET', '/struktur-organisasi/dropdown'); $slots = array_column($items($r), null, 'id');
check('the slot dropdown lists the open slots', $r['code'] === 200 && count($slots) > 0, $r);
foreach ([1, 2] as $id) {
	if (!isset($slots[$id]) || $slots[$id]['id_template'] !== null) {
		echo "  STOP slot $id is missing or already has a template (someone set it up by hand); this suite needs it free.\n";
		exit(2);
	}
}
check('a slot without alias is named after its position', $slots[1]['nama'] === $slots[1]['posisi'] && $slots[1]['department'] && $slots[1]['struktur'], $r);
$aliased = array_values(array_filter($slots, fn($s) => $s['nama'] !== $s['posisi']))[0] ?? null;
check('a slot with an alias is named by the alias', $aliased !== null, $r);
$r = call('GET', '/struktur-organisasi/dropdown?search=' . urlencode($slots[1]['nama'])); check('search by name', in_array(1, array_column($items($r), 'id'), true), $r);
echo "  NOTE ended slots are hidden from the dropdown: not covered, the dummy server has no ended slot.\n";

$r = call('GET', '/interview-template/dropdown'); $originalDefault = array_values(array_filter($items($r), fn($t) => $t['is_default']))[0]['id'] ?? null;
echo "        current default template: " . ($originalDefault ?? 'none') . " (restored at the end)\n";

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Templates\n";
$k = [];
foreach (['A', 'B', 'C', 'D', 'E'] as $x) {
	$k[$x] = call('POST', '/interview-kriteria', ['header' => "Sim7 $run", 'subheader' => $x, 'deskripsi' => "Kriteria $x"])['json']['data']['id'] ?? 0;
}
$k['X'] = call('POST', '/interview-kriteria', ['header' => "Sim7 $run", 'subheader' => 'X nonaktif', 'aktif' => false])['json']['data']['id'] ?? 0;
check('HR adds five criteria and an inactive one', !in_array(0, $k, true));

$r = call('POST', '/interview-template', ['id_struktur_organisasi_detail' => 1, 'kriteria' => [$k['B'], $k['A'], $k['C'], $k['D']]]);
$tA = $r['json']['data']['id'] ?? 0; $d = $r['json']['data'] ?? [];
check('a template for slot 1 without nama takes the slot name', $r['code'] === 200 && ($d['nama'] ?? '') === $slots[1]['nama'] && ($d['slot']['nama'] ?? '') === $slots[1]['nama'] && ($d['is_default'] ?? true) === false, $r);
check('its criteria keep the order sent', array_column($d['kriteria'] ?? [], 'id') === [$k['B'], $k['A'], $k['C'], $k['D']] && array_column($d['kriteria'], 'urutan') === [1, 2, 3, 4], $r);
$r = call('POST', '/interview-template', ['id_struktur_organisasi_detail' => 1, 'nama' => 'dup']); check('a second template for slot 1 -> 400', $r['code'] === 400 && isset($r['json']['data']['id_struktur_organisasi_detail']), $r);
$r = call('POST', '/interview-template', ['nama' => "Sim7 $run lepas"]); check('no slot and not default -> 400', $r['code'] === 400 && isset($r['json']['data']['is_default']), $r);
$r = call('POST', '/interview-template', ['id_struktur_organisasi_detail' => 2, 'is_default' => true]); check('a slot template as default -> 400', $r['code'] === 400, $r);
$r = call('POST', '/interview-template', ['id_struktur_organisasi_detail' => 2, 'kriteria' => [$k['A'], $k['X']]]); check('an inactive criterion -> 400', $r['code'] === 400, $r);
$r = call('POST', '/interview-template', ['id_struktur_organisasi_detail' => 2, 'kriteria' => [$k['A'], $k['A']]]); check('a repeated criterion -> 400', $r['code'] === 400, $r);
$r = call('POST', '/interview-template', ['id_struktur_organisasi_detail' => 999999]); check('an unknown slot -> 400', $r['code'] === 400, $r);
$r = call('POST', '/interview-template', ['is_default' => true]); check('a default without nama -> 400', $r['code'] === 400 && isset($r['json']['data']['nama']), $r);

$r = call('POST', '/interview-template', ['nama' => "Sim7 $run default 1", 'is_default' => true, 'copy_from' => $tA]);
$tD1 = $r['json']['data']['id'] ?? 0;
check('a default template copying slot 1\'s list', $r['code'] === 200 && ($r['json']['data']['is_default'] ?? false) === true && array_column($r['json']['data']['kriteria'] ?? [], 'id') === [$k['B'], $k['A'], $k['C'], $k['D']], $r);
$r = call('POST', '/interview-template', ['nama' => "Sim7 $run default 2", 'is_default' => true, 'kriteria' => [$k['E']], 'copy_from' => $tA]);
$tD2 = $r['json']['data']['id'] ?? 0;
check('a second default: kriteria wins over copy_from', $r['code'] === 200 && array_column($r['json']['data']['kriteria'] ?? [], 'id') === [$k['E']], $r);
$r = call('GET', "/interview-template/$tD1"); check('the first default is unmarked', ($r['json']['data']['is_default'] ?? true) === false, $r);
$r = call('PATCH', "/interview-template/$tD1", ['nama' => "Sim7 $run cadangan"]); check('the former default can still be renamed', $r['code'] === 200, $r);
$r = call('PATCH', "/interview-template/$tA", ['is_default' => true]); check('slot 1\'s template cannot become the default -> 400', $r['code'] === 400, $r);
$r = call('PATCH', "/interview-template/$tA", ['id_struktur_organisasi_detail' => 2]); check('the slot cannot change -> 400', $r['code'] === 400, $r);

$r = call('GET', '/interview-template?search=' . urlencode("Sim7 $run") . '&per_page=1');
check('the list is paginated and searches template names', isset($r['json']['meta']) && ($r['json']['meta']['total'] ?? 0) === 2 && count($items($r)) === 1, $r);
$r = call('GET', '/interview-template?search=' . urlencode($slots[1]['nama'])); $row = array_values(array_filter($items($r), fn($t) => $t['id'] === $tA))[0] ?? [];
check('and slot names, with the slot and the criteria count', ($row['slot']['nama'] ?? '') === $slots[1]['nama'] && ($row['jumlah_kriteria'] ?? 0) === 4, $r);
$r = call('GET', '/interview-template/dropdown'); $row = array_values(array_filter($items($r), fn($t) => $t['id'] === $tD2))[0] ?? [];
check('the dropdown has {id, nama, is_default}', $row === ['id' => $tD2, 'nama' => "Sim7 $run default 2", 'is_default' => true], $r);
$r = call('GET', '/struktur-organisasi/dropdown'); check('slot 1 now shows its template', (array_column($items($r), 'id_template', 'id')[1] ?? null) === $tA, $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Gita: interviewers pre-filled from slot 1's template\n";
$gita = pick('Gita', ['interview']);
// pick() files its PTK on slot 77; this one moves to slot 1, where the template above lives
$gitaPtk = call('GET', "/candidates/$gita")['json']['data']['kode_talent_request'] ?? '';
e2eRun('UPDATE ' . e2eTr() . '.trn_talent_request SET id_struktur_organisasi_detail = 1 WHERE kode = ?', [$gitaPtk]);
$r = call('POST', '/interviews', ['kode_candidate' => $gita, 'waktu_mulai' => $at('+1 day 10:00'), 'lokasi' => 'Ruang A']);
$iv = $r['json']['data']['id'] ?? 0; check('HR schedules the interview (PTK -> slot 1)', $r['code'] === 200 && $gitaPtk !== '' && ($r['json']['data']['kode_talent_request'] ?? '') === $gitaPtk, $r);
$r = call('POST', "/interviews/$iv/interviewers", ['nik' => $fx['hr'], 'peran' => 'hr']);
check('the HR interviewer comes back with the template\'s criteria, in order, empty', $r['code'] === 200 && array_column($r['json']['data']['scores'] ?? [], 'kode_kriteria') === [$k['B'], $k['A'], $k['C'], $k['D']] && !array_filter(array_column($r['json']['data']['scores'], 'skor')), $r);
$r = call('POST', "/interviews/$iv/interviewers", ['nik' => $fx['user'], 'peran' => 'user']);
check('the user interviewer gets the same list', array_column($r['json']['data']['scores'] ?? [], 'kode_kriteria') === [$k['B'], $k['A'], $k['C'], $k['D']], $r);

$r = call('PATCH', "/interview-kriteria/{$k['C']}", ['aktif' => false]); check('HR deactivates criterion C', $r['code'] === 200, $r);
$r = call('PATCH', "/interview-template/$tA", ['kriteria' => [$k['B'], $k['A'], $k['C'], $k['D'], $k['E']]]); check('HR adds E to slot 1\'s template, resending the now inactive C', $r['code'] === 200, $r);
$r = call('PATCH', "/interview-template/$tA", ['kriteria' => [$k['B'], $k['X']]]); check('adding an inactive criterion that is not in it -> 400', $r['code'] === 400, $r);
$r = call('GET', "/interview-template/$tA"); $c = array_column($r['json']['data']['kriteria'] ?? [], 'aktif', 'id');
check('C stays in the template, shown inactive', ($c[$k['C']] ?? true) === false && count($c) === 5, $r);
[$ids] = $picked($iv, $fx['hr']); check('the HR interviewer already added keeps the old list', $ids === [$k['B'], $k['A'], $k['C'], $k['D']]);
call('DELETE', "/interviews/$iv/interviewers/{$fx['user']}");
$r = call('POST', "/interviews/$iv/interviewers", ['nik' => $fx['user'], 'peran' => 'user']);
check('an interviewer added now gets the new list without the inactive C', array_column($r['json']['data']['scores'] ?? [], 'kode_kriteria') === [$k['B'], $k['A'], $k['D'], $k['E']], $r);

$scores = $items(call('GET', "/interviews/$iv/scores?nik={$fx['hr']}"));
$dRow = array_values(array_filter($scores, fn($s) => $s['kode_kriteria'] === $k['D']))[0]['id'] ?? 0;
$r = call('DELETE', "/interviews/$iv/scores/$dRow"); check('the HR interviewer removes pre-filled D', $r['code'] === 200, $r);
$r = call('POST', "/interviews/$iv/scores", ['nik' => $fx['hr'], 'kode_kriteria' => $k['E']]); check('and picks E from the library', $r['code'] === 200, $r);
[$ids] = $picked($iv, $fx['hr']); check('HR\'s list is now B, A, C, E', $ids === [$k['B'], $k['A'], $k['C'], $k['E']]);
$r = call('DELETE', "/interviews/$iv"); check('a session with pre-filled rows cannot be deleted -> 409', $r['code'] === 409, $r);

$r = call('POST', "/interviews/$iv/reschedule", ['waktu_mulai' => $at('+2 days 10:00')]);
$iv2 = $r['json']['data']['id'] ?? 0; check('HR reschedules the session', $r['code'] === 200, $r);
[$ids, $empty] = $picked($iv2, $fx['hr']); check('the new session keeps HR\'s hand-edited picks, empty', $ids === [$k['B'], $k['A'], $k['C'], $k['E']] && $empty);
[$ids, $empty] = $picked($iv2, $fx['user']); check('and the user\'s, empty', $ids === [$k['B'], $k['A'], $k['D'], $k['E']] && $empty);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Fallback to the default template\n";
$r = call('POST', '/interviews', ['kode_candidate' => $gita, 'kode_talent_request' => $ptkB, 'waktu_mulai' => $at('+3 days 10:00'), 'lokasi' => 'Ruang B']);
$iv3 = $r['json']['data']['id'] ?? 0; check("a session for $ptkB (slot 2, no template)", $r['code'] === 200, $r);
$r = call('POST', "/interviews/$iv3/interviewers", ['nik' => $fx['hr'], 'peran' => 'hr']);
check('the interviewer gets the default template\'s list', array_column($r['json']['data']['scores'] ?? [], 'kode_kriteria') === [$k['E']], $r);
$r = call('PATCH', "/interview-template/$tD2", ['is_default' => false]); check('HR unmarks the default (no default left)', $r['code'] === 200, $r);
$r = call('POST', "/interviews/$iv3/interviewers", ['nik' => $fx['user'], 'peran' => 'user']);
check('with no default, nothing is pre-filled', $r['code'] === 200 && ($r['json']['data']['scores'] ?? null) === [], $r);

// ---------------------------------------------------------------------------------------------------------------
echo "\n=== Deleting criteria and templates\n";
$kOnly = call('POST', '/interview-kriteria', ['header' => "Sim7 $run", 'subheader' => 'template only'])['json']['data']['id'] ?? 0;
call('PATCH', "/interview-template/$tA", ['kriteria' => [$k['B'], $kOnly]]);
$r = call('DELETE', "/interview-kriteria/$kOnly"); check('a criterion only in a template can be deleted', $r['code'] === 200, $r);
$r = call('GET', "/interview-template/$tA"); check('it drops out of the template', array_column($r['json']['data']['kriteria'] ?? [], 'id') === [$k['B']], $r);
$r = call('DELETE', "/interview-kriteria/{$k['A']}"); check('a criterion with score rows -> 409', $r['code'] === 409, $r);

foreach ([$tA, $tD1, $tD2] as $t) {
	$r = call('DELETE', "/interview-template/$t"); check("delete template $t", $r['code'] === 200, $r);
}
$r = call('GET', "/interview-template/$tA"); check('it is gone', $r['code'] === 404, $r);
[$ids] = $picked($iv2, $fx['hr']); check('sessions keep their pre-filled criteria', count($ids) === 4);
$r = call('GET', '/struktur-organisasi/dropdown'); check('slot 1 has no template again', array_key_exists(1, array_column($items($r), 'id_template', 'id')) && array_column($items($r), 'id_template', 'id')[1] === null, $r);

if ($originalDefault) {
	$r = call('PATCH', "/interview-template/$originalDefault", ['is_default' => true]); check("the original default ($originalDefault) is restored", $r['code'] === 200, $r);
}

// the criteria this suite made go out of HR's dropdowns again (deactivated, not deleted: its templates and scores keep them)
e2eDeactivate('mst_interview_kriteria', 'id', array_values($k));

echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
