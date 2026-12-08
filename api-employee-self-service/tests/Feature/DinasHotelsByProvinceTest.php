<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasRequestController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\DinasDatabaseTestCase;

/**
 * GET dinas_request/hotels offers the hotels of the whole province of the city, the city's own first, within the employee's job level
 * (rules E4, E7). In-memory SQLite, no configured server is contacted.
 */
class DinasHotelsByProvinceTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->table('mst_kota', ['kode', 'nama', 'kode_provinsi', 'aktif']);
        DB::table('mst_kota')->insert([
            ['kode' => 'PNK', 'nama' => 'Pontianak', 'kode_provinsi' => 'KALBAR', 'aktif' => 1],
            ['kode' => 'KTP', 'nama' => 'Ketapang', 'kode_provinsi' => 'KALBAR', 'aktif' => 1],
            ['kode' => 'PKU', 'nama' => 'Pekanbaru', 'kode_provinsi' => 'RIAU', 'aktif' => 1],
            ['kode' => 'NOWHERE', 'nama' => 'No Province', 'kode_provinsi' => '(none)', 'aktif' => 1],
            ['kode' => 'ALSO', 'nama' => 'Also No Province', 'kode_provinsi' => '(none)', 'aktif' => 1],
        ]);
        $this->table('mst_biodata', ['nik', 'nama'], true);
        DB::table('mst_biodata')->insert(['id' => 'U1', 'nik' => 'U1', 'nama' => 'Rina']);
        $this->table('trn_riwayat_tingkat_jabatan', ['nik', 'kode_tingkat_jabatan']);
        DB::table('trn_riwayat_tingkat_jabatan')->insert(['nik' => 'U1', 'kode_tingkat_jabatan' => 'C1']);
        $this->table('mst_hotel', ['kode', 'nama', 'kode_kota', 'active', 'from_job_level', 'to_job_level'], true);
        DB::table('mst_hotel')->insert([
            $this->hotel('H-PNK', 'Zeta Pontianak', 'PNK'),
            $this->hotel('H-KTP', 'Alpha Ketapang', 'KTP'),
            $this->hotel('H-PROV', 'Beta Kalbar', 'KALBAR'), // an old hotel filed under the province code
            $this->hotel('H-PKU', 'Gamma Pekanbaru', 'PKU'),
            $this->hotel('H-HIGH', 'Delta Pontianak', 'PNK', 'D1', 'J'), // above the employee's level C1
            $this->hotel('H-OFF', 'Epsilon Ketapang', 'KTP', 'A1', 'J', 0),
            $this->hotel('H-ALSO', 'Omega Elsewhere', 'ALSO'),
        ]);
    }

    public function test_the_hotels_of_the_whole_province_come_with_the_city_own_city_first(): void
    {
        $this->assertSame(['H-PNK', 'H-KTP', 'H-PROV'], array_column($this->hotels('PNK'), 'kode'));
    }

    public function test_another_city_of_the_province_lists_its_own_hotels_first(): void
    {
        $this->assertSame(['H-KTP', 'H-PROV', 'H-PNK'], array_column($this->hotels('KTP'), 'kode'));
    }

    // Cities without a province ("(none)") never share their hotels with each other.
    public function test_a_city_without_a_province_lists_only_its_own_hotels(): void
    {
        $this->assertSame([], array_column($this->hotels('NOWHERE'), 'kode'));
    }

    /** @return array<string, int|string> */
    private function hotel(string $kode, string $nama, string $kota, string $from = 'A1', string $to = 'J', int $active = 1): array
    {
        return ['id' => $kode, 'kode' => $kode, 'nama' => $nama, 'kode_kota' => $kota, 'active' => $active, 'from_job_level' => $from, 'to_job_level' => $to];
    }

    /** @return list<array<string, mixed>> */
    private function hotels(string $kota): array
    {
        $controller = new class extends DinasRequestController {
            public function getNik($token) { return 'U1'; }
            protected function can_request_for(string $requester_nik, string $target_nik): bool { return true; }
            public function jsonTrue($param = false): never { throw new HotelsSent((array) $param); }
            public function jsonFalse($param = false, $code = false): never { throw new HotelsSent(['success' => false] + (array) $param); }
        };
        try {
            $controller->hotels(new Request(['kode_kota' => $kota]));
        } catch (HotelsSent $sent) {
            $this->assertArrayHasKey('data', $sent->payload, json_encode($sent->payload));

            return json_decode(json_encode($sent->payload['data']), true);
        }
        $this->fail('hotels() sent no response');
    }
}

class HotelsSent extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
