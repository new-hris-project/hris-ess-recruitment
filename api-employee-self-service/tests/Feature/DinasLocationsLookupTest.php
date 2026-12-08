<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasRequestController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\DinasDatabaseTestCase;

/**
 * GET dinas_request/locations (autocomplete). In-memory SQLite, no configured server is contacted. Mirrors the api-hris test of
 * the same name, which runs against the dev database instead.
 */
class DinasLocationsLookupTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The base class makes a minimal mst_transport_location; this endpoint also reads active and short_code.
        Schema::connection('ess_transaction')->dropIfExists('mst_transport_location');
        $this->table('mst_transport_location', ['kode', 'nama', 'short_code', 'kode_kota', 'kode_location_type', 'active']);
        $this->table('mst_transport_type', ['kode', 'nama', 'kode_location_type', 'active']);
        $this->table('mst_kota', ['kode', 'nama', 'kode_provinsi']);

        // KOT and SIB are in province PRV, FAR in province OTHER, NOP and NOP2 have no province.
        DB::table('mst_kota')->insert([
            ['kode' => 'KOT', 'nama' => 'Kota Test', 'kode_provinsi' => 'PRV'], ['kode' => 'SIB', 'nama' => 'Sibling', 'kode_provinsi' => 'PRV'],
            ['kode' => 'FAR', 'nama' => 'Far', 'kode_provinsi' => 'OTHER'], ['kode' => 'NOP', 'nama' => 'No province', 'kode_provinsi' => '(none)'],
            ['kode' => 'NOP2', 'nama' => 'Also none', 'kode_provinsi' => '(none)'],
        ]);
        DB::table('mst_transport_type')->insert([
            ['kode' => 'FLY', 'nama' => 'Fly', 'kode_location_type' => 'AIRPORT', 'active' => 1],
            ['kode' => 'BUS', 'nama' => 'Bus', 'kode_location_type' => null, 'active' => 1],
        ]);
        $this->location('L1', 'Alpha TEST Field', null, 'AIRPORT');
        $this->location('L2', 'TEST Beta', 'ZZB', 'AIRPORT');
        $this->location('L3', 'Gamma', 'TEST', 'AIRPORT');
        $this->location('L4', 'TEST Station', null, 'STATION');
        $this->location('L5', 'TEST Closed', null, 'AIRPORT', active: 0);
    }

    public function test_text_ranks_exact_short_code_then_name_prefix_then_the_rest(): void
    {
        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'TEST']);

        $this->assertSame(['L3', 'L2', 'L1'], array_column($out['data'], 'kode'));
        $this->assertFalse($out['has_more']);
    }

    public function test_limit_cuts_the_list_and_flags_has_more(): void
    {
        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'TEST', 'limit' => 2]);

        $this->assertSame(['L3', 'L2'], array_column($out['data'], 'kode'));
        $this->assertTrue($out['has_more']);
    }

    public function test_inactive_locations_are_left_out(): void
    {
        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'Closed']);

        $this->assertSame([], $out['data']);
    }

    public function test_rows_carry_the_city_name(): void
    {
        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'TEST', 'limit' => 1]);

        $this->assertSame('Kota Test', $out['data'][0]['nama_kota']);
    }

    public function test_transport_type_picks_the_location_type(): void
    {
        $out = $this->lookup(['kode_transport_type' => 'FLY', 'text' => 'TEST']);

        $this->assertSame(['L3', 'L2', 'L1'], array_column($out['data'], 'kode'));
    }

    public function test_explicit_location_type_wins_over_the_transport_type(): void
    {
        $out = $this->lookup(['kode_transport_type' => 'FLY', 'kode_location_type' => 'STATION', 'text' => 'TEST']);

        $this->assertSame(['L4'], array_column($out['data'], 'kode'));
    }

    public function test_transport_type_without_a_location_type_gives_an_empty_list(): void
    {
        $out = $this->lookup(['kode_transport_type' => 'BUS', 'text' => 'TEST']);

        $this->assertSame([], $out['data']);
        $this->assertFalse($out['has_more']);
    }

    public function test_unknown_transport_type_is_refused(): void
    {
        $out = $this->lookup(['kode_transport_type' => 'NONE']);

        $this->assertFalse($out['success']);
        $this->assertSame(__('domain.value_not_found_8f038d', ['arg1' => __('domain.transport_type_77f743')]), $out['message']);
    }

    public function test_city_is_still_required(): void
    {
        $out = $this->lookup(['text' => 'TEST'], withCity: false);

        $this->assertFalse($out['success']);
    }

    public function test_an_airport_in_the_same_province_is_listed_but_not_one_from_another_province(): void
    {
        $this->location('P1', 'Sibling Field', null, 'AIRPORT', kota: 'SIB');
        $this->location('P2', 'Far Field', null, 'AIRPORT', kota: 'FAR');

        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'Sibling']);

        $this->assertSame(['P1'], array_column($out['data'], 'kode'));
        $this->assertSame('SIB', $out['data'][0]['kode_kota']);
        $this->assertSame('Sibling', $out['data'][0]['nama_kota']);
    }

    public function test_a_station_or_port_in_the_same_province_is_listed_but_not_one_from_another_province(): void
    {
        $this->location('P3', 'Quux Sibling Station', null, 'STATION', kota: 'SIB');
        $this->location('P4', 'Quux Far Station', null, 'STATION', kota: 'FAR');
        $this->location('P5', 'Quux Sibling Port', null, 'PORT', kota: 'SIB');
        $this->location('P6', 'Quux Far Port', null, 'PORT', kota: 'FAR');

        $stations = $this->lookup(['kode_location_type' => 'STATION', 'text' => 'Quux']);
        $ports = $this->lookup(['kode_location_type' => 'PORT', 'text' => 'Quux']);

        $this->assertSame(['P3'], array_column($stations['data'], 'kode'));
        $this->assertSame(['P5'], array_column($ports['data'], 'kode'));
    }

    public function test_the_province_rule_is_not_for_other_location_types(): void
    {
        $this->location('P7', 'Sibling Terminal', null, 'BUS_TERM', kota: 'SIB');

        $out = $this->lookup(['kode_location_type' => 'BUS_TERM', 'text' => 'Sibling']);

        $this->assertSame([], $out['data']);
    }

    public function test_a_linked_location_is_listed_even_from_another_province(): void
    {
        $this->location('P2', 'Far Field', null, 'AIRPORT', kota: 'FAR');
        DB::table('mst_transport_location_city')->insert(['kode_location' => 'P2', 'kode_kota' => 'KOT']);

        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'Far Field']);

        $this->assertSame(['P2'], array_column($out['data'], 'kode'));
    }

    public function test_a_location_matching_by_home_province_and_link_is_listed_once(): void
    {
        DB::table('mst_transport_location_city')->insert(['kode_location' => 'L2', 'kode_kota' => 'KOT']);
        $this->location('P1', 'TEST Sibling', null, 'AIRPORT', kota: 'SIB');
        DB::table('mst_transport_location_city')->insert(['kode_location' => 'P1', 'kode_kota' => 'KOT']);

        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'TEST']);

        $this->assertCount(4, $out['data']);
        $this->assertSame(1, count(array_keys(array_column($out['data'], 'kode'), 'L2')));
        $this->assertSame(1, count(array_keys(array_column($out['data'], 'kode'), 'P1')));
    }

    public function test_city_and_linked_matches_come_before_province_only_matches(): void
    {
        $this->location('A1', 'AAA Sibling Zed', null, 'AIRPORT', kota: 'SIB');
        $this->location('Z1', 'ZZZ Home Zed', null, 'AIRPORT');

        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'Zed']);

        $this->assertSame(['Z1', 'A1'], array_column($out['data'], 'kode'));
    }

    public function test_the_limit_applies_after_the_tiers(): void
    {
        $this->location('A1', 'AAA Sibling Zed', null, 'AIRPORT', kota: 'SIB');
        $this->location('Z1', 'ZZZ Home Zed', null, 'AIRPORT');

        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'Zed', 'limit' => 1]);

        $this->assertSame(['Z1'], array_column($out['data'], 'kode'));
        $this->assertTrue($out['has_more']);
    }

    public function test_a_city_without_a_province_matches_its_own_and_linked_locations_only(): void
    {
        $this->location('N1', 'Nowhere Field', null, 'AIRPORT', kota: 'NOP');
        $this->location('N2', 'Other Nowhere Field', null, 'AIRPORT', kota: 'NOP2');
        $this->location('N3', 'Linked Nowhere Field', null, 'AIRPORT', kota: 'FAR');
        DB::table('mst_transport_location_city')->insert(['kode_location' => 'N3', 'kode_kota' => 'NOP']);

        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'Nowhere'], city: 'NOP');

        $this->assertSame(['N1', 'N3'], array_column($out['data'], 'kode'));
    }

    public function test_an_unknown_city_gives_an_empty_list(): void
    {
        $out = $this->lookup(['kode_location_type' => 'AIRPORT'], city: 'NOPE');

        $this->assertSame([], $out['data']);
    }

    /** Runs the endpoint and returns what it would have sent; jsonTrue / jsonFalse normally exit(), so they throw the payload here. */
    private function lookup(array $query, bool $withCity = true, string $city = 'KOT'): array
    {
        $controller = new class extends DinasRequestController {
            public function jsonTrue($param = false): never { throw new LocationsResponseSent(['success' => true] + (array) $param); }
            public function jsonFalse($param = false, $code = false): never { throw new LocationsResponseSent(['success' => false, 'message' => is_array($param) ? ($param['message'] ?? '') : $param]); }
        };
        $request = new Request($query + ($withCity ? ['kode_kota' => $city] : []));
        try {
            $controller->locations($request);
        } catch (LocationsResponseSent $sent) {
            $out = $sent->payload;
            if (isset($out['data'])) {
                $out['data'] = json_decode(json_encode($out['data']), true);
            }

            return $out;
        }
        $this->fail('locations() sent no response');
    }

    private function location(string $kode, string $nama, ?string $short_code, string $location_type, int $active = 1, string $kota = 'KOT'): void
    {
        DB::table('mst_transport_location')->insert(['kode' => $kode, 'nama' => $nama, 'short_code' => $short_code,
            'kode_location_type' => $location_type, 'kode_kota' => $kota, 'active' => $active]);
    }
}

class LocationsResponseSent extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
