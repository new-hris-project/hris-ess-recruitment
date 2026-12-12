<?php

namespace Tests\Feature;

use App\Http\Controllers\MedicalController;
use App\Models\GoldenTicketModel;
use App\Models\TrnMedicalModel;
use App\Services\PushNotificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

// Uses the configured dev database and rolls every write back on both connections (claims and tickets are on the default
// connection, generate_id_medical is called on ess_transaction). create_medical ends in jsonTrue / jsonFalse, which call
// exit(), so the controller is subclassed to throw instead.
// Needs an employee with a medical balance: NIK, type and expense below are rows of the dev database.
class MedicalGoldenTicketTest extends TestCase
{
    // chosen in setUp from the data: an employee with a claimable MT001 balance (it used to be a fixed NIK of one dev database)
    private string $nik = '';

    private const TYPE = 'MT001';

    private string $expense = '';

    private bool $own_default = true;

    protected function setUp(): void
    {
        parent::setUp();
        // full-api: the default connection may open the same ESS database (persistent PDO = the same handle). Then only the
        // default connection opens the test's transaction, so create_medical's own DB::beginTransaction() nests in it (savepoint).
        $this->own_default = config('database.connections.'.config('database.default').'.database') !== config('database.connections.ess_transaction.database');
        if ($this->own_default) {
            DB::connection('ess_transaction')->beginTransaction();
        }
        DB::beginTransaction();
        Mail::fake();
        $this->pick_employee();
        app()->instance(PushNotificationService::class, \Mockery::mock(PushNotificationService::class)->shouldReceive('sendToNiks')->andReturn([])->getMock());
    }

    /**
     * An employee of the HRIS data with an MT001 balance that can be claimed today (enough left for the small claim) and a
     * superior of their own (the claim without a ticket waits for the superior), plus an expense of that balance's template.
     */
    private function pick_employee(): void
    {
        $saldo = app(\App\Services\MedicalSaldoService::class);
        $niks = \App\Models\SaldoMedicalModel::where('kode_medical', self::TYPE)->whereDate('start_date', '<=', Carbon::today())
            ->whereDate('exp_date', '>=', Carbon::today())->whereNull('id_keluarga')->distinct()->limit(300)->pluck('nik')->all();
        foreach (\App\Models\BiodataModel::whereIn('nik', $niks)->get() as $person) {
            if (trim((string) ($person->nik_superior_01 ?: $person->nik_superior_02)) === '') {
                continue;
            }
            $line = $saldo->available($person, null, self::TYPE)->first();
            if (! $line || $line['sisa_plafon'] <= 20000) {
                continue;
            }
            // the template's own expenses; a template without a list takes any expense of the master
            $expense = optional(optional($line['detail'])->expense)->first()?->kode_expense ?? \App\Models\MedicalExpenseModel::value('kode');
            if ($expense) {
                $this->nik = (string) $person->nik;
                $this->expense = (string) $expense;
                return;
            }
        }
        $this->markTestSkipped('the data has no employee with a claimable '.self::TYPE.' balance and a superior');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        if ($this->own_default) {
            DB::connection('ess_transaction')->rollBack();
        }
        parent::tearDown();
    }

    private function ticket(int $for_medical): void
    {
        DB::table((new GoldenTicketModel())->getTable())->where('nik', $this->nik)->delete();
        DB::table((new GoldenTicketModel())->getTable())->insert([
            'nik' => $this->nik, 'active' => 1, 'for_dinas' => 0, 'for_leave' => 0, 'for_medical' => $for_medical,
        ]);
    }

    /** Submits one claim of $amount as the employee and returns what the controller answered with. */
    private function submit(int $amount): array
    {
        $controller = new class($this->nik) extends MedicalController {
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

        try {
            $controller->create_medical(Request::create('/create_medical', 'POST', [
                'kode_medical_type' => self::TYPE,
                'tgl_dokumen' => Carbon::today()->format('Y-m-d'),
                'pembayaran_muka' => 'Perusahaan',
                'diagnosa' => 'ticket test',
                'hari' => null,
                'actual_biaya_kamar' => 0,
                'detail' => [['kode_expense' => $this->expense, 'jumlah_klaim' => $amount, 'deskripsi' => 'ticket test']],
            ]));
        } catch (RuntimeException $answer) {
            return json_decode($answer->getMessage(), true);
        }
        $this->fail('create_medical answered nothing');
    }

    private function claim(): ?TrnMedicalModel
    {
        return TrnMedicalModel::where('nik', $this->nik)->where('diagnosa', 'ticket test')->first();
    }

    public function test_a_medical_ticket_skips_the_superior_and_leaves_om_pending(): void
    {
        $this->ticket(1);

        $answer = $this->submit(10001);

        $this->assertTrue($answer['ok'], json_encode($answer));
        $claim = $this->claim();
        $this->assertNotNull($claim->approved_superior_at);
        $this->assertSame($this->nik, (string) $claim->approved_superior_by);
        $this->assertNull($claim->approved_hrd_at);
    }

    public function test_a_medical_ticket_refuses_a_claim_above_the_remaining_balance(): void
    {
        $this->ticket(1);

        $answer = $this->submit(900000000);

        $this->assertFalse($answer['ok'], json_encode($answer));
        $this->assertNull($this->claim());
    }

    public function test_without_a_medical_flag_the_claim_waits_for_the_superior_and_is_still_capped(): void
    {
        $this->ticket(0);

        $answer = $this->submit(900000000);

        $this->assertTrue($answer['ok'], json_encode($answer));
        $claim = $this->claim();
        $this->assertNull($claim->approved_superior_at);
        $this->assertLessThan(900000000, (int) $claim->klaim_total);
    }
}
