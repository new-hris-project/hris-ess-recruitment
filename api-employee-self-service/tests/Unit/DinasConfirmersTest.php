<?php

namespace Tests\Unit;

use App\Models\TrnDinasNewModel;
use App\Services\DinasBookingRoundService;
use Tests\TestCase;

class DinasConfirmersTest extends TestCase
{
    private function trip(?string $nik, string $created_by, int $employee_travels): TrnDinasNewModel
    {
        $trip = new TrnDinasNewModel();
        $trip->nik = $nik;
        $trip->created_by = $created_by;
        $trip->employee_travels = $employee_travels;

        return $trip;
    }

    public function test_employee_trip_lets_the_requester_and_the_traveller_confirm(): void
    {
        $service = new DinasBookingRoundService();
        $trip = $this->trip('B', 'A', 1);

        $this->assertTrue($service->may_confirm($trip, 'A'));
        $this->assertTrue($service->may_confirm($trip, 'B'));
        $this->assertFalse($service->may_confirm($trip, 'C'));
        $this->assertSame(['A', 'B'], $service->confirmers($trip));
    }

    public function test_myself_trip_lists_the_person_once(): void
    {
        $service = new DinasBookingRoundService();

        $this->assertSame(['A'], $service->confirmers($this->trip('A', 'A', 1)));
    }

    public function test_guest_trip_lets_only_the_requester_confirm(): void
    {
        $service = new DinasBookingRoundService();
        $trip = $this->trip('SPONSOR', 'A', 0);

        $this->assertTrue($service->may_confirm($trip, 'A'));
        $this->assertFalse($service->may_confirm($trip, 'SPONSOR'));
        $this->assertSame(['A'], $service->confirmers($trip));
    }

    // Since 09-12-2026 the requester of a candidate trip answers OM's offer, as on an employee trip.
    public function test_candidate_trip_is_confirmed_by_its_requester(): void
    {
        $service = new DinasBookingRoundService();
        $trip = $this->trip(null, 'A', 1);

        $this->assertTrue($service->may_confirm($trip, 'A'));
        $this->assertFalse($service->may_confirm($trip, 'B'));
        $this->assertSame(['A'], $service->confirmers($trip));
    }
}
