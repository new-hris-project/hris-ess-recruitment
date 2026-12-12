<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasRequestController;
use App\Models\TrnDinasNewModel;
use App\Services\DinasRefusal;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DinasTransactionTest extends TestCase
{
    public function test_request_for_another_employee_is_refused(): void
    {
        $policy = \Mockery::mock(\App\Services\DinasSpecialAccessService::class);
        $policy->shouldReceive('can_request_for')->with('REQUESTER', 'OTHER')->andReturn(false);
        app()->instance(\App\Services\DinasSpecialAccessService::class, $policy);
        $controller = new class extends DinasRequestController {
            public function getNik($token) { return 'REQUESTER'; }
            public function jsonFalse($param = false, $code = false) { throw new \RuntimeException(is_array($param) ? $param['message'] : (string) $param); }
        };
        app()->setLocale('en');
        // the mobile app only requests for the employee themself or for guests (domain.dinas_request_for_employee_not_allowed)
        $this->expectExceptionMessage('only be requested for yourself or for guests');
        $controller->create(new \Illuminate\Http\Request(['nik' => 'OTHER']));
    }

    public function test_room_count_cannot_change_after_final_approval(): void
    {
        $trip = new TrnDinasNewModel();
        $trip->approved_final_at = '2027-01-01';
        $leg = new \App\Models\TrnDinasDestinationModel();
        $leg->setRelation('dinas', $trip);
        $hotel = new \App\Models\TrnDinasHotelModel();
        $hotel->jumlah_kamar = 1;
        $hotel->syncOriginal();
        $hotel->exists = true;
        $hotel->jumlah_kamar = 2;
        $hotel->setRelation('leg', $leg);
        $controller = new class extends DinasRequestController {
            public function checkHotel($hotel): void { $this->check_room_types($hotel); }
        };
        $this->expectException(DinasRefusal::class);
        $controller->checkHotel($hotel);
    }
    public function test_international_flight_requires_the_travellers_passport(): void
    {
        $trip = new TrnDinasNewModel();
        $trip->nik = 'EMP';
        $trip->employee_travels = 1;
        $trip->end_date = '2027-01-10';
        $trip->setRelation('trip_type', (object) ['is_international' => 1]);
        $passenger = new \App\Models\TrnDinasPassengerModel();
        $passenger->nik = 'EMP';
        $passenger->passenger_type = 'employee';
        $trip->setRelation('passengers', collect([$passenger]));
        $link = new \App\Models\TrnDinasTransportPassengerModel();
        $link->setRelation('passenger', $passenger);
        $transport = new \App\Models\TrnDinasTransportModel();
        $transport->kode_transport_type = 'AIRPLANE';
        $transport->setRelation('passengers', collect([$link]));
        $leg = new \App\Models\TrnDinasDestinationModel();
        $leg->setRelation('transports', collect([$transport]));
        $trip->setRelation('destinations', collect([$leg]));
        $check = new \ReflectionMethod(\App\Services\DinasRuleService::class, 'check_passengers');
        $this->assertNotNull($check->invoke(new \App\Services\DinasRuleService(), $trip));
        $passenger->passport_number = 'ABC123';
        $passenger->passport_expiry = '2027-02-01';
        $this->assertNull($check->invoke(new \App\Services\DinasRuleService(), $trip));
        $passenger->passport_number = null;
        $trip->trip_type->is_international = 0;
        $this->assertNull($check->invoke(new \App\Services\DinasRuleService(), $trip));
        $trip->trip_type->is_international = 1;
        $leg->setRelation('transports', collect());
        $this->assertNull($check->invoke(new \App\Services\DinasRuleService(), $trip));
    }
    public function test_requester_transaction_rolls_back_on_the_actual_model_connection(): void
    {
        // Keep the real default connection: changing it would hide a transaction on the wrong database connection.
        $db = DB::connection('ess_transaction');
        $db->beginTransaction();
        try {
            $trip = TrnDinasNewModel::firstOrFail()->replicate();
            $trip->id = 'BTXN'.bin2hex(random_bytes(6));
            $trip->purpose = 'Before failed mutation';
            $trip->save();
            $controller = new class extends DinasRequestController
            {
                public function run(callable $work): void
                {
                    $this->in_transaction($work, 'Expected refusal');
                }

                public function jsonFalse($param = false, $code = false)
                {
                    throw new \RuntimeException('Recorded refusal');
                }
            };
            try {
                $controller->run(function () use ($trip) {
                    $trip->purpose = 'Must roll back';
                    $trip->save();
                    throw new DinasRefusal('Expected refusal');
                });
                $this->fail('Expected a refusal response');
            } catch (\RuntimeException $e) {
                $this->assertSame('Recorded refusal', $e->getMessage());
            }
            $this->assertSame('Before failed mutation', $trip->fresh()->purpose);
        } finally {
            $db->rollBack();
        }
    }
}
