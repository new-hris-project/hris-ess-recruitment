<?php

namespace Tests\Feature;

use App\Mail\ESSEmail;
use App\Models\TrnTalentRequestModel;
use App\Services\NotificationService;
use App\Services\TalentRequestNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\DinasDatabaseTestCase;

/** In-memory fixtures from DinasDatabaseTestCase: nothing reaches the shared database, mail is faked and the push is a mock. */
class TalentRequestNotificationTest extends DinasDatabaseTestCase
{
    private function ptk(): TrnTalentRequestModel
    {
        $ptk = new TrnTalentRequestModel();
        $ptk->forceFill(['kode' => 'PTK-1', 'created_by' => 'REQ']);
        $ptk->setRelation('approvers', collect([(object) ['nik' => 'APP1'], (object) ['nik' => 'APP2']]));

        return $ptk;
    }

    private function people(): void
    {
        $this->table('mst_biodata', ['nik', 'nama', 'email_kantor', 'email_pribadi']);
        DB::table('mst_biodata')->insert(['nik' => 'REQ', 'nama' => 'Requester', 'email_kantor' => 'req@example.test']);
        DB::table('mst_biodata')->insert(['nik' => 'APP1', 'nama' => 'Approver One', 'email_pribadi' => 'app1@example.test']);
        DB::table('mst_biodata')->insert(['nik' => 'APP2', 'nama' => 'Approver Two']);
    }

    public function test_a_cancelled_ptk_is_emailed_with_the_push_recipients_and_without_the_actor(): void
    {
        $this->people();
        Mail::fake();
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('send')->once()->withArgs(fn (array $push, array $targets, string $actor): bool => $targets === [['nik' => ['REQ', 'APP2']]] && $actor === 'APP1');

        (new TalentRequestNotificationService($notifications))->canceled($this->ptk(), 'APP1');

        // APP2 has no email on file and is skipped; the actor APP1 is not mailed.
        Mail::assertSent(ESSEmail::class, 1);
        Mail::assertSent(ESSEmail::class, fn (ESSEmail $mail): bool => $mail->hasTo('req@example.test') && $mail->subjectLine === 'PTK Canceled' && str_contains($mail->body, 'PTK-1'));
    }

    public function test_the_email_is_still_sent_when_the_push_fails(): void
    {
        $this->people();
        Mail::fake();
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('send')->andThrow(new \RuntimeException('FCM down'));

        (new TalentRequestNotificationService($notifications))->canceled($this->ptk(), 'APP1');

        Mail::assertSent(ESSEmail::class, 1);
    }

    public function test_a_failing_mailer_does_not_break_the_request(): void
    {
        $this->people();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('send')->once();

        (new TalentRequestNotificationService($notifications))->canceled($this->ptk(), 'APP1');

        $this->addToAssertionCount(1);
    }

    public function test_a_rejection_at_the_verification_tells_the_reason_to_the_requester_and_every_approver(): void
    {
        $this->people();
        Mail::fake();
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('send')->once()->withArgs(fn (array $push, array $targets): bool => $targets === [['nik' => ['REQ', 'APP1', 'APP2']]]);
        $ptk = $this->ptk()->forceFill(['verified_status' => 'rejected', 'verified_catatan' => 'Not in the plan']);

        (new TalentRequestNotificationService($notifications))->canceled($ptk, 'VER');

        Mail::assertSent(ESSEmail::class, fn (ESSEmail $mail): bool => $mail->subjectLine === 'PTK Rejected' && str_contains($mail->body, 'Not in the plan'));
    }
}
