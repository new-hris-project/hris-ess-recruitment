<?php

namespace Tests\Feature;

use App\Http\Controllers\LeaveController;
use App\Models\ActivityModel;
use App\Models\BiodataModel;
use App\Models\TrnActivityModel;
use App\Models\TrnIzinModel;
use App\Services\PushNotificationService;
use App\Services\ShiftService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

// Uses the configured dev database and rolls every write back (izin, activity and notification
// rows are all on the default connection). create_leave ends in jsonTrue / jsonFalse, which call exit(), so the
// controller is subclassed to throw instead.
class LeaveOnceTest extends TestCase
{
    private const DATE = '2037-03-02';

    private string $nik;

    private string $kode;

    /** @var list<string> other days the employee works on */
    private array $days = [];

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
        for ($i = 1; $i < 30 && count($this->days) < 3; $i++) {
            $d = date('Y-m-d', strtotime(self::DATE." +$i days"));
            $s = $shifts->day((string) ($this->nik ?? ''), $d);
            if ($s && ($s->waktu_masuk || $s->waktu_keluar)) {
                $this->days[] = $d;
            }
        }
        $this->assertNotEmpty($this->nik ?? null, 'the dev database needs an employee with a shift on '.self::DATE);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    /** Submits an izin as $this->nik and returns what the controller answered with. */
    private function submit(string $date = self::DATE): array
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
                'kode_activity' => $this->kode, 'reason' => 'once test', 'date' => [$date],
            ]));
        } catch (RuntimeException $answer) {
            return json_decode($answer->getMessage(), true);
        }
        $this->fail('create_leave answered nothing');
    }

    private function setOnce(int $value): void
    {
        DB::table((new ActivityModel())->getTable())->where('kode', $this->kode)->update(['is_only_once' => $value]);
        foreach ([TrnIzinModel::class, TrnActivityModel::class] as $m) {
            $this->assertFalse($m::where('nik', $this->nik)->whereDate($m === TrnIzinModel::class ? 'created_at' : 'date', '>=', '2037-01-01')->exists());
        }
        // what the employee really took of this activity is out of the way for the test (rolled back)
        DB::table((new TrnActivityModel())->getTable())->where('nik', $this->nik)->where('kode_activity', $this->kode)->delete();
        TrnIzinModel::where('nik', $this->nik)->update(['canceled_at' => now()]);
    }

    public function test_a_second_request_is_refused_until_the_first_is_rejected_or_canceled(): void
    {
        $this->setOnce(1);
        $this->assertTrue($this->submit()['ok']);

        $no = $this->submit($this->days[0]);
        $this->assertFalse($no['ok']);
        $this->assertSame(__('domain.leave_only_once'), $no['message']);

        TrnIzinModel::where('nik', $this->nik)->whereNull('canceled_at')->update(['rejected_at' => now()]);
        $this->assertTrue($this->submit($this->days[0])['ok']);
        $this->assertFalse($this->submit($this->days[1])['ok']);
        TrnIzinModel::where('nik', $this->nik)->whereNull('rejected_at')->update(['canceled_at' => now()]);
        $this->assertTrue($this->submit($this->days[1])['ok']);
    }

    public function test_one_taken_before_the_join_date_does_not_count_and_other_activities_are_free(): void
    {
        $this->setOnce(1);
        $join = substr((string) BiodataModel::where('nik', $this->nik)->value('tanggal_bergabung'), 0, 10);
        $row = fn (string $date) => DB::table((new TrnActivityModel())->getTable())->insert(['nik' => $this->nik, 'kode_activity' => $this->kode, 'date' => $date, 'created_at' => now(), 'updated_at' => now()]);
        $row(date('Y-m-d', strtotime("$join -1 day")));
        $this->assertFalse(app(\App\Services\LeaveOnceService::class)->taken($this->nik, $this->kode));
        $row($join);
        $this->assertTrue(app(\App\Services\LeaveOnceService::class)->taken($this->nik, $this->kode));

        $this->setOnce(0);
        $this->assertTrue($this->submit()['ok']);
        $this->assertTrue($this->submit($this->days[0])['ok']);
    }
}
