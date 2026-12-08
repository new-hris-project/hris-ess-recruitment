<?php

namespace Tests\Unit;

use App\Services\MassLeaveService;
use Tests\TestCase;

class MassLeaveServiceTest extends TestCase
{
    /** @return array<string, list<array{tanggal: string, nama: string, exception: array<string, bool>}>> */
    private function entries(): array
    {
        return [
            'FR|JKT' => [
                ['tanggal' => '2026-12-26', 'nama' => 'Cuti Bersama Natal', 'exception' => ['9900000004' => true]],
                ['tanggal' => '2026-12-24', 'nama' => 'Cuti Bersama Natal', 'exception' => ['9900000004' => true]],
            ],
            'FR|KBN' => [
                ['tanggal' => '2026-12-24', 'nama' => 'Cuti Bersama Natal', 'exception' => []],
            ],
        ];
    }

    public function test_employees_of_the_perusahaan_and_lokasi_get_the_dates_sorted(): void
    {
        $this->assertSame(
            ['2026-12-24' => 'Cuti Bersama Natal', '2026-12-26' => 'Cuti Bersama Natal'],
            MassLeaveService::forWorkplace($this->entries(), '9900000007', 'FR', 'JKT'),
        );
    }

    public function test_an_exception_employee_keeps_working(): void
    {
        $this->assertSame([], MassLeaveService::forWorkplace($this->entries(), '9900000004', 'FR', 'JKT'));
    }

    public function test_another_lokasi_or_an_unknown_workplace_is_not_affected(): void
    {
        $this->assertSame(['2026-12-24' => 'Cuti Bersama Natal'], MassLeaveService::forWorkplace($this->entries(), '9900000004', 'FR', 'KBN'));
        $this->assertSame([], MassLeaveService::forWorkplace($this->entries(), '9900000007', 'FR', 'PKU'));
        $this->assertSame([], MassLeaveService::forWorkplace($this->entries(), '9900000007', null, null));
    }
}
