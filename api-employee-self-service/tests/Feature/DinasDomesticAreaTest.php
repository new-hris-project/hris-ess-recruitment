<?php

namespace Tests\Feature;

use App\Models\MstDinasTripTypeModel;
use App\Models\TrnDinasDestinationModel;
use App\Models\TrnDinasHotelModel;
use App\Models\TrnDinasNewModel;
use App\Services\DinasRuleService;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\Support\DinasDatabaseTestCase;
use Throwable;

/**
 * Rule C2 (domestic area NATIONAL / REGIONAL, docs/sql/2026-11-16-dinas-domestic-area.sql), rule C3 (International: big cities only,
 * docs/sql/2026-11-23-dinas-international-big-cities.sql) and rule E4 with hotels of the whole province. In-memory SQLite, no configured server is contacted.
 */
class DinasDomesticAreaTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en'); // the assertions read the English refusal text
        $this->table('mst_kota', ['kode', 'nama', 'kode_provinsi', 'aktif', 'is_kota_besar', 'tampil_regional']);
        $this->table('mst_provinsi', ['kode', 'nama', 'kode_negara']);
        DB::table('mst_provinsi')->insert([
            ['kode' => 'RIAU', 'nama' => 'Riau', 'kode_negara' => 'INA'], ['kode' => 'DKI', 'nama' => 'DKI Jakarta', 'kode_negara' => 'INA'],
            ['kode' => 'KALBAR', 'nama' => 'Kalimantan Barat', 'kode_negara' => 'INA'],
        ]);
        // National: PKU, DUMAI, JAKA, PNK. Regional: all but JAKA.
        DB::table('mst_kota')->insert([
            $this->kota('PKU', 'Pekanbaru', 'RIAU', 1), $this->kota('DUMAI', 'Dumai', 'RIAU', 1), $this->kota('KMPAR', 'Kampar', 'RIAU'),
            $this->kota('JAKA', 'Jakarta', 'DKI', 1, 0), $this->kota('JAKBAR', 'Jakarta Barat', 'DKI'),
            $this->kota('PNK', 'Pontianak', 'KALBAR', 1), $this->kota('KTP', 'Ketapang', 'KALBAR'),
        ]);
    }

    public function test_a_trip_without_an_area_has_no_area_rules(): void
    {
        $this->assertSame('', $this->area(null, [['KMPAR', 'KTP']]));
    }

    public function test_national_between_two_national_cities_of_different_provinces_is_accepted(): void
    {
        $this->assertSame('', $this->area('NATIONAL', [['PKU', 'PNK'], ['PNK', 'PKU']]));
        $this->assertSame('', $this->area('national', [['JAKA', 'PNK']]), 'the area is stored in capitals');
    }

    public function test_national_refuses_a_city_that_is_not_on_the_national_list(): void
    {
        $this->assertStringContainsString('Ketapang is not on the National list', $this->area('NATIONAL', [['PKU', 'KTP']]));
    }

    public function test_national_refuses_a_trip_inside_one_province(): void
    {
        $this->assertStringContainsString('All cities of this trip are in one province', $this->area('NATIONAL', [['PKU', 'DUMAI']]));
    }

    public function test_regional_inside_one_province_is_accepted(): void
    {
        $this->assertSame('', $this->area('REGIONAL', [['PNK', 'KTP'], ['KTP', 'PNK']]));
    }

    public function test_regional_refuses_a_trip_between_provinces(): void
    {
        $this->assertStringContainsString('A Regional trip stays inside one province', $this->area('REGIONAL', [['PKU', 'PNK']]));
    }

    // JAKA stands for the whole of Jakarta: National only.
    public function test_regional_refuses_a_city_that_is_not_on_the_regional_list(): void
    {
        $this->assertStringContainsString('Jakarta is not on the Regional list', $this->area('REGIONAL', [['JAKA', 'JAKBAR']]));
    }

    public function test_an_international_trip_has_no_area(): void
    {
        $this->assertStringContainsString('An international trip is not National or Regional', $this->area('NATIONAL', [['PKU', 'PNK']], international: true));
    }

    // Rule C3 (2026-11-23): a new International trip only uses big cities, in Indonesia and abroad.
    public function test_international_between_big_cities_is_accepted(): void
    {
        $this->foreign();
        $this->assertSame('', $this->area(null, [['PKU', 'SIN'], ['SIN', 'PKU']], international: true, rule: 'check_international_cities'));
    }

    public function test_international_refuses_a_city_that_is_not_big(): void
    {
        $this->foreign();
        $this->assertStringContainsString('Johor Bahru is not offered on an International trip', $this->area(null, [['PKU', 'JB']], international: true, rule: 'check_international_cities'));
        $this->assertStringContainsString('Ketapang is not offered on an International trip', $this->area(null, [['KTP', 'SIN']], international: true, rule: 'check_international_cities'));
    }

    public function test_the_international_rule_leaves_a_domestic_trip_alone(): void
    {
        $this->assertSame('', $this->area(null, [['KMPAR', 'KTP']], rule: 'check_international_cities'));
    }

    public function test_an_unknown_area_is_refused(): void
    {
        $this->assertStringContainsString('must be National or Regional', $this->area('GALAXY', [['PKU', 'PNK']]));
    }

    public function test_a_hotel_in_another_city_of_the_province_is_accepted(): void
    {
        $this->assertStringNotContainsString('is not in the destination city', $this->hotel('KTP', 'PNK'));
    }

    public function test_a_hotel_in_the_destination_city_is_accepted(): void
    {
        $this->assertStringNotContainsString('is not in the destination city', $this->hotel('PNK', 'PNK'));
    }

    public function test_a_hotel_in_another_province_is_refused(): void
    {
        $this->assertStringContainsString('is not in the destination city', $this->hotel('PKU', 'PNK'));
    }

    /** Singapore (big) and Johor Bahru (not big). */
    private function foreign(): void
    {
        DB::table('mst_provinsi')->insert(['kode' => 'SGP', 'nama' => 'Singapore', 'kode_negara' => 'SGP']);
        DB::table('mst_kota')->insert([$this->kota('SIN', 'Singapore', 'SGP', 1), $this->kota('JB', 'Johor Bahru', 'SGP')]);
    }

    /** @return array<string, int|string> */
    private function kota(string $kode, string $nama, string $provinsi, int $besar = 0, int $regional = 1): array
    {
        return ['kode' => $kode, 'nama' => $nama, 'kode_provinsi' => $provinsi, 'aktif' => 1, 'is_kota_besar' => $besar, 'tampil_regional' => $regional];
    }

    /**
     * Rule C2 on a trip with these legs ([origin, destination] per leg). Returns the refusal text, or '' when nothing was refused.
     *
     * @param list<array{0: string, 1: string}> $legs
     */
    private function area(?string $area, array $legs, bool $international = false, string $rule = 'check_domestic_area'): string
    {
        $type = new MstDinasTripTypeModel();
        $type->forceFill(['kode' => $international ? 'INT' : 'DOM', 'is_international' => (int) $international]);
        $trip = new TrnDinasNewModel();
        $trip->domestic_area = $area;
        $trip->setRelation('trip_type', $type);
        $trip->setRelation('destinations', collect($legs)->values()->map(function (array $cities, int $i): TrnDinasDestinationModel {
            $leg = new TrnDinasDestinationModel();
            $leg->forceFill(['seq' => $i + 1, 'origin_city' => $cities[0], 'destination_city' => $cities[1]]);

            return $leg;
        }));
        $result = (new ReflectionMethod(DinasRuleService::class, $rule))->invoke(new DinasRuleService(), $trip);

        return $result instanceof Throwable ? $result->getMessage() : (string) $result;
    }

    /** Rule E4 on one hotel row (hotel H1 in $hotel_city) of a leg to $destination. Returns the refusal text, or ''. */
    private function hotel(string $hotel_city, string $destination): string
    {
        $this->table('mst_hotel', ['kode', 'nama', 'kode_kota', 'active', 'from_job_level', 'to_job_level'], true);
        DB::table('mst_hotel')->insert(['id' => 'H1', 'kode' => 'H1', 'nama' => 'Hotel Satu', 'kode_kota' => $hotel_city, 'active' => 1]);

        $trip = new TrnDinasNewModel();
        $trip->forceFill(['kode_candidate' => 'C1', 'start_date' => '2027-01-01', 'end_date' => '2027-01-10']); // a candidate trip skips job levels
        $trip->setRelation('passengers', collect());
        $row = new TrnDinasHotelModel();
        $row->forceFill(['kode_hotel' => 'H1', 'check_in' => '2027-01-02', 'check_out' => '2027-01-04']);
        $row->setRelation('passengers', collect());
        $leg = new TrnDinasDestinationModel();
        $leg->forceFill(['seq' => 1, 'origin_city' => 'JAKA', 'destination_city' => $destination, 'departure_date' => '2027-01-01', 'return_date' => '2027-01-10']);
        $leg->setRelation('hotels', collect([$row]));
        $leg->setRelation('transports', collect());
        $trip->setRelation('destinations', collect([$leg]));

        $result = (new ReflectionMethod(DinasRuleService::class, 'check_hotels'))->invoke(new DinasRuleService(), $trip);

        return $result instanceof Throwable ? $result->getMessage() : (string) $result;
    }
}
