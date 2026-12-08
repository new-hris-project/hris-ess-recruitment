<?php

namespace Tests\Feature;

use Barryvdh\DomPDF\Facade\Pdf;
use Tests\TestCase;

/** The payslip PDF layout, drawn from fixed data: no database is touched. */
class PayslipPdfViewTest extends TestCase
{
    /** @return array<string, mixed> */
    private function data(): array
    {
        return [
            'payslip' => [
                'periode' => '2030-01-15',
                'tanggal_posting' => '2030-01-31',
                'rapel' => 0,
                'total_income' => 6550000,
                'total_deduction' => 300000,
                'total_thp' => 6250000,
                'income' => [
                    ['kode' => 'I01', 'nama' => 'Basic Salary', 'upah' => 4500000],
                    ['kode' => 'I02', 'nama' => 'Position Allowance', 'upah' => 500000],
                ],
                'deduction' => [
                    ['kode' => 'D04', 'nama' => 'PPh-21', 'upah' => 125000],
                ],
            ],
            'nik' => '1234567890',
            'periode' => 'January 2030',
            'paymentDate' => 'January 31, 2030',
            'name' => 'Marceline Anderson',
            'position' => 'Administrative Staff',
            'department' => 'Finance',
            'bank' => 'Arrowai Bank - Marceline Anderson ******7890',
            'rows' => 2,
        ];
    }

    public function test_view_shows_the_header_components_totals_and_footer(): void
    {
        $html = view('payslip.pdf', $this->data())->render();

        $this->assertStringContainsString('Marceline Anderson', $html);
        $this->assertStringContainsString('Basic Salary', $html);
        $this->assertStringContainsString('4.500.000', $html);
        $this->assertStringContainsString('PPh-21', $html);
        $this->assertStringContainsString('6.550.000', $html);
        $this->assertStringContainsString('6.250.000', $html);
        $this->assertStringContainsString('******7890', $html);
        $this->assertStringContainsString('January 31, 2030', $html);
    }

    public function test_dompdf_turns_the_view_into_a_pdf_file(): void
    {
        $pdf = Pdf::loadView('payslip.pdf', $this->data())->setPaper('a4')->output();

        $this->assertStringStartsWith('%PDF', $pdf);
    }
}
