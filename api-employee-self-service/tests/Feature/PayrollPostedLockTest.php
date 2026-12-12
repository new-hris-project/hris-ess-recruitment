<?php

namespace Tests\Feature;

use App\Models\TrnGajiFinalModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** full-api (12-12-2026): the attendance correction lock asks HRIS (payroll/periods); the webhook payslip.published drops the cache. */
class PayrollPostedLockTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'services.hris_api_v1.url' => 'http://hris.test/v1', 'services.hris_api_v1.key' => 'k',
            'services.hris_api_v1.webhook_secret' => 's-test']);
    }

    public function test_a_posted_payroll_locks_at_once_after_the_webhook(): void
    {
        $posted = false;
        Http::fake(['hris.test/*' => function () use (&$posted) {
            return Http::response(['data' => $posted ? [['period' => '2026-11']] : []]);
        }]);
        $this->assertFalse(TrnGajiFinalModel::sudahDipostingBulanIni('9900000001', '2026-11-20'));
        $posted = true;
        // full-api option 2 (12-12-2026): nothing cached, HRIS is asked every time, so it locks at once
        $this->assertTrue(TrnGajiFinalModel::sudahDipostingBulanIni('9900000001', '2026-11-20'));

        $body = json_encode(['id' => 'd-1', 'event' => 'payslip.published', 'data' => ['period' => '2026-11', 'type' => 'Regular', 'code' => 'P1']]);
        $this->call('POST', '/api/hris/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_HRIS_SIGNATURE' => 'sha256=' . hash_hmac('sha256', $body, 's-test')], $body)->assertOk();

        $this->assertTrue(TrnGajiFinalModel::sudahDipostingBulanIni('9900000001', '2026-11-20'));
        // another month keeps its cache
        $this->assertSame(0, (int) Cache::get('hris-posted-ver|2026-12', 0));
    }
}
