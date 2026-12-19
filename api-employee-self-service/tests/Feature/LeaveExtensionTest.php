<?php

namespace Tests\Feature;

use App\Http\Controllers\LeaveController;
use App\Models\PlafonCutiModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnPlafonCutiExtensionModel;
use App\Services\CutiPlafonService;
use App\Services\LeaveExtensionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** Extend Annual Leave (A5-52), regulation per business group (A5-53), no leave without a superior (U-22). Every write is rolled back. */
class LeaveExtensionTest extends TestCase
{
    private const NIK = 'T900000001';

    private const OTHER = 'T900000002';

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
    }

    protected function tearDown(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        DB::rollBack();
        parent::tearDown();
    }

    private function period(string $nik, string $start = '2025-01-01', string $exp = '2026-06-30'): int
    {
        return (int) DB::table((new PlafonCutiModel())->getTable())->insertGetId(['nik' => $nik, 'date' => $start, 'amount' => 12, 'exp_date' => $exp, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function exp(int $id): string
    {
        return substr((string) PlafonCutiModel::where('id', $id)->value('exp_date'), 0, 10);
    }

    public function test_a_period_is_extended_changed_and_given_back(): void
    {
        $s = new LeaveExtensionService();
        $id = $this->period(self::NIK);
        $late = $this->period(self::OTHER, exp: '2027-12-31');
        $out = $s->extend(2025, [self::NIK, self::OTHER, 'T900000003'], '2026-12-31', 'project', 'T1');
        $this->assertSame([['nik' => self::NIK, 'from' => '2026-06-30', 'until' => '2026-12-31']], array_map(fn ($x) => array_diff_key($x, ['id' => 1]), $out['extended']));
        $this->assertSame([['nik' => self::OTHER, 'reason' => 'Already valid until 2027-12-31'], ['nik' => 'T900000003', 'reason' => 'No leave period of 2025']], $out['skipped']);
        $this->assertSame(['2026-12-31', '2027-12-31'], [$this->exp($id), $this->exp($late)]);

        // at most three years after the year of the period
        $this->assertSame([], $s->extend(2025, [self::NIK], '2029-01-01', 'x', null)['extended']);

        // only the latest extension may be changed or deleted
        $first = $out['extended'][0]['id'];
        $second = $s->extend(2025, [self::NIK], '2027-03-31', 'again', null)['extended'][0]['id'];
        $this->assertSame(__('domain.leave_extend_not_latest'), $s->change($first, '2026-11-30', 'x', null));
        $this->assertSame(__('domain.leave_extend_not_latest'), $s->remove($first, null));
        $this->assertSame(__('domain.leave_extend_after', ['arg1' => '2026-12-31']), $s->change($second, '2026-12-31', 'x', null));
        $this->assertSame(__('domain.leave_extend_max', ['arg1' => '2028-12-31']), $s->change($second, '2029-01-01', 'x', null));
        $this->assertNull($s->change($second, '2027-04-30', 'longer', null));
        $this->assertSame('2027-04-30', $this->exp($id));
        $this->assertNull($s->remove($second, null));
        $this->assertSame('2026-12-31', $this->exp($id));
        $this->assertNull($s->remove($first, null));
        $this->assertSame('2026-06-30', $this->exp($id));
        $this->assertSame(__('domain.leave_extend_not_found'), $s->remove($first, null));
        // the history stays
        $this->assertSame(2, TrnPlafonCutiExtensionModel::where('id_plafon', $id)->whereNotNull('deleted_at')->count());
    }

    public function test_leave_taken_in_the_extended_time_keeps_the_extension(): void
    {
        $s = new LeaveExtensionService();
        $id = $this->period(self::NIK);
        $x = $s->extend(2025, [self::NIK], '2026-12-31', 'project', null)['extended'][0]['id'];
        $cuti = DB::table('trn_cuti')->insertGetId(['nik' => self::NIK, 'reason' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        DB::table((new TrnCutiDetailModel())->getTable())->insert(['id_header' => $cuti, 'id_plafon' => $id, 'date' => '2026-09-14', 'tipe' => 'plafon', 'kode_activity' => 'X']);
        $used = fn (string $d) => __('domain.leave_extend_used', ['arg1' => '2026-09-14', 'arg2' => $d]);
        $this->assertSame($used('2026-06-30'), $s->remove($x, null));
        $this->assertSame($used('2026-09-01'), $s->change($x, '2026-09-01', 'x', null));
        $this->assertNull($s->change($x, '2026-09-14', 'x', null));
        DB::table('trn_cuti')->where('id', $cuti)->update(['canceled_at' => now()]);
        $this->assertNull($s->remove($x, null));
        $this->assertSame('2026-06-30', $this->exp($id));
    }

    public function test_the_regulation_of_the_business_group_applies_until_the_company_has_its_own(): void
    {
        $company = \App\Models\PerusahaanModel::query()->get()->first(fn ($c) => (string) $c->kode_grup_bisnis !== ''
            && ! DB::table('trn_batas_plafon_cuti')->where('kode_perusahaan', $c->kode)->exists());
        $this->assertNotNull($company, 'the dev data needs a company of a group without a regulation');
        $group = (string) $company->kode_grup_bisnis;
        $add = function (string $c, ?string $g, int $days, string $from = '2020-01-01'): void {
            $id = DB::table('trn_batas_plafon_cuti')->insertGetId(['kode_perusahaan' => $c, 'kode_grup_bisnis' => $g, 'tanggal_awal' => $from, 'durasi_berlaku' => 18, 'created_at' => now()]);
            DB::table('trn_batas_plafon_cuti_detail')->insert(['id_batas_plafon_cuti' => $id, 'kode_grup_tingkat_jabatan' => 'C', 'length_of_service' => 0, 'batas_plafon' => $days]);
        };
        $days = function () use ($company, $group): array {
            $rules = \App\Models\TrnBatasPlafonCutiModel::with('detail')->forCompany((string) $company->kode, (new CutiPlafonService())->businessGroup((string) $company->kode))->orderByDesc('id')->get();

            return array_map(fn ($p) => (new \ReflectionMethod(CutiPlafonService::class, 'hitung'))->invoke(new CutiPlafonService(), $rules, 'C', \Carbon\Carbon::parse('2010-01-01'), \Carbon\Carbon::parse($p)), ['2026-01-01', '2027-01-01']);
        };
        $add('', 'ZZ-OTHER', 30);
        $add('', $group, 15);
        $this->assertSame([15, 15], $days());
        // the company's own regulation wins from its date, although the group's is newer
        $add((string) $company->kode, null, 20, '2027-01-01');
        $add('', $group, 16);
        $this->assertSame([16, 20], $days());
    }

    public function test_without_a_superior_leave_is_refused_with_contact_hrd(): void
    {
        $nik = (string) \App\Models\BiodataModel::query()->whereNull('nik_superior_01')->whereNull('nik_superior_02')->value('nik');
        $this->assertNotSame('', $nik, 'the dev data needs an employee without a superior');
        $controller = new class($nik) extends LeaveController {
            public function __construct(private string $caller)
            {
            }

            public function getNik($token)
            {
                return $this->caller;
            }

            public function jsonTrue($param = false)
            {
                throw new RuntimeException(json_encode(['ok' => true] + (array) $param));
            }

            public function jsonFalse($param = false, $code = false)
            {
                throw new RuntimeException(json_encode(['ok' => false] + (array) $param));
            }
        };
        $answer = function (callable $run): array {
            try {
                $run();
            } catch (RuntimeException $e) {
                return json_decode($e->getMessage(), true);
            }
            $this->fail('no answer');
        };
        \App\Models\GoldenTicketModel::where('nik', $nik)->delete();
        $no = $answer(fn () => $controller->create_leave(Request::create('/', 'POST', ['kode_activity' => (string) \App\Models\ActivityModel::where('kategori', 'izin')->value('kode'), 'reason' => 'x', 'date' => ['2037-03-02']])));
        $this->assertSame([false, __('domain.leave_superior_missing'), 'superior_missing'], [$no['ok'], $no['message'], $no['code']]);
        $types = $answer(fn () => $controller->get_leave_type(Request::create('/', 'GET')));
        $this->assertNotEmpty($types['data']);
        $this->assertTrue($types['data'][0]['superior_missing']);

        // an approved leave: the cancellation would wait for nobody
        $kode = (string) \App\Models\ActivityModel::where('kategori', 'cuti')->value('kode');
        $id = DB::table('trn_cuti')->insertGetId(['nik' => $nik, 'reason' => 'x', 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table((new TrnCutiDetailModel())->getTable())->insert(['id_header' => $id, 'date' => '2037-03-03', 'tipe' => 'plafon', 'kode_activity' => $kode]);
        $no = $answer(fn () => $controller->cancel_leave(Request::create('/', 'PATCH', ['id' => $id, 'type' => 'cuti', 'kode_activity' => $kode, 'reason' => 'x'])));
        $this->assertSame([false, __('domain.leave_cancel_superior_missing')], [$no['ok'], $no['message']]);
        $this->assertNull(DB::table('trn_cuti')->where('id', $id)->value('cancel_requested_at'));
    }
}
