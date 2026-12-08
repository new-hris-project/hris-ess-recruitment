<?php

namespace Tests\Unit;

use App\Services\ApprovalReminderService;
use App\Services\NotificationService;
use App\Services\PendingApprovalService;
use App\Services\StaffEmailService;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\TestCase;

/**
 * No database and no push: the pending counts and NotificationService are stand-ins, and the two database reads of the
 * service (saved languages, marking old reminders as read) are replaced.
 */
class ApprovalReminderServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['ess.approval_reminder.email_enabled' => true]);
    }

    /**
     * @param array<int|string, int> $counts
     * @param array<string, string> $locales
     * @param array<string, int|null> $send_results per NIK; a missing NIK is saved with an id, 'throw' as a value is not supported (use $throw_for)
     * @param array<int, string> $throw_for NIKs whose send throws
     * @return array{ApprovalReminderService, object}
     */
    private function build(array $counts, array $locales = [], array $send_results = [], array $throw_for = []): array
    {
        $pending = $this->createMock(PendingApprovalService::class);
        $pending->method('counts')->willReturn($counts);

        $log = new class {
            /** @var array<int, array{nik: string, content: array<string, mixed>}> */
            public array $sent = [];
            /** @var array<int, string> */
            public array $marked = [];
            /** @var array<int, array{niks: array<int, string>, subject: string, text: string, locale: ?string}> */
            public array $emailed = [];
            public bool $email_throws = false;
        };

        $notifications = $this->createMock(NotificationService::class);
        $notifications->method('send')->willReturnCallback(function (array $content, array $targets, string $by) use ($log, $send_results, $throw_for) {
            $nik = $targets[0]['nik'][0];
            if (in_array($nik, $throw_for, true)) throw new RuntimeException('push down');
            $log->sent[] = ['nik' => $nik, 'by' => $by, 'content' => $content];
            if (array_key_exists($nik, $send_results) && $send_results[$nik] === null) return null;
            return ['id' => 100 + count($log->sent), 'recipients' => 1, 'push' => null];
        });

        $emails = $this->createMock(StaffEmailService::class);
        $emails->method('send')->willReturnCallback(function (array $niks, string $subject, string $text, array $details = [], array $log_fields = [], array $extra = [], ?string $locale = null) use ($log) {
            if ($log->email_throws) throw new RuntimeException('smtp down');
            $log->emailed[] = ['niks' => $niks, 'subject' => $subject, 'text' => $text, 'locale' => $locale];
            return true;
        });

        $service = new class($pending, $notifications, $emails, $locales, $log) extends ApprovalReminderService {
            public function __construct($pending, $notifications, $emails, private array $saved, private object $log)
            {
                parent::__construct($pending, $notifications, $emails);
            }

            protected function locales(array $niks): array
            {
                if (isset($this->saved['__throw'])) throw new RuntimeException('table missing');
                return $this->saved;
            }

            protected function mark_previous_as_read(string $nik, int $new_id): void
            {
                $this->log->marked[] = "$nik<$new_id";
            }
        };

        return [$service, $log];
    }

    public function test_only_the_given_niks_are_reminded(): void
    {
        [$service, $log] = $this->build([1001 => 5, 1002 => 3, 1003 => 2]);

        $result = $service->run(false, ['1002']);

        $this->assertSame(['approvers' => 1, 'sent' => 1, 'already_sent' => 0, 'failed' => 0], $result);
        $this->assertSame(['1002'], array_column($log->sent, 'nik'));
        $this->assertSame(['1002'], array_column($log->emailed, 'niks')[0]);
        $this->assertFalse(Cache::has(ApprovalReminderService::guard_key('1001', date('Y-m-d'))));
    }

    public function test_a_nik_with_nothing_waiting_gives_an_empty_result(): void
    {
        [$service, $log] = $this->build([1001 => 5]);

        $this->assertSame(['approvers' => 0, 'sent' => 0, 'already_sent' => 0, 'failed' => 0], $service->run(false, ['9999']));
        $this->assertSame([], $log->sent);
    }

    public function test_each_approver_gets_one_message_in_their_own_language(): void
    {
        [$service, $log] = $this->build([1001 => 5, 1002 => 3, 1003 => 2], ['1001' => 'en', '1002' => 'id']);

        $result = $service->run();

        $this->assertSame(['approvers' => 3, 'sent' => 3, 'already_sent' => 0, 'failed' => 0], $result);
        $this->assertSame(['1001', '1002', '1003'], array_column($log->sent, 'nik'));
        $this->assertSame('You have 5 requests waiting for your approval', $log->sent[0]['content']['subtitle']);
        $this->assertSame('Anda memiliki 3 pengajuan yang menunggu approval Anda', $log->sent[1]['content']['subtitle']);
        // No saved language: Indonesian
        $this->assertSame('Pengingat approval', $log->sent[2]['content']['title']);
    }

    public function test_message_is_a_push_to_the_approval_inbox_from_the_approver_to_themselves(): void
    {
        [$service, $log] = $this->build([1001 => 1], ['1001' => 'en']);

        $service->run();

        $this->assertSame('1001', $log->sent[0]['by']);
        $this->assertSame('push', $log->sent[0]['content']['type']);
        $this->assertSame('/approval', $log->sent[0]['content']['redirect_route']);
        $this->assertSame(['type' => 'approval_reminder', 'id' => '1001'], $log->sent[0]['content']['payload']);
        $this->assertSame('You have 1 request waiting for your approval', $log->sent[0]['content']['subtitle']);
    }

    public function test_a_second_run_the_same_day_sends_nothing_again(): void
    {
        [$service, $log] = $this->build([1001 => 2]);

        $service->run();
        $second = $service->run();

        $this->assertSame(['approvers' => 1, 'sent' => 0, 'already_sent' => 1, 'failed' => 0], $second);
        $this->assertCount(1, $log->sent);
    }

    public function test_a_failed_send_is_not_remembered_so_a_rerun_retries_only_it(): void
    {
        [$service, $log] = $this->build([1001 => 2, 1002 => 4], [], ['1001' => null]);

        $first = $service->run();
        $this->assertSame(['approvers' => 2, 'sent' => 1, 'already_sent' => 0, 'failed' => 1], $first);

        [$retry, $retry_log] = $this->build([1001 => 2, 1002 => 4]);
        $second = $retry->run();

        $this->assertSame(['approvers' => 2, 'sent' => 1, 'already_sent' => 1, 'failed' => 0], $second);
        $this->assertSame(['1001'], array_column($retry_log->sent, 'nik'));
    }

    public function test_one_approver_throwing_does_not_stop_the_others(): void
    {
        [$service, $log] = $this->build([1001 => 2, 1002 => 4, 1003 => 1], [], [], ['1002']);

        $result = $service->run();

        $this->assertSame(['approvers' => 3, 'sent' => 2, 'already_sent' => 0, 'failed' => 1], $result);
        $this->assertSame(['1001', '1003'], array_column($log->sent, 'nik'));
    }

    public function test_old_reminders_are_marked_as_read_only_after_a_successful_send(): void
    {
        [$service, $log] = $this->build([1001 => 2, 1002 => 4], [], ['1001' => null]);

        $service->run();

        $this->assertSame(['1002<102'], $log->marked);
    }

    public function test_dry_run_counts_but_sends_and_remembers_nothing(): void
    {
        [$service, $log] = $this->build([1001 => 2]);

        $this->assertSame(['approvers' => 1, 'sent' => 0, 'already_sent' => 0, 'failed' => 0], $service->run(dry_run: true));
        $this->assertSame([], $log->sent);
        $this->assertFalse(Cache::has(ApprovalReminderService::guard_key('1001', date('Y-m-d'))));
    }

    public function test_nobody_waiting_means_nothing_is_sent(): void
    {
        [$service, $log] = $this->build([]);

        $this->assertSame(['approvers' => 0, 'sent' => 0, 'already_sent' => 0, 'failed' => 0], $service->run());
        $this->assertSame([], $log->sent);
    }

    public function test_a_failed_language_lookup_still_sends_in_indonesian(): void
    {
        [$service, $log] = $this->build(['1001' => 2], ['__throw' => 'x']);

        $this->assertSame(['approvers' => 1, 'sent' => 1, 'already_sent' => 0, 'failed' => 0], $service->run());
        $this->assertSame('Pengingat approval', $log->sent[0]['content']['title']);
    }

    public function test_the_same_text_is_emailed_in_the_approvers_language(): void
    {
        [$service, $log] = $this->build(['1001' => 5, '1002' => 1], ['1001' => 'en']);

        $service->run();

        $this->assertSame([['1001'], ['1002']], array_column($log->emailed, 'niks'));
        $this->assertSame('Approval reminder', $log->emailed[0]['subject']);
        $this->assertSame($log->sent[0]['content']['subtitle'], $log->emailed[0]['text']);
        $this->assertSame('Pengingat approval', $log->emailed[1]['subject']);
        // The locale for the template's fixed text: the saved one, and id when the approver has none.
        $this->assertSame(['en', 'id'], array_column($log->emailed, 'locale'));
    }

    public function test_a_failing_email_does_not_fail_the_reminder(): void
    {
        [$service, $log] = $this->build(['1001' => 2]);
        $log->email_throws = true;

        $this->assertSame(['approvers' => 1, 'sent' => 1, 'already_sent' => 0, 'failed' => 0], $service->run());
        $this->assertTrue(Cache::has(ApprovalReminderService::guard_key('1001', date('Y-m-d'))));
    }

    public function test_no_email_when_its_switch_is_off_or_on_a_dry_run_or_when_the_push_was_not_saved(): void
    {
        config(['ess.approval_reminder.email_enabled' => false]);
        [$service, $log] = $this->build(['1001' => 2]);
        $service->run();
        $this->assertSame([], $log->emailed);

        config(['ess.approval_reminder.email_enabled' => true]);
        [$service, $log] = $this->build(['1001' => 2]);
        $service->run(dry_run: true);
        $this->assertSame([], $log->emailed);

        [$service, $log] = $this->build(['1002' => 2], [], ['1002' => null]);
        $service->run();
        $this->assertSame([], $log->emailed);
    }

    public function test_an_unknown_language_falls_back_to_indonesian(): void
    {
        [$service] = $this->build([]);

        $this->assertSame('Pengingat approval', $service->message(2, 'fr')['title']);
    }
}
