<?php

namespace Tests\Feature;

use App\Http\Controllers\LeaveController;
use App\Models\ActivityModel;
use App\Models\BiodataModel;
use App\Models\GoldenTicketModel;
use App\Models\TrnActivityModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnCutiModel;
use App\Services\LeaveSaldoService;
use App\Services\PushNotificationService;
use App\Services\ShiftService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

// Uses the configured dev database and rolls every write back (leave, activity, golden ticket and notification rows are
// all on the default connection). create_leave ends in jsonTrue / jsonFalse, which call exit(), so the controller is
// subclassed to throw instead. Covers unpaid leave (potong_gaji) on the non-plafon branch of create_leave.
class LeaveUnpaidGoldenTicketTest extends TestCase
{
    private const DATE = '2037-03-02';

    private string $kode;

    /** An employee whose company has no unpaid-leave approver configured. */
    private string $without_approver;

    /** An employee whose company has one, and that approver's NIK. */
    private string $with_approver;

    private string $configured_approver;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        Mail::fake();
        app()->instance(PushNotificationService::class, \Mockery::mock(PushNotificationService::class)->shouldReceive('sendToNiks')->andReturn([])->getMock());

        // An unpaid leave that is not taken from the plafon, and needs no attachment or marriage.
        $activity = ActivityModel::where('kategori', 'cuti')->where('is_cuti_tidak_dibayar', 1)->where('is_plafon_cuti', 0)
            ->where('is_married', 0)->where('is_attachment', 0)->firstOrFail();
        $this->kode = (string) $activity->kode;

        $saldo = app(LeaveSaldoService::class);
        $shifts = new ShiftService();
        foreach (BiodataModel::limit(300)->get(['nik', 'jenis_kelamin']) as $biodata) {
            if (isset($this->without_approver, $this->with_approver)) {
                break;
            }
            if (! in_array($biodata->jenis_kelamin, explode('/', $activity->jekel)) || ! $shifts->has_shift((string) $biodata->nik)) {
                continue;
            }
            $day = $shifts->day((string) $biodata->nik, self::DATE);
            if (! $day || ! ($day->waktu_masuk || $day->waktu_keluar)) {
                continue;
            }
            $approver = $saldo->potongGajiApprover((string) $biodata->nik);
            if ($approver === null) {
                $this->without_approver ??= (string) $biodata->nik;
            } else {
                $this->with_approver ??= (string) $biodata->nik;
                $this->configured_approver ??= (string) $approver;
            }
        }
        $this->assertNotEmpty($this->without_approver ?? null, 'the dev database needs an employee with a shift on '.self::DATE.' and no unpaid-leave approver');
        $this->assertNotEmpty($this->with_approver ?? null, 'the dev database needs an employee with a shift on '.self::DATE.' and an unpaid-leave approver');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function ticket(string $nik, int $for_leave): void
    {
        DB::table((new GoldenTicketModel())->getTable())->where('nik', $nik)->delete();
        DB::table((new GoldenTicketModel())->getTable())->insert([
            'nik' => $nik, 'active' => 1, 'for_dinas' => 0, 'for_leave' => $for_leave, 'for_medical' => 0,
        ]);
    }

    /** Submits one day of unpaid leave as $nik and returns what the controller answered with. */
    private function submit(string $nik): array
    {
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

        try {
            $controller->create_leave(Request::create('/create_leave', 'POST', [
                'kode_activity' => $this->kode, 'reason' => 'ticket test', 'date' => [self::DATE],
            ]));
        } catch (RuntimeException $answer) {
            return json_decode($answer->getMessage(), true);
        }
        $this->fail('create_leave answered nothing');
    }

    private function leave(string $nik): ?TrnCutiModel
    {
        return TrnCutiModel::where('nik', $nik)->where('reason', 'ticket test')->first();
    }

    public function test_a_ticket_holder_gets_unpaid_leave_approved_when_no_approver_is_configured(): void
    {
        $this->ticket($this->without_approver, 1);

        $answer = $this->submit($this->without_approver);

        $this->assertTrue($answer['ok'], json_encode($answer));
        $leave = $this->leave($this->without_approver);
        $this->assertSame($this->without_approver, (string) $leave->approved_by);
        $this->assertSame($this->without_approver, (string) $leave->approved_final_by);
        $this->assertNotNull($leave->approved_final_at);
        $this->assertSame('potong_gaji', TrnCutiDetailModel::where('id_header', $leave->id)->value('tipe'));
        $this->assertSame($this->kode, (string) TrnActivityModel::where('nik', $this->without_approver)->where('date', self::DATE)->value('kode_activity'));
    }

    public function test_without_a_ticket_unpaid_leave_is_still_refused_when_no_approver_is_configured(): void
    {
        $answer = $this->submit($this->without_approver);

        $this->assertFalse($answer['ok']);
        $this->assertSame('unpaid_leave_approval_not_set', $answer['code']);
        $this->assertNull($this->leave($this->without_approver));
    }

    public function test_a_ticket_without_the_leave_flag_is_still_refused_when_no_approver_is_configured(): void
    {
        $this->ticket($this->without_approver, 0);

        $answer = $this->submit($this->without_approver);

        $this->assertFalse($answer['ok']);
        $this->assertSame('unpaid_leave_approval_not_set', $answer['code']);
        $this->assertNull($this->leave($this->without_approver));
    }

    public function test_a_ticket_holder_approves_their_own_unpaid_leave_even_when_an_approver_is_configured(): void
    {
        $this->ticket($this->with_approver, 1);

        $answer = $this->submit($this->with_approver);

        $this->assertTrue($answer['ok'], json_encode($answer));
        $leave = $this->leave($this->with_approver);
        $this->assertSame($this->with_approver, (string) $leave->approved_final_by);
        $this->assertNotSame($this->configured_approver, (string) $leave->approved_final_by);
        $this->assertNotNull($leave->approved_final_at);
    }
}
