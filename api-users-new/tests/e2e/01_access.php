<?php
// User access module: login block, /access/me, catalog, roles, user grants, effective access (direct + role),
// inactive nodes, token and permission errors. Everything it creates is named sim_* and removed at the end.
require __DIR__ . '/bootstrap.php';
$nik = getenv('E2E_NIK') ?: '9900000002';
$password = getenv('E2E_PASSWORD');
if (!$password) { fwrite(STDERR, "Set E2E_PASSWORD (and E2E_NIK if not 9900000002)\n"); exit(2); }

$app = "sim_app_$run"; $mod = 'sim_mod'; $feat = 'sim_request';
$userA = "9000{$run}1"; $userB = "9000{$run}2"; $userC = "9000{$run}3"; // fake NIKs, grants only
$created = ['roles' => [], 'nodes' => []]; // for cleanup
$key = fn($a) => "$app.$mod.$feat.$a";

echo "== login and /access/me\n";
$r = login($nik, $password);
check('login succeeds', $r['code'] === 200 && !empty($r['json']['remember_token']), $r);
$bearer = $r['json']['remember_token'] ?? null;
check('login keeps the existing fields', ($r['json']['data']['nik'] ?? null) === $nik, $r);
check('login has access.keys with both admin keys', count(array_intersect($r['json']['access']['keys'] ?? [], ['access.admin.catalog.manage', 'access.admin.user_access.manage'])) === 2, $r);
check('login has access.tree', !empty($r['json']['access']['tree']), $r);
$r = call('GET', '/access/me'); check('/access/me returns keys and tree', $r['code'] === 200 && isset($r['json']['data']['keys'], $r['json']['data']['tree']), $r);
$r = call('GET', '/access/me', null, false); check('/access/me without a token is 401', $r['code'] === 401, $r);
$r = call('GET', '/access/me', null, $bearer . 'x'); check('/access/me with a tampered token is 401', $r['code'] === 401, $r);
$r = call('GET', '/access/me', null, 'nope'); check('/access/me with a malformed token is 401', $r['code'] === 401, $r);
$r = call('GET', "/access/users/$userA"); check('/access/users/{nik} for an unknown NIK is empty, not 404', $r['code'] === 200 && $r['json']['data']['keys'] === [], $r);

echo "\n== catalog\n";
$r = call('POST', '/access/applications', ['kode' => $app, 'nama' => 'Sim app']); check('create application', $r['code'] === 200 && !empty($r['json']['data']['id']), $r);
$appId = $r['json']['data']['id'] ?? 0; $created['nodes'][] = ['applications', $appId];
$r = call('POST', '/access/applications', ['kode' => $app, 'nama' => 'Dup']); check('duplicate application kode is 409', $r['code'] === 409, $r);
$r = call('POST', '/access/applications', ['kode' => 'Bad Code', 'nama' => 'x']); check('kode with capitals/space is 400', $r['code'] === 400, $r);
$r = call('POST', '/access/applications', ['nama' => 'x']); check('missing kode is 400', $r['code'] === 400, $r);
$r = call('POST', '/access/modules', ['application_id' => 99999999, 'kode' => $mod, 'nama' => 'x']); check('module under a missing application is 404', $r['code'] === 404, $r);
$r = call('POST', '/access/modules', ['application_id' => $appId, 'kode' => $mod, 'nama' => 'Sim module']); check('create module', $r['code'] === 200, $r);
$modId = $r['json']['data']['id'] ?? 0; $created['nodes'][] = ['modules', $modId];
$r = call('POST', '/access/features', ['module_id' => $modId, 'kode' => $feat, 'nama' => 'Sim request']); check('create feature', $r['code'] === 200, $r);
$featId = $r['json']['data']['id'] ?? 0; $created['nodes'][] = ['features', $featId];
$ids = [];
foreach (['view', 'approve', 'reject'] as $a) {
	$r = call('POST', '/access/actions', ['feature_id' => $featId, 'kode' => $a, 'nama' => ucfirst($a)]);
	check("create action $a", $r['code'] === 200, $r);
	$ids[$a] = $r['json']['data']['id'] ?? 0; $created['nodes'][] = ['actions', $ids[$a]];
}
$r = call('PATCH', "/access/applications/$appId", ['kode' => 'other']); check('changing kode is 400', $r['code'] === 400, $r);
$r = call('PATCH', "/access/applications/$appId", ['nama' => 'Sim app renamed']); check('rename application', $r['code'] === 200 && $r['json']['data']['nama'] === 'Sim app renamed', $r);
$r = call('DELETE', "/access/applications/$appId"); check('deleting an application with modules is 409', $r['code'] === 409, $r);
$r = call('DELETE', '/access/actions/99999999'); check('deleting a missing node is 404', $r['code'] === 404, $r);
$r = call('GET', '/access/catalog');
$found = array_values(array_filter($r['json']['data'] ?? [], fn($x) => $x['kode'] === $app));
check('catalog tree shows the new application with 3 actions', $r['code'] === 200 && count($found[0]['modules'][0]['features'][0]['actions'] ?? []) === 3, $r);

echo "\n== roles\n";
$roleName = "sim_role_$run";
$r = call('POST', '/access/roles', ['nama' => $roleName, 'keterangan' => 'test']); check('create role', $r['code'] === 200, $r);
$roleId = $r['json']['data']['id'] ?? 0; $created['roles'][] = $roleId;
$r = call('POST', '/access/roles', ['nama' => $roleName]); check('duplicate role name is 409', $r['code'] === 409, $r);
$r = call('PUT', "/access/roles/$roleId/actions", ['action_ids' => [$ids['approve'], $ids['approve'], 99999999]]); check('role with an unknown action id is 400', $r['code'] === 400, $r);
$r = call('PUT', "/access/roles/$roleId/actions", ['action_ids' => [$ids['approve'], $ids['approve']]]);
check('set role actions (duplicates ignored)', $r['code'] === 200 && count($r['json']['data']['actions']) === 1 && $r['json']['data']['actions'][0]['key'] === $key('approve'), $r);
$r = call('GET', "/access/roles/$roleId"); check('show role lists its action keys', ($r['json']['data']['actions'][0]['key'] ?? '') === $key('approve'), $r);
$r = call('GET', '/access/roles'); $row = array_values(array_filter($r['json']['data'] ?? [], fn($x) => $x['id'] === $roleId));
check('role list counts actions', ($row[0]['jumlah_action'] ?? null) === 1, $r);

echo "\n== user grants (the brief's example: A approve+reject, B approve only, C approve through a role)\n";
$r = call('PUT', "/access/users/$userA/grants", ['action_ids' => [$ids['approve'], $ids['reject']], 'role_ids' => []]); check('grant A approve+reject', $r['code'] === 200, $r);
$r = call('PUT', "/access/users/$userB/grants", ['action_ids' => [$ids['approve']], 'role_ids' => []]); check('grant B approve only', $r['code'] === 200, $r);
$r = call('PUT', "/access/users/$userC/grants", ['action_ids' => [], 'role_ids' => [$roleId]]); check('give C the role', $r['code'] === 200 && ($r['json']['data']['roles'][0]['id'] ?? 0) === $roleId, $r);
$r = call('PUT', "/access/users/$userC/grants", ['action_ids' => [99999999], 'role_ids' => []]); check('grant with an unknown action id is 400', $r['code'] === 400, $r);
$r = call('PUT', "/access/users/$userC/grants", ['action_ids' => []]); check('grant without role_ids is 400', $r['code'] === 400, $r);
$r = call('PUT', "/access/users/$userC/grants", ['action_ids' => [], 'role_ids' => [99999999]]); check('grant with an unknown role id is 400', $r['code'] === 400, $r);
$eff = fn($n) => call('GET', "/access/users/$n")['json']['data']['keys'] ?? null;
check('A has approve and reject', $eff($userA) === [$key('approve'), $key('reject')]);
check('B has only approve', $eff($userB) === [$key('approve')]);
check('C still has approve through the role after the rejected calls', $eff($userC) === [$key('approve')]);
$r = call('GET', "/access/users/$userA/grants"); check('grants view shows the direct actions of A', count($r['json']['data']['actions'] ?? []) === 2, $r);
$r = call('GET', "/access/users/$userA"); $t = $r['json']['data']['tree'][0] ?? [];
check('tree is app > module > feature > actions', ($t['key'] ?? '') === $app && ($t['modules'][0]['features'][0]['actions'][0]['key'] ?? '') === $key('approve'), $r);

echo "\n== effective access rules\n";
$r = call('PUT', "/access/users/$userB/grants", ['action_ids' => [$ids['approve']], 'role_ids' => [$roleId]]);
check('B with approve directly AND through the role: key listed once', $eff($userB) === [$key('approve')]);
$r = call('GET', "/access/users/$userC/grants"); $inh = $r['json']['data']['inherited'] ?? [];
check('grants of C list approve as inherited from the role', count($inh) === 1 && $inh[0]['key'] === $key('approve')
	&& ($inh[0]['roles'] ?? []) === [['id' => $roleId, 'nama' => $roleName]] && ($r['json']['data']['actions'] ?? null) === [], $r);
$r = call('GET', "/access/users/$userB/grants");
check('grants of B list approve both as direct and as inherited', ($r['json']['data']['actions'][0]['key'] ?? '') === $key('approve')
	&& ($r['json']['data']['inherited'][0]['key'] ?? '') === $key('approve'), $r);
$r = call('GET', "/access/users/$userA/grants"); check('grants of A (no role) have an empty inherited list', ($r['json']['data']['inherited'] ?? null) === [], $r);
$r = call('PATCH', "/access/features/$featId", ['aktif' => false]); check('deactivate the feature', $r['code'] === 200 && $r['json']['data']['aktif'] === 0, $r);
check('inactive feature hides its actions for A', $eff($userA) === []);
call('PATCH', "/access/features/$featId", ['aktif' => true]);
call('PATCH', "/access/actions/{$ids['reject']}", ['aktif' => false]);
check('inactive action disappears, the others stay', $eff($userA) === [$key('approve')]);
call('PATCH', "/access/actions/{$ids['reject']}", ['aktif' => true]);
$r = call('DELETE', "/access/actions/{$ids['approve']}"); check('deleting a granted action is 409', $r['code'] === 409, $r);
$r = call('DELETE', "/access/roles/$roleId"); check('deleting a role that users hold is 409', $r['code'] === 409, $r);
// A real reset would change a password and send an email, so only the no-side-effect case is automated
$r = call('POST', '/access/users/0000000000/reset-password'); check('admin reset password of an unknown nik fails', $r['code'] === 400 && ($r['json']['success'] ?? null) === false, $r);

echo "\n== permission guard (needs a login without the manage keys)\n";
$lowNik = getenv('E2E_LOW_NIK'); $lowPass = getenv('E2E_LOW_PASSWORD');
if ($lowNik && $lowPass) {
	$l = login($lowNik, $lowPass); $lowToken = $l['json']['remember_token'] ?? null;
	check('low-privilege login works', $l['code'] === 200 && $lowToken, $l);
	$r = call('GET', '/access/catalog', null, $lowToken); check('catalog is 403 without access.admin.catalog.manage', $r['code'] === 403, $r);
	$r = call('GET', "/access/users/$userA/grants", null, $lowToken); check('grants is 403 without access.admin.user_access.manage', $r['code'] === 403, $r);
	$r = call('POST', "/access/users/$userA/reset-password", null, $lowToken); check('admin reset password is 403 without access.admin.user_access.manage', $r['code'] === 403, $r);
	$r = call('GET', "/access/users/$userA", null, $lowToken); check('reading someone else access is 403', $r['code'] === 403, $r);
	$r = call('GET', "/access/users/$lowNik", null, $lowToken); check('reading your own access is allowed', $r['code'] === 200, $r);
} else {
	echo "  SKIP set E2E_LOW_NIK and E2E_LOW_PASSWORD to test the 403 cases\n";
}

echo "\n== cleanup\n";
foreach ([$userA, $userB, $userC] as $n) call('PUT', "/access/users/$n/grants", ['action_ids' => [], 'role_ids' => []]);
foreach ($created['roles'] as $id) { $r = call('DELETE', "/access/roles/$id"); check("delete role $id", $r['code'] === 200, $r); }
foreach (array_reverse($created['nodes']) as [$level, $id]) { $r = call('DELETE', "/access/$level/$id"); check("delete $level/$id", $r['code'] === 200, $r); }
$r = call('GET', '/access/catalog'); check('no sim_ application left', !array_filter($r['json']['data'] ?? [], fn($x) => str_starts_with($x['kode'], 'sim_')), $r);

summary();
