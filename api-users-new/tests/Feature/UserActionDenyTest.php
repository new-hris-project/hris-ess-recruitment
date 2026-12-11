<?php

namespace Tests\Feature;

use App\Http\Controllers\UserGrantController;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Per-user deny list: effective access = direct + role actions - denied. */
class UserActionDenyTest extends TestCase
{
    private const ADMIN = '9900000002';
    private const USER = '9900000003';

    private UserGrantController $controller;

    protected function setUp(): void
    {
        parent::setUp();

        $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
        config(['database.default' => 'testing', 'database.connections' => ['testing' => $sqlite, 'access' => $sqlite]]);
        // the default connection of the app is "access" (MariaDB): close every connection opened while booting
        foreach (['testing', 'access', 'corpu'] as $connection) {
            DB::purge($connection);
        }
        $this->app->instance('db_prefix', '');
        config(['services.hris_api_v1' => ['url' => 'http://hris.test/hris-api/v1', 'key' => 'hk_test']]);
        Http::fake(['hris.test/hris-api/v1/employees/batch' => Http::response(['data' => [['employee_no' => self::USER, 'full_name' => 'Budi']]])]);

        // BaseController::exit() terminates PHP; replace only that transport boundary.
        $this->controller = new class extends UserGrantController {
            public function exit($res, $code, $encrypt = false): JsonResponse
            {
                return response()->json($res, $code);
            }
        };

        $db = DB::connection('access');
        foreach ([
            'CREATE TABLE mst_application (id INTEGER PRIMARY KEY, kode TEXT, nama TEXT, aktif INTEGER)',
            'CREATE TABLE mst_module (id INTEGER PRIMARY KEY, application_id INTEGER, kode TEXT, nama TEXT, aktif INTEGER)',
            'CREATE TABLE mst_feature (id INTEGER PRIMARY KEY, module_id INTEGER, kode TEXT, nama TEXT, aktif INTEGER)',
            'CREATE TABLE mst_action (id INTEGER PRIMARY KEY, feature_id INTEGER, kode TEXT, nama TEXT, aktif INTEGER)',
            'CREATE TABLE mst_role (id INTEGER PRIMARY KEY, nama TEXT)',
            'CREATE TABLE trn_role_action (role_id INTEGER, action_id INTEGER, created_at TEXT, PRIMARY KEY (role_id, action_id))',
            'CREATE TABLE trn_user_role (nik TEXT, role_id INTEGER, created_at TEXT, created_by TEXT, PRIMARY KEY (nik, role_id))',
            'CREATE TABLE trn_user_action (nik TEXT, action_id INTEGER, created_at TEXT, created_by TEXT, PRIMARY KEY (nik, action_id))',
            'CREATE TABLE trn_user_action_deny (nik TEXT, action_id INTEGER, created_at TEXT, created_by TEXT, PRIMARY KEY (nik, action_id))',
        ] as $sql) {
            $db->statement($sql);
        }

        $db->table('mst_application')->insert(['id' => 1, 'kode' => 'hris_web', 'nama' => 'HRIS Web', 'aktif' => 1]);
        $db->table('mst_module')->insert(['id' => 1, 'application_id' => 1, 'kode' => 'hr', 'nama' => 'HR', 'aktif' => 1]);
        $db->table('mst_feature')->insert(['id' => 1, 'module_id' => 1, 'kode' => 'loan', 'nama' => 'Loan', 'aktif' => 1]);
        $db->table('mst_action')->insert([
            ['id' => 1, 'feature_id' => 1, 'kode' => 'view', 'nama' => 'View', 'aktif' => 1],
            ['id' => 2, 'feature_id' => 1, 'kode' => 'edit', 'nama' => 'Edit', 'aktif' => 1],
            ['id' => 3, 'feature_id' => 1, 'kode' => 'delete', 'nama' => 'Delete', 'aktif' => 1],
        ]);
        // Role 2 gives view + edit, role 3 gives edit + delete (edit comes from both roles).
        $db->table('mst_role')->insert([['id' => 2, 'nama' => 'HRIS Super Admin'], ['id' => 3, 'nama' => 'Loan Admin']]);
        $db->table('trn_role_action')->insert([
            ['role_id' => 2, 'action_id' => 1], ['role_id' => 2, 'action_id' => 2],
            ['role_id' => 3, 'action_id' => 2], ['role_id' => 3, 'action_id' => 3],
        ]);
    }

    private function saveGrants(array $body): TestResponse
    {
        $request = Request::create('/', 'PUT', $body);
        $request->attributes->set('nik', self::ADMIN);

        return TestResponse::fromBaseResponse($this->controller->update($request, self::USER));
    }

    private function assignRole(int $roleId, string $mode): TestResponse
    {
        $request = Request::create('/', 'POST', ['niks' => [self::USER], 'mode' => $mode]);
        $request->attributes->set('nik', self::ADMIN);

        return TestResponse::fromBaseResponse($this->controller->assignRole($request, $roleId));
    }

    private function denied(): array
    {
        return DB::connection('access')->table('trn_user_action_deny')->where('nik', self::USER)->orderBy('action_id')->pluck('action_id')->all();
    }

    public function test_denied_role_action_is_removed_from_effective_access(): void
    {
        $this->saveGrants(['action_ids' => [], 'role_ids' => [2], 'denied_action_ids' => [2]])->assertOk();

        $this->assertSame(['hris_web.hr.loan.view'], Access::keys(self::USER));
    }

    public function test_deny_beats_a_second_role_that_also_gives_the_action(): void
    {
        $this->saveGrants(['action_ids' => [], 'role_ids' => [2, 3], 'denied_action_ids' => [2]])->assertOk();

        $this->assertSame(['hris_web.hr.loan.delete', 'hris_web.hr.loan.view'], Access::keys(self::USER));
    }

    public function test_action_not_given_by_the_roles_cannot_be_denied(): void
    {
        $response = $this->saveGrants(['action_ids' => [], 'role_ids' => [2], 'denied_action_ids' => [3]]);

        $response->assertStatus(400)->assertJsonPath('message', "One or more denied_action_ids are not given by the user's roles");
        $this->assertSame([], $this->denied());
    }

    public function test_action_cannot_be_both_added_and_denied(): void
    {
        $response = $this->saveGrants(['action_ids' => [2], 'role_ids' => [2], 'denied_action_ids' => [2]]);

        $response->assertStatus(400)->assertJsonPath('message', 'An action cannot be both added and denied');
    }

    public function test_missing_field_keeps_denies_and_empty_list_clears_them(): void
    {
        $this->saveGrants(['action_ids' => [], 'role_ids' => [2], 'denied_action_ids' => [2]])->assertOk();

        $this->saveGrants(['action_ids' => [], 'role_ids' => [2]])->assertOk();
        $this->assertSame([2], $this->denied());

        $this->saveGrants(['action_ids' => [], 'role_ids' => [2], 'denied_action_ids' => []])->assertOk();
        $this->assertSame([], $this->denied());
    }

    public function test_missing_field_refuses_a_direct_grant_of_a_kept_deny(): void
    {
        $this->saveGrants(['action_ids' => [], 'role_ids' => [2], 'denied_action_ids' => [2]])->assertOk();

        $this->saveGrants(['action_ids' => [2], 'role_ids' => [2]])
            ->assertStatus(400)->assertJsonPath('message', 'An action cannot be both added and denied');
        $this->assertSame([2], $this->denied());
    }

    public function test_removing_the_role_drops_its_denies_but_keeps_those_another_role_still_gives(): void
    {
        $this->saveGrants(['action_ids' => [], 'role_ids' => [2, 3], 'denied_action_ids' => [1, 2]])->assertOk();

        // Role 2 goes: view is gone with it, edit is still given by role 3.
        $this->saveGrants(['action_ids' => [], 'role_ids' => [3]])->assertOk();

        $this->assertSame([2], $this->denied());
    }

    public function test_bulk_role_remove_drops_denies_and_adding_the_role_back_starts_clean(): void
    {
        $this->saveGrants(['action_ids' => [], 'role_ids' => [2, 3], 'denied_action_ids' => [1, 2]])->assertOk();

        // Role 2 goes: the deny on view is pruned, the one on edit stays because role 3 still gives edit.
        $this->assignRole(2, 'remove')->assertOk();
        $this->assertSame([2], $this->denied());

        $this->assignRole(2, 'add')->assertOk();
        $this->assertSame([2], $this->denied());
        $this->assertContains('hris_web.hr.loan.view', Access::keys(self::USER));
    }

    public function test_grants_and_list_report_the_denies_and_inherited_still_lists_them(): void
    {
        $this->saveGrants(['action_ids' => [], 'role_ids' => [2], 'denied_action_ids' => [2]])->assertOk();

        $detail = $this->controller->show(self::USER)->getData(true)['data'];
        $this->assertSame(['hris_web.hr.loan.edit'], array_column($detail['denied_actions'], 'key'));
        $this->assertSame(['hris_web.hr.loan.edit', 'hris_web.hr.loan.view'], array_column($detail['inherited'], 'key'));

        $list = $this->controller->index(Request::create('/', 'GET'))->getData(true)['data'];
        $this->assertSame(1, $list[0]['jumlah_denied']);
    }
}
