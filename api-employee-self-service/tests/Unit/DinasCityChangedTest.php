<?php

namespace Tests\Unit;

use App\Services\DinasBookingRoundService;
use ReflectionMethod;
use Tests\TestCase;

class DinasCityChangedTest extends TestCase
{
    private function changed(array $before, array $after): bool
    {
        $method = new ReflectionMethod(DinasBookingRoundService::class, 'city_changed');
        $method->setAccessible(true);

        return $method->invoke(new DinasBookingRoundService(), $before, $after);
    }

    public function test_a_new_destination_or_origin_city_is_a_city_change(): void
    {
        $before = ['leg' => ['origin_city' => 'JKT', 'destination_city' => 'SUB', 'departure_date' => '2026-11-10']];

        $this->assertTrue($this->changed($before, ['leg' => ['origin_city' => 'JKT', 'destination_city' => 'DPS', 'departure_date' => '2026-11-10']]));
        $this->assertTrue($this->changed($before, ['leg' => ['origin_city' => 'BDO', 'destination_city' => 'SUB', 'departure_date' => '2026-11-10']]));
    }

    public function test_other_changes_such_as_dates_are_not_a_city_change(): void
    {
        $before = ['leg' => ['origin_city' => 'JKT', 'destination_city' => 'SUB', 'departure_date' => '2026-11-10']];

        $this->assertFalse($this->changed($before, ['leg' => ['origin_city' => 'JKT', 'destination_city' => 'SUB', 'departure_date' => '2026-11-12']]));
    }
}
