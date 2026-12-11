<?php

namespace Tests\Feature;

use App\Http\Controllers\AccessController;
use App\Http\Controllers\LoginController;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EssSessionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Replace every configured connection before any query can reach MariaDB.
        $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
        config(['database.default' => 'testing', 'database.connections' => [
            'testing' => $sqlite, 'access' => $sqlite,
        ]]);
        // the default connection of the app is "access" (MariaDB): close every connection opened while booting
        foreach (['testing', 'access', 'corpu'] as $connection) {
            DB::purge($connection);
        }
        $this->app->instance('db_prefix', '');
        // full-api: employees come from the HRIS API v1, never from hr_master_2026 / hr_transaksi_2026
        config(['services.hris_api_v1' => ['url' => 'http://hris.test/hris-api/v1', 'key' => 'hk_test']]);
        URL::forceRootUrl('http://localhost');
        Carbon::setTestNow(Carbon::parse('2026-11-04 10:00:00'));

        // BaseController::exit() terminates PHP; replace only that transport boundary.
        $this->app->bind(AccessController::class, fn (): AccessController => new class extends AccessController {
            public function exit(mixed $res, mixed $code, mixed $encrypt = false): JsonResponse
            {
                return response()->json($res, $code);
            }
        });
        $this->app->bind(LoginController::class, fn (): LoginController => new class extends LoginController {
            public function exit(mixed $res, mixed $code, mixed $encrypt = false): JsonResponse
            {
                return response()->json($res, $code);
            }
        });

        foreach ([
            'CREATE TABLE personal_access_token (id INTEGER PRIMARY KEY AUTOINCREMENT, nik TEXT, name TEXT NOT NULL, token TEXT UNIQUE, last_used_at TEXT, expires_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE users (id INTEGER PRIMARY KEY, nik TEXT, password TEXT, is_ess_mobile INTEGER, is_hris_web INTEGER, is_password_changed INTEGER, last_login_at TEXT, last_login_ip TEXT, remember_token TEXT, created_at TEXT, updated_at TEXT)',
        ] as $sql) {
            DB::statement($sql);
        }
        foreach ([
            'CREATE TABLE mst_application (id INTEGER PRIMARY KEY, kode TEXT, nama TEXT, aktif INTEGER)',
            'CREATE TABLE mst_module (id INTEGER PRIMARY KEY, application_id INTEGER REFERENCES mst_application(id), kode TEXT, nama TEXT, aktif INTEGER)',
            'CREATE TABLE mst_feature (id INTEGER PRIMARY KEY, module_id INTEGER REFERENCES mst_module(id), kode TEXT, nama TEXT, aktif INTEGER)',
            'CREATE TABLE mst_action (id INTEGER PRIMARY KEY, feature_id INTEGER REFERENCES mst_feature(id), kode TEXT, nama TEXT, aktif INTEGER)',
            'CREATE TABLE mst_role (id INTEGER PRIMARY KEY, nama TEXT)',
            'CREATE TABLE trn_role_action (role_id INTEGER REFERENCES mst_role(id), action_id INTEGER REFERENCES mst_action(id), PRIMARY KEY (role_id, action_id))',
            'CREATE TABLE trn_user_role (nik TEXT, role_id INTEGER REFERENCES mst_role(id), created_at TEXT, created_by TEXT, PRIMARY KEY (nik, role_id))',
            'CREATE TABLE trn_user_action (nik TEXT, action_id INTEGER REFERENCES mst_action(id), PRIMARY KEY (nik, action_id))',
            'CREATE TABLE trn_user_action_deny (nik TEXT, action_id INTEGER REFERENCES mst_action(id), created_at TEXT, created_by TEXT, PRIMARY KEY (nik, action_id))',
        ] as $sql) {
            DB::connection('access')->statement($sql);
        }

        $db = DB::connection('access');
        $db->table('mst_application')->insert(['id' => 1, 'kode' => 'ess_mobile', 'nama' => 'ESS Mobile', 'aktif' => 1]);
        $db->table('mst_module')->insert(['id' => 1, 'application_id' => 1, 'kode' => 'sop', 'nama' => 'SOP', 'aktif' => 1]);
        $db->table('mst_feature')->insert(['id' => 1, 'module_id' => 1, 'kode' => 'sop', 'nama' => 'SOP', 'aktif' => 1]);
        $db->table('mst_action')->insert(['id' => 1, 'feature_id' => 1, 'kode' => 'view', 'nama' => 'View', 'aktif' => 1]);
        $db->table('mst_role')->insert([['id' => 4, 'nama' => 'ESS Super Admin'], ['id' => 7, 'nama' => 'Other role']]);
        $db->table('trn_role_action')->insert(['role_id' => 4, 'action_id' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function token(string $application, ?string $expiresAt): string
    {
        $id = DB::table('personal_access_token')->insertGetId([
            'nik' => '9900000002', 'name' => $application, 'token' => 'test-secret', 'expires_at' => $expiresAt,
        ]);

        return $id . '|' . Crypt::encryptString('test-secret');
    }

    private function headers(string $token): array
    {
        return ['Authorization' => 'Bearer ' . $token, 'User-Agent' => 'PostmanRuntime/ess-session-test'];
    }

    public function test_existing_ess_session_still_loads_permissions_days_after_expiry(): void
    {
        $token = $this->token('ess_mobile', '2026-11-02 10:00:00');

        $this->getJson('/api/access/me', $this->headers($token))
            ->assertOk()->assertJsonPath('data.keys', ['ess_mobile.sop.sop.view'])
            ->assertJsonPath('data.tree.0.kode', 'ess_mobile');
    }

    public function test_ess_permission_lookup_restores_role_four_without_relogin(): void
    {
        $token = $this->token('ess_mobile', '2026-11-05 10:00:00');

        $this->getJson('/api/access/me', $this->headers($token))
            ->assertOk()->assertJsonPath('data.keys', ['ess_mobile.sop.sop.view']);
        $this->assertDatabaseHas('trn_user_role', [
            'nik' => '9900000002', 'role_id' => 4, 'created_by' => 'system',
        ], 'access');

        DB::connection('access')->table('trn_user_role')->where('nik', '9900000002')->where('role_id', 4)->delete();

        $this->getJson('/api/access/me', $this->headers($token))
            ->assertOk()->assertJsonPath('data.keys', ['ess_mobile.sop.sop.view']);
        $this->assertDatabaseHas('trn_user_role', ['nik' => '9900000002', 'role_id' => 4], 'access');
    }

    public function test_role_restoration_preserves_other_grants_and_does_not_duplicate_role_four(): void
    {
        DB::connection('access')->table('trn_user_role')->insert(['nik' => '9900000002', 'role_id' => 7]);
        DB::connection('access')->table('trn_user_action')->insert(['nik' => '9900000002', 'action_id' => 1]);
        $token = $this->token('ess_mobile', '2026-11-05 10:00:00');

        for ($i = 0; $i < 2; $i++) {
            $this->getJson('/api/access/me', $this->headers($token))
                ->assertOk()->assertJsonPath('data.keys', ['ess_mobile.sop.sop.view']);
        }

        $this->assertDatabaseCount('trn_user_role', 2, 'access');
        $this->assertDatabaseHas('trn_user_role', ['nik' => '9900000002', 'role_id' => 7], 'access');
        $this->assertDatabaseHas('trn_user_action', ['nik' => '9900000002', 'action_id' => 1], 'access');
    }

    public function test_null_expiry_ess_token_remains_usable_a_year_later(): void
    {
        $token = $this->token('ess_mobile', null);
        Carbon::setTestNow(Carbon::parse('2027-11-04 10:00:00'));

        $this->getJson('/api/access/me', $this->headers($token))
            ->assertOk()->assertJsonPath('data.keys', ['ess_mobile.sop.sop.view']);
    }

    public function test_expired_non_ess_tokens_are_rejected_even_when_request_claims_ess(): void
    {
        foreach (['hris_web', 'informance_mobile'] as $application) {
            DB::table('personal_access_token')->delete();
            $token = $this->token($application, '2026-11-03 10:00:00');

            $this->getJson('/api/access/me?app_name=ess_mobile', $this->headers($token))
                ->assertUnauthorized()->assertJsonPath('expired_token', true);
        }

        $this->assertDatabaseCount('trn_user_role', 0, 'access');
    }

    public function test_valid_non_ess_session_does_not_receive_role_four(): void
    {
        $token = $this->token('hris_web', '2026-11-05 10:00:00');

        $this->getJson('/api/access/me?app_name=ess_mobile', $this->headers($token))
            ->assertOk()->assertJsonPath('data.keys', []);
        $this->assertDatabaseCount('trn_user_role', 0, 'access');
    }

    public function test_invalid_or_deleted_ess_token_cannot_restore_permissions(): void
    {
        $token = $this->token('ess_mobile', null);
        $this->getJson('/api/access/me', $this->headers('1|' . Crypt::encryptString('wrong-secret')))
            ->assertUnauthorized();
        DB::table('personal_access_token')->delete();

        $this->getJson('/api/access/me', $this->headers($token))->assertUnauthorized();
        $this->assertDatabaseCount('trn_user_role', 0, 'access');
    }

    /** $hris true = HRIS answers that the employee may log in; false = the test fakes HRIS itself. */
    private function seedLoginUser(bool $hris = true): void
    {
        if ($hris) {
            $this->fakeHris(true);
        }
        DB::table('users')->insert([
            'id' => 1, 'nik' => '9900000002', 'password' => Crypt::encryptString('test-password'),
            'is_ess_mobile' => 1, 'is_hris_web' => 1, 'is_password_changed' => 1,
        ]);
    }

    /** HRIS API v1 answers for employee 9900000002. $canLogin false = resigned before today. */
    private function fakeHris(bool $canLogin): void
    {
        Http::fake([
            'hris.test/hris-api/v1/employees/9900000002/status' => Http::response(['data' => [
                'employee_no' => '9900000002', 'active' => $canLogin, 'termination_date' => $canLogin ? null : '2026-11-01', 'can_login' => $canLogin,
            ]]),
            'hris.test/hris-api/v1/employees/9900000002' => Http::response(['data' => [
                'employee_no' => '9900000002', 'full_name' => 'Test Employee', 'office_email' => null, 'personal_email' => 'te@example.test',
                'phone_1' => null, 'phone_2' => '0812', 'join_date' => '2024-09-11', 'business_group_code' => 'SGR',
                'company_code' => 'J05', 'company_name' => 'PT Contoh', 'department_code' => 'D1', 'department_name' => 'IT',
                'job_level_code' => 'C3', 'job_level_name' => 'Officer', 'job_title_code' => 'JD1', 'job_title_name' => 'Programmer',
                'location_code' => 'OF01', 'location_name' => 'Jakarta Office',
            ]]),
            'hris.test/hris-api/v1/masters/locations/OF01' => Http::response(['data' => ['code' => 'OF01', 'attributes' => ['kode_lokasi_grup' => 'JKT']]]),
            'hris.test/hris-api/v1/masters/departments/D1' => Http::response(['data' => ['code' => 'D1', 'attributes' => ['kode_tipe_organisasi' => 'IT']]]),
            'hris.test/hris-api/v1/masters/organization-types/IT' => Http::response(['data' => ['code' => 'IT', 'name' => 'INFORMATION TECHNOLOGY']]),
            '*' => Http::response(['message' => 'Not found'], 404),
        ]);
    }

    public function test_login_profile_comes_from_the_hris_api_with_the_old_keys(): void
    {
        $this->seedLoginUser();

        $this->postJson('/api/login', [
            'nik' => '9900000002', 'password' => 'test-password', 'app_name' => 'hris_web', 'notification_id' => 'n1',
        ], ['User-Agent' => 'PostmanRuntime/ess-session-test'])->assertOk()->assertJsonPath('data', [
            'nik' => '9900000002', 'nama' => 'Test Employee', 'email' => 'te@example.test', 'no_telp' => '0812', 'photo' => '',
            'tgl_bergabung' => '2024-09-11', 'notification_id' => 'n1', 'kode_group_perusahaan' => 'SGR', 'kode_wilayah_perusahaan' => 'JKT',
            'kode_perusahaan' => 'J05', 'nama_perusahaan' => 'PT Contoh', 'group_department' => 'INFORMATION TECHNOLOGY',
            'kode_department' => 'D1', 'nama_department' => 'IT', 'kode_tingkat_jabatan' => 'C3', 'nama_tingkat_jabatan' => 'Officer',
            'kode_posisi' => 'JD1', 'nama_posisi' => 'Programmer', 'kode_lokasi' => 'OF01', 'nama_lokasi' => 'Jakarta Office', 'must_change_password' => false,
        ]);
        Http::assertSent(fn ($r) => $r->hasHeader('X-Service-Key', 'hk_test'));
    }

    public function test_login_is_refused_when_hris_says_the_employee_cannot_log_in(): void
    {
        $this->seedLoginUser(false);
        $this->fakeHris(false);

        $this->postJson('/api/login', [
            'nik' => '9900000002', 'password' => 'test-password', 'app_name' => 'ess_mobile', 'notification_id' => '',
        ])->assertJsonPath('success', false)->assertJsonPath('message', 'Employee terminated');
        $this->assertDatabaseCount('personal_access_token', 0);
    }

    public function test_login_is_refused_without_a_token_when_hris_is_down(): void
    {
        $this->seedLoginUser(false);
        Http::fake(['*' => Http::response('', 500)]);

        $this->postJson('/api/login', [
            'nik' => '9900000002', 'password' => 'test-password', 'app_name' => 'ess_mobile', 'notification_id' => '',
        ])->assertJsonPath('success', false)->assertJsonPath('message', 'HRIS is not available, please try again later');
        $this->assertDatabaseCount('personal_access_token', 0);
    }

    public function test_new_ess_login_issues_non_expiring_token_and_role_four(): void
    {
        $this->seedLoginUser();

        $response = $this->postJson('/api/login', [
            'nik' => '9900000002', 'password' => 'test-password', 'app_name' => 'ess_mobile', 'notification_id' => '',
        ], ['User-Agent' => 'PostmanRuntime/ess-session-test']);

        $response->assertOk()->assertJsonPath('success', true)->assertJsonPath('token_expired_datetime', null)
            ->assertJsonPath('access.keys', ['ess_mobile.sop.sop.view']);
        $this->assertDatabaseHas('personal_access_token', ['name' => 'ess_mobile', 'expires_at' => null]);

        Carbon::setTestNow(Carbon::parse('2027-11-04 10:00:00'));
        $this->getJson('/api/access/me', $this->headers($response->json('remember_token')))
            ->assertOk()->assertJsonPath('data.keys', ['ess_mobile.sop.sop.view']);
    }

    public function test_new_hris_login_keeps_twenty_four_hour_expiry(): void
    {
        $this->seedLoginUser();

        $this->postJson('/api/login', [
            'nik' => '9900000002', 'password' => 'test-password', 'app_name' => 'hris_web', 'notification_id' => '',
        ], ['User-Agent' => 'PostmanRuntime/ess-session-test'])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('personal_access_token', ['name' => 'hris_web', 'expires_at' => '2026-11-05 10:00:00']);
        $this->assertDatabaseCount('trn_user_role', 0, 'access');
    }
}
