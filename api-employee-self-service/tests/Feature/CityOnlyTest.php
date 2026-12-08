<?php

namespace Tests\Feature;

use App\Http\Controllers\GeneralController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\DinasDatabaseTestCase;

/**
 * GET get_city (city_only, domestic, kode_negara, area national / regional / international) and GET get_province. In-memory SQLite, no configured server is contacted. Mirrors the api-hris KotaCityOnlyTest,
 * which reads the dev database instead.
 */
class CityOnlyTest extends DinasDatabaseTestCase
{
    private const ALL = ['PKU', 'DUMAI', 'KMPAR', 'JAKA', 'JAKBAR', 'BNGKUT', 'SIN'];

    private const INDONESIA = ['PKU', 'DUMAI', 'KMPAR', 'JAKA', 'JAKBAR', 'BNGKUT'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->table('mst_kota', ['kode', 'nama', 'kode_provinsi', 'aktif', 'is_kota_besar', 'tampil_regional']);
        $this->table('mst_provinsi', ['kode', 'nama', 'kode_negara', 'aktif']);
        DB::table('mst_provinsi')->insert([
            ['kode' => 'RIAU', 'nama' => 'Riau', 'kode_negara' => 'INA', 'aktif' => 1], ['kode' => 'DKI', 'nama' => 'DKI Jakarta', 'kode_negara' => 'INA', 'aktif' => 1],
            ['kode' => 'BENGKULU', 'nama' => 'Bengkulu', 'kode_negara' => 'INA', 'aktif' => 1], ['kode' => 'SIN', 'nama' => 'Singapore', 'kode_negara' => 'SGP', 'aktif' => 1],
        ]);

        // National cities (is_kota_besar): PKU, DUMAI, JAKA. Regional cities (tampil_regional): all but JAKA, the "whole Jakarta" row.
        // OLD is a deleted-in-spirit village row (aktif = 0): never on offer.
        DB::table('mst_kota')->insert([
            $this->kota('PKU', 'Pekanbaru', 'RIAU', 1), $this->kota('DUMAI', 'Dumai', 'RIAU', 1), $this->kota('KMPAR', 'Kampar', 'RIAU'),
            $this->kota('JAKA', 'Jakarta', 'DKI', 1, 0), $this->kota('JAKBAR', 'Jakarta Barat', 'DKI'),
            $this->kota('BNGKUT', 'Bengkulu Utara', 'BENGKULU'), $this->kota('SIN', 'Singapore', 'SIN'),
            ['kode' => 'OLD', 'nama' => 'Old Village', 'kode_provinsi' => 'RIAU', 'aktif' => 0, 'is_kota_besar' => 0, 'tampil_regional' => 0],
        ]);
    }

    public function test_get_city_lists_every_active_city(): void
    {
        $this->assertEqualsCanonicalizing(self::ALL, $this->kode_list([]));
    }

    // get_city() forces city_only on, so the flag no longer changes the result.
    public function test_the_city_only_flag_does_not_change_the_result(): void
    {
        $this->assertEqualsCanonicalizing(self::ALL, $this->kode_list(['city_only' => '1']));
        $this->assertEqualsCanonicalizing(self::ALL, $this->kode_list(['city_only' => '0']));
    }

    public function test_inactive_rows_are_never_listed(): void
    {
        $this->assertNotContains('OLD', $this->kode_list([]));
        $this->assertNotContains('OLD', $this->kode_list(['domestic' => '1', 'text' => 'old']));
    }

    // Country rows (Saudi Arabia, Malaysia, ...) are not cities, so they are hidden; Singapore is a city-state and stays.
    public function test_country_level_rows_are_hidden_but_singapore_stays(): void
    {
        $countries = ['BRSALLAM' => 'Brunei Darussalam', 'MALAYSIA' => 'MALAYSIA', 'Myanmar' => 'Myanmar', 'SAUDIARAB' => 'Saudi Arabia',
            'SWI' => 'Switzerland', 'TLESTE' => 'Timor Leste', 'KANADA' => 'Kanada'];
        foreach ($countries as $kode => $nama) {
            DB::table('mst_kota')->insert($this->kota($kode, $nama, '(none)'));
        }

        $listed = $this->kode_list([]);

        foreach (array_keys($countries) as $kode) {
            $this->assertNotContains($kode, $listed, "$kode is a country, not a city");
        }
        $this->assertContains('SIN', $listed);
    }

    // The Indonesian province rows were deleted on 2026-11-16; Kota Bengkulu, Kota Jambi and Yogyakarta are real cities.
    public function test_real_cities_are_not_in_the_hidden_list(): void
    {
        foreach (['BENGKULU', 'JAMBI', 'YOGYA', 'RIAU', 'BALI'] as $kode) {
            $this->assertNotContains($kode, config('dinas.province_level_kota'));
        }
    }

    public function test_domestic_keeps_only_indonesian_cities(): void
    {
        $this->assertEqualsCanonicalizing(self::INDONESIA, $this->kode_list(['domestic' => '1']));
    }

    public function test_domestic_combines_with_the_text_search(): void
    {
        $this->assertSame(['JAKA', 'JAKBAR'], $this->kode_list(['domestic' => '1', 'text' => 'jakarta']));
        $this->assertSame([], $this->kode_list(['domestic' => '1', 'text' => 'singapore']));
    }

    public function test_without_the_flag_foreign_cities_are_listed(): void
    {
        $this->assertContains('SIN', $this->kode_list(['domestic' => '0']));
    }

    public function test_kode_negara_keeps_only_that_country(): void
    {
        $this->assertSame(['SIN'], $this->kode_list(['kode_negara' => 'SGP']));
        $this->assertEqualsCanonicalizing(self::INDONESIA, $this->kode_list(['kode_negara' => 'INA']));
    }

    public function test_kode_negara_takes_a_list_as_commas_or_an_array(): void
    {
        $this->assertEqualsCanonicalizing(self::ALL, $this->kode_list(['kode_negara' => 'INA, SGP']));
        $this->assertEqualsCanonicalizing(self::ALL, $this->kode_list(['kode_negara' => ['INA', 'SGP']]));
    }

    public function test_kode_negara_combines_with_domestic_and_text(): void
    {
        $this->assertSame([], $this->kode_list(['kode_negara' => 'SGP', 'domestic' => '1']));
        $this->assertSame(['JAKA', 'JAKBAR'], $this->kode_list(['kode_negara' => 'INA', 'text' => 'jakarta']));
    }

    public function test_an_empty_or_unknown_kode_negara(): void
    {
        $this->assertCount(count(self::ALL), $this->kode_list(['kode_negara' => '']));
        $this->assertSame([], $this->kode_list(['kode_negara' => 'ZZZ']));
    }

    // The picker shows the country behind a curated name; the rows in the table are not changed.
    public function test_curated_names_get_a_country_code_and_imported_names_keep_theirs(): void
    {
        DB::table('mst_provinsi')->insert(['kode' => 'CAL', 'nama' => 'California', 'kode_negara' => 'USA']);
        DB::table('mst_kota')->insert([
            $this->kota('LA', 'Los Angeles', 'CAL'),
            $this->kota('WLSQ', 'Los Angeles (CL)', '(none)'),
        ]);

        $names = $this->name_by_kode(['text' => 'los angeles']);

        $this->assertSame(['LA' => 'Los Angeles (US)', 'WLSQ' => 'Los Angeles (CL)'], $names);
        $this->assertSame('Los Angeles', DB::table('mst_kota')->where('kode', 'LA')->value('nama'));
    }

    public function test_an_indonesian_city_gets_id_and_an_unknown_province_gets_nothing(): void
    {
        DB::table('mst_kota')->insert($this->kota('NOPROV', 'No Province', 'MISSING'));

        $names = $this->name_by_kode([]);

        $this->assertSame('Pekanbaru (ID)', $names['PKU']);
        $this->assertSame('No Province', $names['NOPROV']);
    }

    public function test_the_text_search_still_matches_the_stored_name(): void
    {
        $this->assertSame(['JAKBAR' => 'Jakarta Barat (ID)'], $this->name_by_kode(['text' => 'jakarta barat']));
    }

    public function test_every_configured_province_code_is_a_plain_string(): void
    {
        foreach (config('dinas.province_level_kota') as $kode) {
            $this->assertIsString($kode);
            $this->assertNotSame('', $kode);
        }
    }

    public function test_national_lists_only_the_national_cities_with_their_province(): void
    {
        $rows = $this->rows(['area' => 'national']);

        $this->assertSame(['DUMAI', 'JAKA', 'PKU'], array_column($rows, 'kode'));
        $this->assertSame(['Riau', 'DKI Jakarta', 'Riau'], array_column($rows, 'nama_provinsi'));
        $this->assertSame([null, null, null], array_column($rows, 'includes'));
    }

    // Searching a regency on a National trip shows the National cities of its province, naming the regency.
    public function test_national_search_by_a_regency_returns_the_cities_of_its_province(): void
    {
        $rows = $this->rows(['area' => 'national', 'text' => 'kampar']);

        $this->assertSame(['DUMAI', 'PKU'], array_column($rows, 'kode'));
        $this->assertSame(['Kampar', 'Kampar'], array_column($rows, 'includes'));
        $this->assertSame([], $this->kode_list(['area' => 'national', 'text' => 'singapore']));
    }

    public function test_national_search_by_a_national_city_has_no_includes(): void
    {
        $rows = $this->rows(['area' => 'national', 'text' => 'dumai']);

        $this->assertSame(['DUMAI'], array_column($rows, 'kode'));
        $this->assertSame([null], array_column($rows, 'includes'));
    }

    public function test_regional_lists_the_cities_of_one_province(): void
    {
        $this->assertSame(['DUMAI', 'KMPAR', 'PKU'], $this->kode_list(['area' => 'regional', 'kode_provinsi' => 'RIAU']));
    }

    // JAKA (the whole of Jakarta) is National only; the Jakarta cities are Regional.
    public function test_regional_jakarta_leaves_out_the_whole_jakarta_row(): void
    {
        $this->assertSame(['JAKBAR'], $this->kode_list(['area' => 'regional', 'kode_provinsi' => 'DKI']));
    }

    // International (2026-11-23): the big cities of every country, Indonesian ones included; a foreign city that is not big is left out.
    public function test_international_lists_the_big_cities_of_every_country(): void
    {
        DB::table('mst_kota')->where('kode', 'SIN')->update(['is_kota_besar' => 1]);
        DB::table('mst_kota')->insert($this->kota('JB', 'Johor Bahru', 'SIN'));

        $this->assertSame(['DUMAI', 'JAKA', 'PKU', 'SIN'], $this->kode_list(['area' => 'international']));
    }

    // Searching an Indonesian regency shows the big cities of its province, as on a National trip.
    public function test_international_search_by_an_indonesian_regency_returns_the_big_cities_of_its_province(): void
    {
        $rows = $this->rows(['area' => 'international', 'text' => 'kampar']);

        $this->assertSame(['DUMAI', 'PKU'], array_column($rows, 'kode'));
        $this->assertSame(['Kampar', 'Kampar'], array_column($rows, 'includes'));
    }

    // A foreign city that is not big does not pull in the big cities of its province.
    public function test_international_search_by_a_small_foreign_city_returns_nothing(): void
    {
        DB::table('mst_kota')->where('kode', 'SIN')->update(['is_kota_besar' => 1]);
        DB::table('mst_kota')->insert($this->kota('JB', 'Johor Bahru', 'SIN'));

        $this->assertSame([], $this->kode_list(['area' => 'international', 'text' => 'johor']));
    }

    public function test_an_unknown_area_is_ignored(): void
    {
        $this->assertEqualsCanonicalizing(self::ALL, $this->kode_list(['area' => 'galaxy']));
    }

    public function test_get_province_lists_indonesian_provinces_with_their_regional_cities(): void
    {
        $this->assertSame([
            ['kode' => 'BENGKULU', 'nama' => 'Bengkulu', 'jumlah_kota' => 1],
            ['kode' => 'DKI', 'nama' => 'DKI Jakarta', 'jumlah_kota' => 1],
            ['kode' => 'RIAU', 'nama' => 'Riau', 'jumlah_kota' => 3],
        ], $this->provinces([]));
        $this->assertSame(['RIAU'], array_column($this->provinces(['text' => 'ria']), 'kode'));
    }

    /** @return array<string, int|string> an active mst_kota row */
    private function kota(string $kode, string $nama, string $provinsi, int $besar = 0, int $regional = 1): array
    {
        return ['kode' => $kode, 'nama' => $nama, 'kode_provinsi' => $provinsi, 'aktif' => 1, 'is_kota_besar' => $besar, 'tampil_regional' => $regional];
    }

    /** @return list<array<string, mixed>> */
    private function provinces(array $query): array
    {
        $controller = new class extends GeneralController {
            public function jsonTrue($param = false): never { throw new CityOnlySent((array) $param); }
            public function jsonFalse($param = false, $code = false): never { throw new CityOnlySent(['success' => false] + (array) $param); }
        };
        try {
            $controller->get_province(new Request($query));
        } catch (CityOnlySent $sent) {
            return json_decode(json_encode($sent->payload['data']), true);
        }
        $this->fail('get_province() sent no response');
    }

    /** @return array<string, string> kode => the name get_city() returns */
    private function name_by_kode(array $query): array
    {
        $names = [];
        foreach ($this->rows($query) as $row) {
            $names[$row['kode']] = $row['nama'];
        }

        return $names;
    }

    /** @return list<string> */
    private function kode_list(array $query): array
    {
        return array_column($this->rows($query), 'kode');
    }

    /** @return list<array<string, mixed>> */
    private function rows(array $query): array
    {
        $controller = new class extends GeneralController {
            public function jsonTrue($param = false): never { throw new CityOnlySent((array) $param); }
            public function jsonFalse($param = false, $code = false): never { throw new CityOnlySent(['success' => false] + (array) $param); }
        };
        try {
            $controller->get_city(new Request($query));
        } catch (CityOnlySent $sent) {
            $this->assertArrayHasKey('data', $sent->payload, json_encode($sent->payload));

            return json_decode(json_encode($sent->payload['data']), true);
        }
        $this->fail('get_city() sent no response');
    }
}

class CityOnlySent extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
