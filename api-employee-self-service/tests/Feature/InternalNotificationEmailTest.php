<?php

namespace Tests\Feature;

use App\Http\Controllers\InternalNotificationController;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\DinasDatabaseTestCase;

/** In-memory fixtures from DinasDatabaseTestCase: nothing reaches the shared database, mail is faked, the push is a mock. */
class InternalNotificationEmailTest extends DinasDatabaseTestCase
{
    private const KEY = 'test-internal-key';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.portal_recruitment.internal_key' => self::KEY]);
        $this->table('mst_biodata', ['nik', 'nama', 'email_kantor', 'email_pribadi']);
        DB::table('mst_biodata')->insert(['nik' => 'U1', 'nama' => 'User One', 'email_kantor' => 'u1@example.test']);
        DB::table('mst_biodata')->insert(['nik' => 'U2', 'nama' => 'User Two']);
        Mail::fake();
    }

    /** @var array<int, array<string, mixed>> every content array NotificationService::send received */
    private array $seen = [];

    private function pushes(): void
    {
        $notifications = \Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('send')->andReturnUsing(function (array $content): array {
            $this->seen[] = $content;

            return ['id' => 1, 'recipients' => 2, 'push' => null];
        });
        app()->instance(NotificationService::class, $notifications);
    }

    /** Calls the controller directly: APP_URL has a path, so a test request through the router would not match the route. */
    private function notify(array $payload_type, string $type = 'in_app'): \Symfony\Component\HttpFoundation\Response
    {
        $request = Request::create('/internal/notification', 'POST', [
            'niks' => ['U1', 'U2'], 'title' => 'Candidate approved', 'subtitle' => 'Budi approved this candidate',
            'type' => $type, 'payload' => $payload_type,
        ], [], [], ['HTTP_X_INTERNAL_KEY' => self::KEY]);

        return app(InternalNotificationController::class)->store($request);
    }

    /** UAT 2026-11-30: api-portal-recruitment emails the users itself (with the CV), so ESS only pushes: one email, not two. */
    public function test_a_screening_review_notice_is_pushed_even_when_sent_as_in_app_and_not_emailed(): void
    {
        $this->pushes();
        $this->assertSame(200, $this->notify(['type' => 'screening_review', 'id' => '12'])->getStatusCode());

        $this->assertSame('push', $this->seen[0]['type']);
        Mail::assertNothingSent();
    }

    public function test_other_notification_types_keep_their_type_and_send_no_email(): void
    {
        $this->pushes();
        $this->assertSame(200, $this->notify(['type' => 'something_else', 'id' => '1'])->getStatusCode());

        $this->assertSame('in_app', $this->seen[0]['type']);
        Mail::assertNothingSent();
    }

    // The wrong-key refusal (abort 404) is not tested here: the exception handler ends the PHP process with exit(), which would kill PHPUnit.
}
