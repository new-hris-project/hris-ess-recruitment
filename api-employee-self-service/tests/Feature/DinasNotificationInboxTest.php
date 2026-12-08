<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasNotificationController;
use App\Services\DinasInboxService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\DinasDatabaseTestCase;

/**
 * GET dinas_notification and PATCH dinas_notification/read on mobile. In-memory SQLite, no configured server is contacted.
 */
class DinasNotificationInboxTest extends DinasDatabaseTestCase
{
    public function test_a_user_sees_only_the_events_addressed_to_them(): void
    {
        $this->event('issued:1', 'person', 'EMP');
        $this->event('issued:2', 'person', 'EMP');
        $this->event('issued:3', 'person', 'OTHER');
        $this->event('approved:1', 'om', null);

        $out = $this->endpoint('index', 'EMP');

        $this->assertTrue($out['success']);
        $this->assertCount(2, $out['data']);
        $this->assertSame(2, $out['unread_count']);
        $this->assertSame(['issued', 'issued'], array_column($out['data'], 'kind'));
    }

    public function test_office_management_events_never_reach_mobile(): void
    {
        $this->seedOm();
        $this->event('approved:1', 'om', null);
        $this->event('offer_accepted:1', 'om', null);

        $out = $this->endpoint('index', 'OM');

        $this->assertSame([], $out['data']);
        $this->assertSame(0, $out['unread_count']);
    }

    public function test_reading_marks_only_the_caller_and_drops_the_unread_count(): void
    {
        $this->event('issued:1', 'person', 'EMP');
        $this->event('issued:2', 'person', 'EMP');

        $marked = $this->endpoint('read', 'EMP', ['ids' => [1]]);
        $this->assertSame(1, $marked['marked']);

        $this->assertSame(1, $this->endpoint('index', 'EMP')['unread_count']);
        $unread = $this->endpoint('index', 'EMP', query: ['unread' => '1']);
        $this->assertCount(1, $unread['data']);
        $this->assertSame(2, $unread['data'][0]['id']);
    }

    public function test_a_user_cannot_mark_someone_elses_event_as_read(): void
    {
        $this->event('issued:1', 'person', 'OTHER');

        $out = $this->endpoint('read', 'EMP', ['ids' => [1]]);

        $this->assertSame(0, $out['marked']);
        $this->assertSame(0, DB::table('trn_dinas_notification_read')->count());
        $this->assertSame(1, $this->endpoint('index', 'OTHER')['unread_count']);
    }

    public function test_all_marks_everything_the_caller_can_see(): void
    {
        $this->event('issued:1', 'person', 'EMP');
        $this->event('issued:2', 'person', 'EMP');
        $this->event('issued:3', 'person', 'OTHER');

        $out = $this->endpoint('read', 'EMP', ['all' => true]);

        $this->assertSame(2, $out['marked']);
        $this->assertSame(0, $this->endpoint('index', 'EMP')['unread_count']);
        $this->assertSame(1, $this->endpoint('index', 'OTHER')['unread_count']);
    }

    public function test_ids_must_be_a_list_of_integers_unless_all_is_true(): void
    {
        foreach ([[], ['ids' => []], ['ids' => 'x'], ['ids' => [1, 'a']], ['all' => 'true']] as $body) {
            $out = $this->endpoint('read', 'EMP', $body);

            $this->assertFalse($out['success']);
            $this->assertSame(__('domain.dinas_notification_ids_must_be_a_list_or_all_must_be_true'), $out['message']);
        }
    }

    private function event(string $key, string $audience, ?string $nik): void
    {
        (new DinasInboxService())->record($key, 'TEST-TRIP', explode(':', $key)[0], $audience, $nik, 'Something happened', 'No action needed');
    }

    /** Runs the endpoint and returns what it would have sent; jsonTrue / jsonFalse normally exit(), so they throw the payload here. */
    private function endpoint(string $action, string $nik, array $body = [], array $query = []): array
    {
        $controller = new class extends DinasNotificationController {
            public function getNik($token) { return $token; }
            public function jsonTrue($param = false): never { throw new InboxResponseSent(['success' => true] + (array) $param); }
            public function jsonFalse($param = false, $code = false): never { throw new InboxResponseSent(['success' => false, 'message' => is_array($param) ? ($param['message'] ?? '') : $param]); }
        };
        $server = ['HTTP_AUTHORIZATION' => 'Bearer '.$nik];
        $request = $action === 'read'
            ? Request::create('/dinas_notification/read', 'PATCH', [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], json_encode($body))
            : Request::create('/dinas_notification', 'GET', $query, [], [], $server);
        try {
            $controller->{$action}($request);
        } catch (InboxResponseSent $sent) {
            return json_decode(json_encode($sent->payload), true);
        }
        $this->fail('The endpoint did not answer');
    }
}

class InboxResponseSent extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
