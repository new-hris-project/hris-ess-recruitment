<?php

namespace Tests\Feature;

use App\Http\Controllers\SopController;
use App\Models\SopModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Support\DinasDatabaseTestCase;

/**
 * GET /sop and GET /sop_manage: the public list shows active SOP with their kode, the manager list shows every SOP including
 * deleted ones. The public list also says which write actions the caller may use (sop_actions, from a faked api-users-new).
 * In-memory SQLite, no configured server is contacted.
 */
class SopListTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.users_api.url' => 'http://users.test']);
        DB::connection('ess_transaction')->getSchemaBuilder()->create((new SopModel())->getTable(), function (Blueprint $table): void {
            $table->string('kode')->primary();
            $table->string('nama');
            $table->string('file_url');
            $table->integer('aktif')->default(1);
            $table->string('created_by')->nullable();
            $table->string('updated_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        DB::table((new SopModel())->getTable())->insert([
            ['kode' => 'SOP002', 'nama' => 'SOP Dinas', 'file_url' => 'https://example.test/dinas.pdf', 'aktif' => 0, 'created_by' => 'EMP'],
            ['kode' => 'SOP001', 'nama' => 'SOP Cuti', 'file_url' => 'https://example.test/cuti.pdf', 'aktif' => 1, 'created_by' => 'EMP'],
        ]);
    }

    public function test_the_public_list_has_only_active_sop_and_includes_the_kode(): void
    {
        $sent = $this->call_list('list_sop');

        $this->assertSame([['nama_sop' => 'SOP Cuti', 'file' => 'https://example.test/cuti.pdf', 'kode' => 'SOP001']], $sent['data']->all());
    }

    public function test_the_manager_list_has_every_sop_including_deleted_ones(): void
    {
        $sent = $this->call_list('list_sop_manage');

        $this->assertSame([
            ['kode' => 'SOP001', 'nama' => 'SOP Cuti', 'file_url' => 'https://example.test/cuti.pdf', 'aktif' => 1],
            ['kode' => 'SOP002', 'nama' => 'SOP Dinas', 'file_url' => 'https://example.test/dinas.pdf', 'aktif' => 0],
        ], $sent['data']->all());
    }

    public function test_sop_actions_lists_the_write_keys_the_caller_holds(): void
    {
        $this->fakeKeys(['ess_mobile.sop.sop.delete', 'ess_mobile.sop.sop.create', 'ess_mobile.other.x.view']);

        $this->assertSame(['create', 'delete'], $this->call_list('list_sop')['sop_actions']);
    }

    public function test_sop_actions_has_all_three_for_a_holder_of_every_key(): void
    {
        $this->fakeKeys(['ess_mobile.sop.sop.create', 'ess_mobile.sop.sop.edit', 'ess_mobile.sop.sop.delete']);

        $this->assertSame(['create', 'edit', 'delete'], $this->call_list('list_sop')['sop_actions']);
    }

    public function test_sop_actions_is_empty_without_keys(): void
    {
        $this->fakeKeys([]);

        $this->assertSame([], $this->call_list('list_sop')['sop_actions']);
    }

    public function test_sop_actions_is_empty_and_the_list_still_works_when_the_access_service_fails(): void
    {
        Http::fake(['http://users.test/*' => Http::response([], 500)]);

        $sent = $this->call_list('list_sop');

        $this->assertSame([], $sent['sop_actions']);
        $this->assertCount(1, $sent['data']);
    }

    public function test_sop_actions_is_empty_when_the_caller_is_unknown(): void
    {
        Http::fake();

        $this->assertSame([], $this->call_list('list_sop', null)['sop_actions']);
        Http::assertNothingSent();
    }

    public function test_only_the_edit_key_opens_the_manager_list(): void
    {
        $map = config('access_routes');

        $this->assertSame('ess_mobile.sop.sop.edit', $map['GET sop_manage']);
        $this->assertNull($map['GET sop']);
    }

    /** @param list<string> $keys */
    private function fakeKeys(array $keys): void
    {
        Http::fake(['http://users.test/api/access/me' => Http::response(['success' => true, 'data' => ['keys' => $keys, 'tree' => []]])]);
    }

    /** @return array<string, mixed> the payload the endpoint sent */
    private function call_list(string $method, ?string $nik = 'EMP'): array
    {
        $request = Request::create('/api/sop', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer 1|token']);
        if ($nik !== null) $request->attributes->set('nik', $nik);

        $controller = new class extends SopController {
            public function jsonTrue($param = false): never
            {
                throw new SopListSent((array) $param);
            }
        };
        try {
            $method === 'list_sop' ? $controller->list_sop($request) : $controller->$method();
        } catch (SopListSent $sent) {
            return $sent->payload;
        }
        $this->fail("$method() sent no response");
    }
}

class SopListSent extends RuntimeException
{
    /** @param array<string, mixed> $payload */
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
