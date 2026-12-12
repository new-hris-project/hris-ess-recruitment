<?php

namespace Tests\Feature;

use App\Services\HrisAccess;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** HRIS 3200 decides who may still use ESS; ESS asks it with the caller's own token (the user, 05-12-2026) */
class HrisAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.hris_ess.url' => 'http://hris.test/hris-ess']);
        Cache::flush();
    }

    // full-api option 2 (12-12-2026): nothing kept, HRIS is asked on every request (a termination counts at once)
    public function test_an_active_employee_is_asked_on_every_request(): void
    {
        Http::fake(['hris.test/*' => Http::response(['success' => true, 'data' => ['active' => true]])]);
        $this->assertSame(HrisAccess::ACTIVE, HrisAccess::check('7|tok', '7'));
        $this->assertSame(HrisAccess::ACTIVE, HrisAccess::check('7|tok', '7'));
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r->url() === 'http://hris.test/hris-ess/access' && $r->hasHeader('Authorization', 'Bearer 7|tok'));
    }

    public function test_a_leaver_is_refused_even_after_an_earlier_yes(): void
    {
        Http::fakeSequence('hris.test/*')->push(['success' => true, 'data' => ['active' => true]])->push(['success' => false, 'message' => 'This employee has left the company.'], 403);
        $this->assertSame(HrisAccess::ACTIVE, HrisAccess::check('7|tok', '7'));
        $this->travel(61)->seconds();
        $this->assertSame(HrisAccess::LEFT, HrisAccess::check('7|tok', '7'));
    }

    // full-api option 2: HRIS not reachable refuses, also right after a yes (no stale answer)
    public function test_hris_down_is_never_a_yes(): void
    {
        Http::fake(['hris.test/*' => fn () => throw new ConnectionException('down')]);
        $this->assertSame(HrisAccess::UNAVAILABLE, HrisAccess::check('8|tok', '8'));
        Cache::put('hris_access:8:last', time(), 3600);
        $this->assertSame(HrisAccess::UNAVAILABLE, HrisAccess::check('8|tok', '8'));
    }

    public function test_an_error_of_hris_is_not_a_yes(): void
    {
        Http::fake(['hris.test/*' => Http::response(['success' => false], 500)]);
        $this->assertSame(HrisAccess::UNAVAILABLE, HrisAccess::check('9|tok', '9'));
    }

    public function test_a_wrong_answer_is_not_a_yes(): void
    {
        Http::fake(['hris.test/*' => Http::response('<html>ok</html>', 200)]);
        $this->assertSame(HrisAccess::UNAVAILABLE, HrisAccess::check('7|tok', '7'));
    }

    public function test_off_without_hris(): void
    {
        config(['services.hris_ess.url' => '']);
        Http::fake();
        $this->assertSame(HrisAccess::ACTIVE, HrisAccess::check('7|tok', '7'));
        Http::assertNothingSent();
    }
}
