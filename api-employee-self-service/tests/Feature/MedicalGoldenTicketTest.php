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
    private const NIK = '9900000006';

    private const TYPE = 'MT001';

    private const EXPENSE = 'EXP001';

    private bool $own_default = true;

    protected function setUp(): void
    {
        parent::setUp();
        DB::connection('ess_transaction')->beginTransaction();
        // full-api: the default connection may open the same ESS database (persistent PDO = the same handle); one transaction then
        $this->own_default = config('database.connections.'.config('database.default').'.database') !== config('database.connections.ess_transaction.database');
        if ($this->own_default) {
            DB::beginTransaction();
        }
        Mail::fake();
        app()->instance(PushNotificationService::class, \Mockery::mock(PushNotificationService::class)->shouldReceive('sendToNiks')->andReturn([])->getMock());
    }

    protected function tearDown(): void
    {
        if ($this->own_default) {
            DB::rollBack();
        }
        DB::connection('ess_transaction')->rollBack();
        parent::tearDown();
    }

    private function ticket(int $for_medical): void
    {
        DB::table((new GoldenTicketModel())->getTable())->where('nik', self::NIK)->delete();
        DB::table((new GoldenTicketModel())->getTable())->insert([
            'nik' => self::NIK, 'active' => 1, 'for_dinas' => 0, 'for_leave' => 0, 'for_medical' => $for_medical,
        ]);
    }

    /** Submits one claim of $amount as the employee and returns what the controller answered with. */
    private function submit(int $amount): array
    {
        $controller = new class(self::NIK) extends MedicalController {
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
                'detail' => [['kode_expense' => self::EXPENSE, 'jumlah_klaim' => $amount, 'deskripsi' => 'ticket test']],
            ]));
        } catch (RuntimeException $answer) {
            return json_decode($answer->getMessage(), true);
        }
        $this->fail('create_medical answered nothing');
    }

    private function claim(): ?TrnMedicalModel
    {
        return TrnMedicalModel::where('nik', self::NIK)->where('diagnosa', 'ticket test')->first();
    }

    public function test_a_medical_ticket_skips_the_superior_and_leaves_om_pending(): void
    {
        $this->ticket(1);

        $answer = $this->submit(10001);

        $this->assertTrue($answer['ok'], json_encode($answer));
        $claim = $this->claim();
        $this->assertNotNull($claim->approved_superior_at);
        $this->assertSame(self::NIK, (string) $claim->approved_superior_by);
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
