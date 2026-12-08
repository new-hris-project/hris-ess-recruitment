<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasRequestController;
use App\Models\KotaModel;
use App\Services\DinasRefusal;
use Tests\TestCase;

/**
 * A new record cannot use a city that is no longer on offer (mst_kota.aktif = 0: the merged Jakarta sub-cities).
 * Reads the live mst_kota and writes nothing, so there is nothing to roll back.
 */
class DinasInactiveCityTest extends TestCase
{
    private function check(?string $kode): void
    {
        (new class extends DinasRequestController {
            public function check_city(?string $kode): void
            {
                $this->must_be_active_city($kode, 'Destination city');
            }
        })->check_city($kode);
    }

    public function test_an_inactive_city_is_refused_with_a_message(): void
    {
        /** @var ?KotaModel $inactive */
        $inactive = KotaModel::where('aktif', 0)->first();
        if ($inactive === null) {
            $this->markTestSkipped('mst_kota has no inactive city to test with.');
        }

        try {
            $this->check($inactive->kode);
            $this->fail('An inactive city must be refused.');
        } catch (DinasRefusal $e) {
            $this->assertStringContainsString('Destination city', $e->getMessage());
        }
    }

    public function test_an_active_city_and_no_city_are_allowed(): void
    {
        /** @var ?KotaModel $active */
        $active = KotaModel::where('aktif', 1)->first();
        $this->assertNotNull($active, 'mst_kota has no active city.');

        $this->check($active->kode);
        $this->check(null);
        $this->addToAssertionCount(2);
    }
}
