<?php

namespace Tests\Unit;

use App\Models\TrnApprovalNudgeModel;
use App\Services\ApprovalEmailService;
use App\Services\ApprovalNudgeService;
use App\Services\ApprovalRefusal;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

/**
 * The rules of the nudge: who may press, when it is refused, and claim -> push -> email -> release. The database and the senders are
 * stand-ins (the anonymous subclass overrides the protected seams), so nothing is read, written or sent.
 */
class ApprovalNudgeServiceTest extends TestCase
{
    /**
     * @param ?array<string, mixed> $request the request's attributes, null when it does not exist
     * @param array<int, string> $approvers
     * @return object{service: ApprovalNudgeService, calls: \ArrayObject}
     */
    private function make(?array $request, array $approvers, bool $already_today, int $pushed, ApprovalEmailService $emails): object
    {
        $calls = new \ArrayObject(['claim' => 0, 'release' => 0, 'record' => null, 'push' => 0]);

        $service = new class($this->createMock(NotificationService::class), $emails, $request, $approvers, $already_today, $pushed, $calls) extends ApprovalNudgeService {
            public function __construct(NotificationService $n, ApprovalEmailService $e, private ?array $request, private array $approvers, private bool $already_today, private int $pushed, private \ArrayObject $calls)
            {
                parent::__construct($n, $e);
            }

            protected function find_request(string $type, string $id): ?Model
            {
                return $this->request === null ? null : (new TrnApprovalNudgeModel())->forceFill($this->request);
            }

            protected function current_approvers(string $type, Model $trn): array
            {
                return $this->approvers;
            }

            protected function claim(string $type, string $id, string $nik): ?TrnApprovalNudgeModel
            {
                $this->calls['claim']++;
                return $this->already_today ? null : new TrnApprovalNudgeModel();
            }

            protected function release(TrnApprovalNudgeModel $row): void
            {
                $this->calls['release']++;
            }

            protected function record(TrnApprovalNudgeModel $row, bool $emailed): void
            {
                $this->calls['record'] = $emailed;
            }

            protected function push(string $type, Model $trn, string $nik, array $superiors): int
            {
                $this->calls['push']++;
                return $this->pushed;
            }
        };

        return (object)['service' => $service, 'calls' => $calls];
    }

    private function emails(bool $expect_sent): ApprovalEmailService
    {
        $emails = $this->createMock(ApprovalEmailService::class);
        if ($expect_sent) {
            $emails->expects($this->once())->method('send_request');
        } else {
            $emails->expects($this->never())->method('send_request');
        }

        return $emails;
    }

    private function refusal(callable $run): ApprovalRefusal
    {
        try {
            $run();
        } catch (ApprovalRefusal $e) {
            return $e;
        }
        $this->fail('Expected an ApprovalRefusal');
    }

    public function test_a_type_that_cannot_be_nudged_is_refused_before_anything_is_read(): void
    {
        $t = $this->make(['nik' => '1'], ['9'], false, 1, $this->emails(false));

        $e = $this->refusal(fn() => $t->service->nudge('dinas_cancellation', '5', '1'));

        $this->assertSame(422, $e->status);
        $this->assertSame(0, $t->calls['claim']);
    }

    public function test_a_missing_request_and_somebody_elses_request_look_the_same(): void
    {
        $missing = $this->make(null, ['9'], false, 1, $this->emails(false));
        $other = $this->make(['nik' => '2'], ['9'], false, 1, $this->emails(false));

        $a = $this->refusal(fn() => $missing->service->nudge('cuti', '5', '1'));
        $b = $this->refusal(fn() => $other->service->nudge('cuti', '5', '1'));

        $this->assertSame(404, $a->status);
        $this->assertSame(404, $b->status);
        $this->assertSame($a->getMessage(), $b->getMessage());
        $this->assertSame(0, $other->calls['claim']);
    }

    public function test_a_request_nobody_can_decide_now_is_refused_without_using_up_the_day(): void
    {
        $t = $this->make(['nik' => '1'], [], false, 1, $this->emails(false));

        $e = $this->refusal(fn() => $t->service->nudge('cuti', '5', '1'));

        $this->assertSame(409, $e->status);
        $this->assertSame(0, $t->calls['claim']);
    }

    public function test_a_second_press_the_same_day_is_refused_and_sends_nothing(): void
    {
        $t = $this->make(['nik' => '1'], ['9'], true, 1, $this->emails(false));

        $e = $this->refusal(fn() => $t->service->nudge('cuti', '5', '1'));

        $this->assertSame(429, $e->status);
        $this->assertSame(0, $t->calls['push']);
        $this->assertSame(0, $t->calls['release']);
    }

    public function test_when_no_push_is_delivered_the_claim_is_released_and_no_email_is_sent(): void
    {
        $t = $this->make(['nik' => '1'], ['9'], false, 0, $this->emails(false));

        $e = $this->refusal(fn() => $t->service->nudge('cuti', '5', '1'));

        $this->assertSame(502, $e->status);
        $this->assertSame(1, $t->calls['release']);
        $this->assertNull($t->calls['record']);
    }

    public function test_a_delivered_push_keeps_the_claim_and_sends_the_email(): void
    {
        $t = $this->make(['nik' => '1'], ['9', '8'], false, 2, $this->emails(true));

        $result = $t->service->nudge('medical', '5', '1');

        $this->assertSame(['reminded' => 2], $result);
        $this->assertSame(0, $t->calls['release']);
        $this->assertTrue($t->calls['record']);
    }

    public function test_attendance_gets_the_push_but_no_email(): void
    {
        $t = $this->make(['nik' => '1'], ['9'], false, 1, $this->emails(false));

        $result = $t->service->nudge('attendance', '5', '1');

        $this->assertSame(['reminded' => 1], $result);
        $this->assertFalse($t->calls['record']);
    }
}
