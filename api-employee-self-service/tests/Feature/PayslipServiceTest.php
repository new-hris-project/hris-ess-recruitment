<?php

namespace Tests\Feature;

use App\Services\PayslipService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/** The payslip comes from HRIS 3200 with the employee's own token; the salaries are not read from trn_gaji_final (the user, 08-12-2026). Made-up amounts. */
class PayslipServiceTest extends TestCase
{
    private const SLIP = ['periode' => '2026-11-15', 'tanggal_posting' => '2026-11-26', 'rapel' => 0, 'total_income' => 10300000, 'total_deduction' => 500000,
        'total_thp' => 9800000, 'income' => [['kode' => 'I01', 'nama' => 'Basic Salary', 'upah' => 10300000]], 'deduction' => [['kode' => 'D04', 'nama' => 'PPh-21', 'upah' => 500000]],
        'bank' => 'Bank Satu - Person ****4321'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.hris_ess.url' => 'http://127.0.0.1:3200/hris-ess']);
    }

    public function test_the_slip_comes_from_hris_with_the_token_of_the_employee(): void
    {
        Http::fake(['127.0.0.1:3200/hris-ess/payslip*' => Http::response(['success' => true, 'message' => 'OK', 'data' => self::SLIP])]);

        $this->assertSame(self::SLIP, (new PayslipService('12|token-of-E1'))->forMonth(2026, 11));

        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === 'http://127.0.0.1:3200/hris-ess/payslip?year=2026&month=11'
            && $r->hasHeader('Authorization', 'Bearer 12|token-of-E1'));
    }

    public function test_no_posted_slip_is_null(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'message' => 'No posted payslip for this month.', 'data' => null])]);

        $this->assertNull((new PayslipService('t'))->forMonth(2027, 1));
    }

    /** HRIS off, refusing or down is "not available", never an empty slip */
    public function test_hris_not_set_refusing_or_down_is_an_error(): void
    {
        config(['services.hris_ess.url' => '']);
        $this->assertThrows(fn () => (new PayslipService('t'))->forMonth(2026, 11), RuntimeException::class);

        config(['services.hris_ess.url' => 'http://127.0.0.1:3200/hris-ess']);
        $answers = [[404, ['success' => false, 'message' => 'Not found', 'data' => []]], [401, ['success' => false, 'message' => 'Token Invalid', 'data' => []]],
            [500, ['message' => 'Server Error']], null];
        $n = 0;
        Http::fake(function () use (&$n, $answers) {
            $a = $answers[$n++];
            if ($a === null) {
                throw new \Illuminate\Http\Client\ConnectionException('refused');
            }

            return Http::response($a[1], $a[0]);
        });
        foreach ($answers as $a) {
            $this->assertThrows(fn () => (new PayslipService('t'))->forMonth(2026, 11), RuntimeException::class);
        }
        $this->assertSame(4, $n);
    }
}
