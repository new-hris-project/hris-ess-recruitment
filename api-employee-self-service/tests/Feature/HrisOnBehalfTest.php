<?php

namespace Tests\Feature;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\HrisOnBehalf;
use App\Models\BiodataModel;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * HRIS Request Leave asks ESS on behalf of an employee (routes hris/*, the user 10-12-2026): only with the service key, only for
 * an employee in mst_biodata, and getNik then gives that employee. Reads only; the answer of a test route stands in for the
 * controllers (their jsonTrue ends the process).
 */
class HrisOnBehalfTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        config(['services.hris_ess.service_key' => 'k-test-ess']);
        Route::middleware([HrisOnBehalf::class])->get('/api/hris/test_nik', fn () => response()->json([
            'nik' => (new class extends BaseController {})->getNik(null),
        ]));
        Route::middleware([HrisOnBehalf::class.':service'])->get('/api/hris/test_service', fn () => response()->json([
            'service' => request()->attributes->get(HrisOnBehalf::SERVICE), 'nik' => request()->attributes->get(HrisOnBehalf::NIK),
        ]));
    }

    public function test_without_the_key_the_routes_do_not_exist(): void
    {
        $this->getJson('/api/hris/test_nik', ['X-Nik' => '1'])->assertNotFound();
        $this->getJson('/api/hris/test_nik', ['X-Service-Key' => 'wrong', 'X-Nik' => '1'])->assertNotFound();
        config(['services.hris_ess.service_key' => '']);
        $this->getJson('/api/hris/test_nik', ['X-Service-Key' => '', 'X-Nik' => '1'])->assertNotFound();
    }

    public function test_the_employee_of_x_nik_is_the_caller(): void
    {
        $this->getJson('/api/hris/test_nik', ['X-Service-Key' => 'k-test-ess', 'X-Nik' => 'no such nik'])->assertNotFound()->assertJsonPath('success', false);
        $this->getJson('/api/hris/test_nik', ['X-Service-Key' => 'k-test-ess', 'X-Nik' => '0000000000000'])->assertNotFound();

        $nik = (string) BiodataModel::query()->value('nik');
        if ($nik === '') $this->markTestSkipped('mst_biodata is empty');
        $this->getJson('/api/hris/test_nik', ['X-Service-Key' => 'k-test-ess', 'X-Nik' => $nik])->assertOk()->assertJsonPath('nik', $nik);
    }

    public function test_a_service_route_needs_the_key_but_no_employee(): void
    {
        $this->getJson('/api/hris/test_service')->assertNotFound();
        $this->getJson('/api/hris/test_service', ['X-Service-Key' => 'wrong'])->assertNotFound();
        $this->getJson('/api/hris/test_service', ['X-Service-Key' => 'k-test-ess'])->assertOk()->assertJsonPath('service', true)->assertJsonPath('nik', null);
    }

    public function test_the_hris_routes_are_outside_the_token_group(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/hris/') && !str_starts_with($r->uri(), 'api/hris/test_')
            // the HRIS API v1 webhook (full-api) has its own signature check (X-HRIS-Signature), not the service key
            && $r->uri() !== 'api/hris/webhook');
        $this->assertSame(['api/hris/approver', 'api/hris/cancel_leave', 'api/hris/create_leave', 'api/hris/getFile', 'api/hris/get_holiday', 'api/hris/get_trn_leave', 'api/hris/leave_adjust', 'api/hris/leave_balances', 'api/hris/leave_extend', 'api/hris/leave_extension_change', 'api/hris/leave_extension_delete', 'api/hris/leave_extensions', 'api/hris/leave_list', 'api/hris/leave_periods', 'api/hris/leave_summary', 'api/hris/leave_type', 'api/hris/medical_decided', 'api/hris/pull_final', 'api/hris/pull_gone', 'api/hris/push', 'api/hris/shift_change', 'api/hris/time_masters', 'api/hris/time_rows', 'api/hris/trip_rows'],
            $routes->map->uri()->sort()->values()->all());
        foreach ($routes as $r) {
            $this->assertNotEmpty(array_filter($r->gatherMiddleware(), fn ($m) => str_starts_with((string) $m, 'hrisOnBehalf')));
            $this->assertNotContains('validateBearerToken', $r->gatherMiddleware());
        }
    }
}
