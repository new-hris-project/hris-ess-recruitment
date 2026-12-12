<?php

namespace App\Services;

use App\Support\PositionName;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The payslip of PayslipService as a PDF. The numbers and component names come from PayslipService::forMonth,
 * this class only adds the header (name, position, department) and the footer (bank, payment date) and draws it.
 *
 * - Position and department are those HRIS gives with the payslip (the position of the posted slip, the user 10-12-2026);
 *   without them, the title PositionName gives for the employee today and the department of their current old position.
 * - Bank is the one HRIS gives with the payslip (the active account, last 4 digits only), else the newest active row of
 *   trn_bank_karyawan, masked to its last 4 digits.
 * - Payment date is the date the slip was posted (tanggal_posting).
 * - Labels are fixed English text in resources/views/payslip/pdf.blade.php.
 */
class PayslipPdfService
{
    /**
     * @param  string  $token  the ESS token of the employee: HRIS gives only the payslip of its NIK
     * @return ?string the PDF file content, or null when PayslipService finds no posted slip
     * @throws \RuntimeException when HRIS cannot give the payslip
     */
    public function render(string $nik, string $token, int $year, int $month): ?string
    {
        $payslip = (new PayslipService($token))->forMonth($year, $month);
        if ($payslip === null) {
            return null;
        }

        $hrMst = resolve('db_prefix') . resolve('db_hr_master');
        $hrTrn = resolve('db_prefix') . resolve('db_hr_transaksi');

        $view = [
            'payslip' => $payslip,
            'nik' => $nik,
            'periode' => Carbon::parse((string) $payslip['periode'])->format('F Y'),
            'paymentDate' => Carbon::parse((string) $payslip['tanggal_posting'])->format('F j, Y'),
            'name' => $this->employeeName($hrMst, $nik),
            'position' => $this->given($payslip, 'jabatan') ?? PositionName::forNiks([$nik])[$nik] ?? '-',
            'department' => $this->given($payslip, 'department') ?? $this->department($hrMst, $hrTrn, $nik),
            // HRIS gives the active account masked (bank); the old table only when HRIS does not
            // full-api, option 2: HRIS gives the bank with the payslip; the old bank table is not in HRIS API v1
            'bank' => (string) ($payslip['bank'] ?? '-'),
            'rows' => max(count($payslip['income']), count($payslip['deduction'])),
        ];

        return Pdf::loadView('payslip.pdf', $view)->setPaper('a4')->output();
    }

    /** a text HRIS gives with the payslip, or null when it is missing or empty */
    private function given(array $payslip, string $key): ?string
    {
        $value = trim((string) ($payslip[$key] ?? ''));

        return $value === '' ? null : $value;
    }

    private function employeeName(string $hrMst, string $nik): string
    {
        /** @var ?object $row */
        $row = DB::connection(\App\Hris\HrisLive::DB)->selectOne("SELECT nama FROM {$hrMst}mst_biodata WHERE nik = ? LIMIT 1", [$nik]);

        return $row === null ? '-' : (string) $row->nama;
    }

    private function department(string $hrMst, string $hrTrn, string $nik): string
    {
        /** @var ?object $row */
        $row = DB::connection(\App\Hris\HrisLive::DB)->selectOne(
            "SELECT d.nama
            FROM {$hrTrn}trn_riwayat_posisi rp
            JOIN {$hrTrn}trn_posisi tp ON tp.id = rp.id_posisi
            JOIN {$hrTrn}trn_department td ON td.id = tp.id_trn_department
            JOIN {$hrMst}mst_department d ON d.kode = td.kode_department
            WHERE rp.nik = ?
            AND (rp.tanggal_akhir IS NULL OR rp.tanggal_akhir = '0000-00-00' OR rp.tanggal_akhir >= NOW())
            ORDER BY rp.tanggal_awal DESC, rp.id DESC LIMIT 1",
            [$nik]
        );

        return $row === null ? '-' : (string) $row->nama;
    }
}
