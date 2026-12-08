<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Salary slip of the logged-in employee for one month, from HRIS 3200 (GET {HRIS_ESS_URL}/payslip, the user 08-12-2026).
 * The salaries stay encrypted in HRIS and are no longer copied to trn_gaji_final; HRIS checks the ESS token itself and
 * gives only the own payslip of its NIK, with the rules this class used before on trn_gaji_final:
 *
 * - When the requested month has no posted slip, the month before it is used (once).
 * - Only take-home-pay components are listed; a component code is shown once (rows with the same code added together).
 * - Rows of earlier slips are added when the employee joined after the cutoff date of the month before.
 * - The totals are the ones of the requested slip itself.
 *
 * The answer keeps the old shape (periode, tanggal_posting, rapel, total_income, total_deduction, total_thp, income,
 * deduction) and adds bank: the active account with only its last 4 digits.
 */
class PayslipService
{
    public function __construct(private string $token)
    {
    }

    /**
     * @return ?array<string, mixed> null when the employee has no posted slip in that month or the month before
     * @throws RuntimeException when HRIS is not set, cannot be reached or refuses (the caller answers "not available")
     */
    public function forMonth(int $year, int $month): ?array
    {
        $url = rtrim((string) config('services.hris_ess.url'), '/');
        if ($url === '') {
            Log::error('Payslip: HRIS_ESS_URL is not set.');
            throw new RuntimeException('HRIS_ESS_URL is not set.');
        }

        try {
            $response = Http::withToken($this->token)->withHeaders(['User-Agent' => 'api-employee-self-service'])->acceptJson()->timeout(30)
                ->get("$url/payslip", ['year' => $year, 'month' => $month]);
        } catch (Throwable $e) {
            Log::error('Payslip: HRIS unreachable: ' . $e::class);
            throw new RuntimeException('HRIS unreachable.');
        }

        $data = $response->json('data');
        if ($response->successful() && $response->json('success') === true && $data === null) {
            return null;
        }
        if (! $response->successful() || ! is_array($data)) {
            Log::error('Payslip: HRIS answered ' . $response->status());
            throw new RuntimeException('HRIS answered ' . $response->status());
        }

        return $data;
    }
}
