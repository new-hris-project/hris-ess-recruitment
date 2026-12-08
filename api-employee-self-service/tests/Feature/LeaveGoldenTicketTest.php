<?php

namespace Tests\Feature;

use App\Http\Controllers\LeaveController;
use App\Models\ActivityModel;
use App\Models\BiodataModel;
use App\Models\GoldenTicketModel;
use App\Models\TrnActivityModel;
use App\Models\TrnIzinModel;
use App\Services\PushNotificationService;
use App\Services\ShiftService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

// Uses the configured dev database and rolls every write back (leave, izin, activity, golden ticket and notification
// rows are all on the default connection). create_leave ends in jsonTrue / jsonFalse, which call exit(), so the
// controller is subclassed to throw instead.
class LeaveGoldenTicketTest extends TestCase
{
    private const DATE = '2037-03-02';

    private string $nik;

    private string $kode;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        Mail::fake();
        app()->instance(PushNotificationService::class, \Mockery::mock(PushNotificationService::class)->shouldReceive('sendToNiks')->andReturn([])->getMock());

        // An izin that needs no attachment or marriage, and an employee of the right gender who works on DATE.
        $activity = ActivityModel::where('kategori', 'izin')->where('is_married', 0)->where('is_attachment', 0)->firstOrFail();
        $this->kode = (string) $activity->kode;
        $shifts = new ShiftService();
        foreach (BiodataModel::limit(200)->get(['nik', 'jenis_kelamin']) as $biodata) {
            if (! in_array($biodata->jenis_kelamin, explode('/', $activity->jekel)) || ! $shifts->has_shift((string) $biodata->nik)) {
                continue;
            }
            $day = $shifts->day((string) $biodata->nik, self::DATE);
            if ($day && ($day->waktu_masuk || $day->waktu_keluar)) {
                $this->nik = (string) $biodata->nik;
                break;
            }
        }
        $this->assertNotEmpty($this->nik ?? null, 'the dev database needs an employee with a shift on '.self::DATE);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function ticket(int $for_leave): void
    {
        DB::table((new GoldenTicketModel())->getTable())->where('nik', $this->nik)->delete();
        DB::table((new GoldenTicketModel())->getTable())->insert([
            'nik' => $this->nik, 'active' => 1, 'for_dinas' => 0, 'for_leave' => $for_leave, 'for_medical' => 0,
        ]);
    }

    /** Submits an izin as $this->nik and returns what the controller answered with. */
    private function submit(): array
    {
        $controller = new class($this->nik) extends LeaveController {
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

    public function test_a_leave_ticket_approves_an_izin_on_submit(): void
    {
        $this->ticket(1);

        $answer = $this->submit();

        $this->assertTrue($answer['ok'], json_encode($answer));
        $izin = TrnIzinModel::where('nik', $this->nik)->firstOrFail();
        $this->assertNotNull($izin->approved_at);
        $this->assertSame($this->nik, (string) $izin->approved_by);
        $this->assertSame($this->kode, (string) TrnActivityModel::where('nik', $this->nik)->where('date', self::DATE)->value('kode_activity'));
    }

    public function test_without_a_leave_flag_the_izin_waits_for_the_superior(): void
    {
        $this->ticket(0);

        $answer = $this->submit();

        $this->assertTrue($answer['ok'], json_encode($answer));
        $izin = TrnIzinModel::where('nik', $this->nik)->firstOrFail();
        $this->assertNull($izin->approved_at);
        $this->assertNull(TrnActivityModel::where('nik', $this->nik)->where('date', self::DATE)->first());
    }
}
