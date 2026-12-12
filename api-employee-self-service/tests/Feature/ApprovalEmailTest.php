<?php

namespace Tests\Feature;

use App\Mail\ApprovalRequestEmail;
use App\Models\BiodataModel;
use App\Models\TrnApprovalEmailTokenModel;
use App\Models\TrnDinasCancellationModel;
use App\Models\TrnDinasNewApprovalModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnUserLanguageModel;
use App\Services\ApprovalEmailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Uses the configured dummy dev database; every test rolls back all its writes (trips on ess_transaction, tokens on the default connection).
class ApprovalEmailTest extends TestCase
{
    private TrnDinasNewModel $trip;

    private string $approver;

    private string $requester;

    private string $other;

    private bool $own_default = true;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        DB::connection('ess_transaction')->beginTransaction();
        // full-api: the default connection may open the same ESS database (persistent PDO = the same handle); one transaction then
        $this->own_default = config('database.connections.'.config('database.default').'.database') !== config('database.connections.ess_transaction.database');
        if ($this->own_default) {
            DB::beginTransaction();
        }

        // An approver who already has an email address (editing mst_biodata here would wait on the trip's foreign-key lock).
        $this->approver = (string) BiodataModel::where('email_kantor', 'like', '%@%')->value('nik');
        $this->assertNotSame('', $this->approver, 'the dev database needs a biodata row with email_kantor');
        $this->save_language('en');
        $this->trip = TrnDinasNewModel::firstOrFail()->replicate();
        $this->trip->id = 'ATEST'.bin2hex(random_bytes(6));
        // the requester needs a superior of their own: a re-approval goes to the requester's superior (reset_for_reapproval)
        $this->requester = (string) BiodataModel::where('nik', '!=', $this->approver)->whereNotNull('nik_superior_01')->where('nik_superior_01', '!=', '')
            ->whereColumn('nik_superior_01', '!=', 'nik')->value('nik');
        $this->assertNotSame('', $this->requester, 'the dev database needs an employee with a superior');
        $this->other = (string) BiodataModel::whereNotIn('nik', [$this->approver, $this->requester])->value('nik');
        $this->trip->nik = $this->requester;
        $this->trip->created_by = $this->requester;
        $this->trip->approver_nik = $this->approver;
        $this->trip->kode_candidate = null;
        $this->trip->revision = 1;
        foreach (['approved_at', 'approved_by', 'approved_final_at', 'approved_final_by', 'rejected_at', 'rejected_by', 'rejected_reason', 'canceled_at', 'canceled_by', 'canceled_reason', 'finished_at', 'finished_by', 'actual_return_date'] as $column) {
            $this->trip->$column = null;
        }
        $this->trip->start_date = '2027-12-01';
        $this->trip->end_date = '2027-12-02';
        $this->trip->save();
    }

    protected function tearDown(): void
    {
        if ($this->own_default) {
            DB::rollBack();
        }
        DB::connection('ess_transaction')->rollBack();
        parent::tearDown();
    }

    /** The approver's saved language (rolled back with the rest): the email and the pages behind its buttons follow it. */
    private function save_language(string $locale): void
    {
        (new TrnUserLanguageModel())->newQuery()->updateOrInsert(['nik' => $this->approver], ['locale' => $locale, 'updated_at' => now()]);
    }

    /** Stores a token row for $this->trip and returns the raw token (the one that would be in the email). */
    private function token(string $action = 'approve', array $override = [], string $type = 'dinas', ?string $id = null): string
    {
        $raw = 'T'.bin2hex(random_bytes(24));
        (new TrnApprovalEmailTokenModel())->forceFill($override + [
            'token_hash' => TrnApprovalEmailTokenModel::hash_token($raw),
            'approver_nik' => $this->approver,
            'request_type' => $type,
            'request_id' => $id ?? $this->trip->id,
            'step' => $type === 'dinas' ? 'superior' : 'cancellation',
            'revision' => 1,
            'action' => $action,
            'expires_at' => now()->addHours(72),
        ])->save();

        return $raw;
    }

    private function history(): int
    {
        return TrnDinasNewApprovalModel::where('id_dinas', $this->trip->id)->count();
    }

    public function test_reapproval_clears_final_approval_even_when_requester_is_approver(): void
    {
        $this->trip->approver_nik = $this->requester;
        $this->trip->approved_at = now();
        $this->trip->approved_by = $this->requester;
        $this->trip->approved_final_at = now();
        $this->trip->approved_final_by = $this->requester;
        $this->trip->save();
        (new \App\Services\DinasApprovalService())->reset_for_reapproval($this->trip, $this->requester);
        $trip = $this->trip->fresh();
        $this->assertNull($trip->approved_at);
        $this->assertNull($trip->approved_final_at);
        $this->assertNull($trip->approved_final_by);
        $this->assertSame(0, $this->history());
    }

    public function test_approve_link_approves_once_and_burns_both_buttons(): void
    {
        $approve = $this->token('approve');
        $reject = $this->token('reject');

        $this->get("http://localhost/approval/$approve")->assertOk()->assertSee('Approved')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Referrer-Policy', 'no-referrer');

        $trip = $this->trip->fresh();
        $this->assertNotNull($trip->approved_at);
        $this->assertSame($this->approver, $trip->approved_by);
        $this->assertNotNull($trip->approved_final_at);
        $this->assertSame($this->approver, $trip->approved_final_by);
        $this->assertTrue($trip->ever_approved_final);
        $this->assertSame(1, $this->history());
        $this->assertNotNull(TrnApprovalEmailTokenModel::where('token_hash', TrnApprovalEmailTokenModel::hash_token($approve))->first()->used_at);
        $this->assertNotNull(TrnApprovalEmailTokenModel::where('token_hash', TrnApprovalEmailTokenModel::hash_token($approve))->first()->used_ip);
        $this->assertNotNull(TrnApprovalEmailTokenModel::where('token_hash', TrnApprovalEmailTokenModel::hash_token($reject))->first()->used_at);

        $this->get("http://localhost/approval/$approve")->assertOk()->assertSee('already been used');
        $this->get("http://localhost/approval/$reject")->assertOk()->assertSee('already been used');
        $this->assertSame(1, $this->history());
    }

    public function test_head_and_prefetch_never_approve(): void
    {
        $approve = $this->token('approve');

        $this->call('HEAD', "http://localhost/approval/$approve")->assertOk();
        $this->withHeaders(['Purpose' => 'prefetch'])->get("http://localhost/approval/$approve")->assertOk();
        $this->withHeaders(['Sec-Purpose' => 'prefetch;prerender'])->get("http://localhost/approval/$approve")->assertOk();

        $this->assertNull($this->trip->fresh()->approved_at);
        $this->assertNull(TrnApprovalEmailTokenModel::where('token_hash', TrnApprovalEmailTokenModel::hash_token($approve))->first()->used_at);
    }

    public function test_unknown_expired_and_wrong_action_links_change_nothing(): void
    {
        $this->get('http://localhost/approval/'.str_repeat('a', 48))->assertOk()->assertSee('not valid');

        $expired = $this->token('approve', ['expires_at' => now()->subMinute()]);
        $this->get("http://localhost/approval/$expired")->assertOk()->assertSee('expired');

        $approve = $this->token('approve');
        $this->post("http://localhost/approval/$approve", ['reason' => 'no'])->assertOk()->assertSee('not valid');

        $this->assertNull($this->trip->fresh()->approved_at);
        $this->assertNull($this->trip->fresh()->rejected_at);
        $this->assertSame(0, $this->history());
    }

    public function test_link_for_an_older_revision_does_nothing(): void
    {
        $approve = $this->token('approve', ['revision' => 1]);
        $this->trip->revision = 2;
        $this->trip->save();

        $this->get("http://localhost/approval/$approve")->assertOk()->assertSee('changed');

        $this->assertNull($this->trip->fresh()->approved_at);
        $this->assertSame(0, $this->history());
    }

    public function test_token_of_another_approver_cannot_decide(): void
    {
        $approve = $this->token('approve', ['approver_nik' => $this->other]);
        // the page speaks the language of the token's approver: this other approver reads English too
        (new TrnUserLanguageModel())->newQuery()->updateOrInsert(['nik' => $this->other], ['locale' => 'en', 'updated_at' => now()]);

        $this->get("http://localhost/approval/$approve")->assertOk()->assertSee('Not done');

        $this->assertNull($this->trip->fresh()->approved_at);
    }

    public function test_decided_trip_cannot_be_approved_again_from_an_old_email(): void
    {
        $this->trip->approved_at = now();
        $this->trip->approved_by = $this->approver;
        $this->trip->save();
        $approve = $this->token('approve');

        $this->get("http://localhost/approval/$approve")->assertOk()->assertSee('Not done');

        $this->assertSame(0, $this->history());
    }

    public function test_reject_link_shows_form_without_acting_and_needs_a_reason(): void
    {
        $reject = $this->token('reject');

        $this->get("http://localhost/approval/$reject")->assertOk()->assertSee('Reason for rejecting');
        $this->assertNull($this->trip->fresh()->rejected_at);

        $this->post("http://localhost/approval/$reject", ['reason' => '   '])->assertOk()->assertSee('Please write the reason');
        $this->assertNull($this->trip->fresh()->rejected_at);
        $this->assertNull(TrnApprovalEmailTokenModel::where('token_hash', TrnApprovalEmailTokenModel::hash_token($reject))->first()->used_at);

        $this->post("http://localhost/approval/$reject", ['reason' => 'Dates clash'])->assertOk()->assertSee('Rejected');

        $trip = $this->trip->fresh();
        $this->assertNotNull($trip->rejected_at);
        $this->assertSame('Dates clash', $trip->rejected_reason);
        $this->assertSame($this->approver, $trip->rejected_by);
        $this->assertSame(1, $this->history());
    }

    public function test_pages_and_email_follow_the_approvers_saved_language(): void
    {
        $this->save_language('id');
        $reject = $this->token('reject');
        $this->get("http://localhost/approval/$reject")->assertOk()->assertSee('Alasan penolakan')->assertDontSee('Reason for rejecting');
        $this->post("http://localhost/approval/$reject", ['reason' => '   '])->assertOk()->assertSee('Mohon tulis alasan penolakan');

        Mail::fake();
        (new ApprovalEmailService())->send_dinas_superior($this->trip->id);
        Mail::assertSent(ApprovalRequestEmail::class, function (ApprovalRequestEmail $mail): bool {
            $this->assertSame('id', $mail->language);
            $this->assertStringStartsWith('Perlu persetujuan: ', $mail->subjectLine);
            $this->assertStringContainsString('Setujui', $mail->render());

            return true;
        });

        $this->save_language('en');
        Mail::fake();
        (new ApprovalEmailService())->send_dinas_superior($this->trip->id);
        Mail::assertSent(ApprovalRequestEmail::class, function (ApprovalRequestEmail $mail): bool {
            $this->assertSame('en', $mail->language);
            $this->assertStringStartsWith('Approval needed: ', $mail->subjectLine);

            return true;
        });
    }

    public function test_cancellation_link_approves_the_cancellation(): void
    {
        $request = new TrnDinasCancellationModel();
        $request->id_dinas = $this->trip->id;
        $request->pending_id_dinas = $this->trip->id;
        $request->revision = 1;
        $request->approver_nik = $this->approver;
        $request->status = 'pending';
        $request->requested_reason = 'Plan changed';
        $request->requested_at = now();
        $request->requested_by = $this->trip->created_by;
        $request->created_by = $this->trip->created_by;
        $request->updated_by = $this->trip->created_by;
        $request->save();
        $approve = $this->token('approve', [], 'dinas_cancellation', (string) $request->id);

        $this->get("http://localhost/approval/$approve")->assertOk()->assertSee('cancellation request has been approved');

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertNotNull($this->trip->fresh()->canceled_at);
        $this->get("http://localhost/approval/$approve")->assertSee('already been used');
    }

    public function test_sending_stores_only_hashes_and_mails_the_approver(): void
    {
        Mail::fake();
        $address = trim((string) BiodataModel::where('nik', $this->approver)->value('email_kantor'));

        (new ApprovalEmailService())->send_dinas_superior($this->trip->id);

        Mail::assertSent(ApprovalRequestEmail::class, function (ApprovalRequestEmail $mail) use ($address) {
            $this->assertTrue($mail->hasTo($address));
            $this->assertStringContainsString('/approval/', $mail->approveUrl);
            $this->assertNotSame($mail->approveUrl, $mail->rejectUrl);
            $approve = basename($mail->approveUrl);
            $row = TrnApprovalEmailTokenModel::where('token_hash', TrnApprovalEmailTokenModel::hash_token($approve))->first();
            $this->assertNotNull($row);
            $this->assertSame('approve', $row->action);
            $this->assertSame($this->trip->id, $row->request_id);
            $this->assertNull(TrnApprovalEmailTokenModel::where('token_hash', $approve)->first(), 'the raw token must not be stored');
            $this->assertStringContainsString('Approve', $mail->render());

            return true;
        });
        $this->assertSame(2, TrnApprovalEmailTokenModel::where('request_id', $this->trip->id)->count());
    }

    public function test_nothing_is_sent_when_the_trip_no_longer_waits_for_the_approver(): void
    {
        Mail::fake();
        $this->trip->approved_at = now();
        $this->trip->save();

        (new ApprovalEmailService())->send_dinas_superior($this->trip->id);

        Mail::assertNothingSent();
        $this->assertSame(0, TrnApprovalEmailTokenModel::where('request_id', $this->trip->id)->count());
    }

    public function test_a_failing_mailer_never_breaks_the_caller(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('smtp down'));

        (new ApprovalEmailService())->send_dinas_superior($this->trip->id);

        $this->addToAssertionCount(1); // reaching here means the failure was swallowed; once() above proves a send was attempted
    }
}
