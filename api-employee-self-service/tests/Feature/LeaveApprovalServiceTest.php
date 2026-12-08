<?php

namespace Tests\Feature;

use App\Models\ActivityModel;
use App\Models\BiodataModel;
use App\Models\TrnActivityModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnCutiModel;
use App\Models\TrnIzinDetailModel;
use App\Models\TrnIzinModel;
use App\Services\LeaveApprovalService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Uses the configured dev database. Leave, izin and trn_activity are on the default connection (the ess_transaction
// schema is only in the qualified table names), so one transaction on it rolls back every write.
class LeaveApprovalServiceTest extends TestCase
{
    private string $requester;

    private string $actor;

    private string $other_actor;

    private string $cuti_code;

    private string $izin_code;

    private string $other_code;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();

        [$this->requester, $this->actor, $this->other_actor] = BiodataModel::limit(3)->pluck('nik')->map(fn ($nik) => (string) $nik)->all();
        $this->cuti_code = (string) ActivityModel::where('kategori', 'cuti')->value('kode');
        $this->izin_code = (string) ActivityModel::where('kategori', 'izin')->value('kode');
        $this->other_code = (string) ActivityModel::whereNotIn('kode', [$this->cuti_code, $this->izin_code])->value('kode');
        $this->assertNotSame('', $this->cuti_code, 'the dev database needs a cuti activity');
        $this->assertNotSame('', $this->izin_code, 'the dev database needs an izin activity');
        $this->assertNotSame('', $this->other_code, 'the dev database needs a third activity');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function cuti(string ...$dates): TrnCutiModel
    {
        $trn = new TrnCutiModel();
        $trn->nik = $this->requester;
        $trn->reason = 'test';
        $trn->created_at = Carbon::now();
        $trn->updated_at = Carbon::now();
        $trn->created_by = $this->requester;
        $trn->updated_by = $this->requester;
        $trn->save();

        foreach ($dates as $date) {
            $detail = new TrnCutiDetailModel();
            $detail->id_plafon = null;
            $detail->id_header = $trn->id;
            $detail->kode_activity = $this->cuti_code;
            $detail->tipe = null;
            $detail->date = $date;
            $detail->created_at = Carbon::now();
            $detail->updated_at = Carbon::now();
            $detail->created_by = $this->requester;
            $detail->updated_by = $this->requester;
            $detail->save();
        }

        return $trn->load('cuti_detail');
    }

    private function izin(string ...$dates): TrnIzinModel
    {
        $trn = new TrnIzinModel();
        $trn->nik = $this->requester;
        $trn->reason = 'test';
        $trn->created_at = Carbon::now();
        $trn->updated_at = Carbon::now();
        $trn->created_by = $this->requester;
        $trn->updated_by = $this->requester;
        $trn->save();

        foreach ($dates as $date) {
            $detail = new TrnIzinDetailModel();
            $detail->id_header = $trn->id;
            $detail->kode_activity = $this->izin_code;
            $detail->date = $date;
            $detail->created_at = Carbon::now();
            $detail->updated_at = Carbon::now();
            $detail->created_by = $this->requester;
            $detail->updated_by = $this->requester;
            $detail->save();
        }

        return $trn;
    }

    private function activity(string $date, string $code): void
    {
        $row = new TrnActivityModel();
        $row->nik = $this->requester;
        $row->kode_activity = $code;
        $row->date = $date;
        $row->created_at = Carbon::now();
        $row->created_by = $this->requester;
        $row->updated_at = Carbon::now();
        $row->updated_by = $this->requester;
        $row->save();
    }

    private function activity_of(string $date): ?TrnActivityModel
    {
        return TrnActivityModel::where('nik', $this->requester)->where('date', $date)->first();
    }

    public function test_cuti_final_approval_writes_both_stages_and_the_activity(): void
    {
        $trn = $this->cuti('2037-03-02', '2037-03-03');

        app(LeaveApprovalService::class)->approve_cuti($trn, $this->actor, true);

        $trn = TrnCutiModel::findOrFail($trn->id);
        $this->assertSame($this->actor, (string) $trn->approved_by);
        $this->assertNotNull($trn->approved_at);
        $this->assertSame($this->actor, (string) $trn->approved_final_by);
        $this->assertNotNull($trn->approved_final_at);
        foreach (['2037-03-02', '2037-03-03'] as $date) {
            $this->assertSame($this->cuti_code, (string) $this->activity_of($date)?->kode_activity);
            $this->assertSame($this->actor, (string) $this->activity_of($date)->created_by);
        }
    }

    public function test_cuti_superior_stage_alone_writes_no_activity(): void
    {
        $trn = $this->cuti('2037-03-02');

        app(LeaveApprovalService::class)->approve_cuti($trn, $this->actor, false);

        $trn = TrnCutiModel::findOrFail($trn->id);
        $this->assertSame($this->actor, (string) $trn->approved_by);
        $this->assertNull($trn->approved_final_at);
        $this->assertNull($this->activity_of('2037-03-02'));
    }

    public function test_cuti_final_stage_keeps_the_superior_who_approved_first(): void
    {
        $trn = $this->cuti('2037-03-02');
        $service = app(LeaveApprovalService::class);
        $service->approve_cuti($trn, $this->actor, false);

        $service->approve_cuti(TrnCutiModel::with('cuti_detail')->findOrFail($trn->id), $this->other_actor, true);

        $trn = TrnCutiModel::findOrFail($trn->id);
        $this->assertSame($this->actor, (string) $trn->approved_by);
        $this->assertSame($this->other_actor, (string) $trn->approved_final_by);
        $this->assertNotNull($this->activity_of('2037-03-02'));
    }

    public function test_cuti_final_approval_overwrites_an_existing_activity(): void
    {
        $this->activity('2037-03-02', $this->other_code);
        $trn = $this->cuti('2037-03-02');

        app(LeaveApprovalService::class)->approve_cuti($trn, $this->actor, true);

        $this->assertSame($this->cuti_code, (string) $this->activity_of('2037-03-02')->kode_activity);
    }

    public function test_izin_approval_writes_the_given_activity_and_skips_dates_that_have_one(): void
    {
        $this->activity('2037-03-02', $this->other_code);
        $trn = $this->izin('2037-03-02', '2037-03-03');

        app(LeaveApprovalService::class)->approve_izin($trn, $this->actor, $this->izin_code);

        $trn = TrnIzinModel::findOrFail($trn->id);
        $this->assertSame($this->actor, (string) $trn->approved_by);
        $this->assertNotNull($trn->approved_at);
        $this->assertSame($this->other_code, (string) $this->activity_of('2037-03-02')->kode_activity);
        $this->assertSame($this->izin_code, (string) $this->activity_of('2037-03-03')->kode_activity);
    }

    public function test_izin_approval_without_an_activity_only_approves(): void
    {
        $trn = $this->izin('2037-03-02');

        app(LeaveApprovalService::class)->approve_izin($trn, $this->actor, null);

        $trn = TrnIzinModel::findOrFail($trn->id);
        $this->assertSame($this->actor, (string) $trn->approved_by);
        $this->assertNull($this->activity_of('2037-03-02'));
    }
}
