<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasRequestController;
use App\Models\BiodataModel;
use App\Services\GoldenTicketService;
use App\Services\DinasSpecialAccessService;
use Illuminate\Http\Request;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class DinasRequestAccessTest extends TestCase
{
    public function test_unauthorized_target_is_refused_before_loading_the_employee(): void
    {
        $policy = Mockery::mock(DinasSpecialAccessService::class);
        $policy->shouldReceive('can_request_for')->with('ACTOR', 'TARGET')->andReturn(false);
        app()->instance(DinasSpecialAccessService::class, $policy);
        $controller = new DinasCreateAccessHarness();
        app()->setLocale('en');
        $this->expectExceptionMessage('only be requested for yourself or for guests');
        $controller->create(new Request(['nik' => 'TARGET']));
    }

    public function test_golden_target_without_superiors_reaches_transaction_validation(): void
    {
        $policy = Mockery::mock(DinasSpecialAccessService::class);
        $policy->shouldReceive('can_request_for')->with('ACTOR', 'TARGET')->andReturn(true);
        app()->instance(DinasSpecialAccessService::class, $policy);
        $golden = Mockery::mock(GoldenTicketService::class);
        $golden->shouldReceive('has_ticket')->with('TARGET', 'dinas')->andReturn(true);
        app()->instance(GoldenTicketService::class, $golden);
        $controller = new DinasCreateAccessHarness();
        $this->expectExceptionMessage('Reached trip transaction');
        $controller->create(new Request(['nik' => 'TARGET', 'employee_travels' => 0]));
    }
}

class DinasCreateAccessHarness extends DinasRequestController
{
    public function getNik(mixed $token): string { return 'ACTOR'; }

    public function jsonFalse(mixed $param = false, mixed $code = false): never
    {
        throw new RuntimeException(is_string($param) ? $param : (string) ($param['message'] ?? 'Denied'));
    }

    protected function request_employee(string $nik): ?BiodataModel
    {
        $employee = new BiodataModel();
        $employee->nik = $nik;
        $employee->setRelation('riwayat_detail_perusahaan', null);

        return $employee;
    }

    protected function request_activity(): ?string { return 'DINAS'; }

    protected function in_transaction(callable $work, string $failure): void
    {
        throw new RuntimeException('Reached trip transaction');
    }
}
