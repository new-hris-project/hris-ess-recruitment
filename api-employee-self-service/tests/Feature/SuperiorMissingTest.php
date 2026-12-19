<?php

namespace Tests\Feature;

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\MedicalController;
use App\Models\BiodataModel;
use App\Models\GoldenTicketModel;
use App\Models\TrnAttendanceModel;
use App\Models\TrnMedicalModel;
use App\Services\RequestDecisionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/** Medical claims and attendance corrections without a superior are refused with "contact HRD", like leave (U-22). Every write is rolled back. */
class SuperiorMissingTest extends TestCase
{
    private string $nik;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $this->nik = (string) BiodataModel::query()->whereNull('nik_superior_01')->whereNull('nik_superior_02')->value('nik');
        $this->assertNotSame('', $this->nik, 'the dev data needs an employee without a superior');
        GoldenTicketModel::where('nik', $this->nik)->delete();
    }

    protected function tearDown(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        DB::rollBack();
        parent::tearDown();
    }

    public function test_a_medical_claim_is_refused(): void
    {
        $before = TrnMedicalModel::where('nik', $this->nik)->count();
        $no = $this->answer($this->medical(), 'create_medical', ['kode_medical_type' => 'X', 'tgl_dokumen' => '2026-12-01', 'pembayaran_muka' => 'Employee', 'diagnosa' => 'x']);
        $this->assertSame([false, __('domain.medical_superior_missing'), 'superior_missing'], [$no['ok'], $no['message'], $no['code']]);
        $this->assertSame($before, TrnMedicalModel::where('nik', $this->nik)->count());
    }

    public function test_an_attendance_correction_is_refused_and_the_form_is_told(): void
    {
        $before = TrnAttendanceModel::where('nik', $this->nik)->count();
        $no = $this->answer($this->attendance(), 'create_attendance', ['date' => '2026-12-01', 'time_in' => '08:00', 'time_out' => '17:00', 'deskripsi' => 'x']);
        $this->assertSame([false, __('domain.attendance_superior_missing'), 'superior_missing'], [$no['ok'], $no['message'], $no['code']]);
        $this->assertSame($before, TrnAttendanceModel::where('nik', $this->nik)->count());
        $this->assertTrue($this->answer($this->attendance(), 'attendance_correction_setting')['data']['superior_missing']);
    }

    public function test_an_approved_request_cannot_be_canceled(): void
    {
        $row = ['nik' => $this->nik, 'approved_superior_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        $id = DB::table((new TrnAttendanceModel())->getTable())->insertGetId($row + ['date' => '2037-03-02', 'time_in' => '08:00', 'time_out' => '17:00', 'deskripsi' => 'x']);
        $no = $this->answer($this->attendance(), 'cancel_attendance', ['id' => $id, 'reason' => 'x']);
        $this->assertSame([false, __('domain.attendance_cancel_superior_missing')], [$no['ok'], $no['message']]);
        $this->assertNull(TrnAttendanceModel::find($id)->cancel_requested_at);

        $claim = DB::table((new TrnMedicalModel())->getTable())->whereNotNull('id')->first();
        $this->assertNotNull($claim, 'the dev data needs a medical claim to copy');
        DB::table((new TrnMedicalModel())->getTable())->insert(['id' => 'T/SUP/1', 'canceled_at' => null, 'rejected_superior_at' => null, 'rejected_hrd_at' => null, 'approved_hrd_at' => null,
            'cancel_requested_at' => null, 'cancel_approved_at' => null, 'cancel_rejected_at' => null] + $row + (array) $claim);
        $no = $this->answer($this->medical(), 'cancel_medical', ['id' => 'T/SUP/1', 'reason' => 'x']);
        $this->assertSame([false, __('domain.medical_cancel_superior_missing')], [$no['ok'], $no['message']]);
        $this->assertNull(TrnMedicalModel::find('T/SUP/1')->cancel_requested_at);
    }

    public function test_with_a_superior_the_form_is_open(): void
    {
        $decision = Mockery::mock(RequestDecisionService::class);
        $decision->shouldReceive('has_superior')->andReturn(true);
        app()->instance(RequestDecisionService::class, $decision);
        $this->assertFalse($this->answer($this->attendance(), 'attendance_correction_setting')['data']['superior_missing']);
        // past the superior check: refused for the date instead
        $no = $this->answer($this->medical(), 'create_medical', ['kode_medical_type' => 'X', 'tgl_dokumen' => '2099-12-01', 'pembayaran_muka' => 'Employee', 'diagnosa' => 'x']);
        $this->assertSame(__('domain.document_date_cannot_be_in_the_future_c22f63'), $no['message']);
    }

    private function answer(object $controller, string $method, array $input = []): array
    {
        try {
            $controller->$method(Request::create('/', $input ? 'POST' : 'GET', $input));
        } catch (RuntimeException $e) {
            return json_decode($e->getMessage(), true);
        }
        $this->fail('no answer');
    }

    private function medical(): MedicalController
    {
        return new class($this->nik) extends MedicalController {
            use AnswersAsException;
        };
    }

    private function attendance(): AttendanceController
    {
        return new class($this->nik) extends AttendanceController {
            use AnswersAsException;
        };
    }
}

trait AnswersAsException
{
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
}
