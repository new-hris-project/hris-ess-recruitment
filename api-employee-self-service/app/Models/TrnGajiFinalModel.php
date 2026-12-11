<?php

namespace App\Models;

use Carbon\Carbon;

class TrnGajiFinalModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_gaji_final";
    }

    /**
     * True when the employee has a posted salary in the month of $tanggal only.
     * Same rule as TrnGajiFinalModel::sudahDipostingBulanIni in api-hris; later months do not count.
     */
    public static function sudahDipostingBulanIni(string $nik, string $tanggal): bool
    {
        // full-api: from HRIS (GET /hris-api/v1/payroll/periods: runs Posted / Transferred / Paid with a posted result of this
        // employee), not from trn_gaji_final; cached 5 minutes. HRIS not reachable = an exception (the caller decides).
        // The HRIS webhook payslip.published raises the month's version (postedVersionUp), so a payroll posted just now locks at once.
        $bulan = Carbon::parse($tanggal)->format('Y-m');
        $versi = (int) \Illuminate\Support\Facades\Cache::get('hris-posted-ver|' . $bulan, 0);

        return \Illuminate\Support\Facades\Cache::remember('hris-posted|' . $versi . '|' . $nik . '|' . $bulan, 300,
            fn () => count(\App\Support\HrisApi::get('payroll/periods', ['employee_no' => $nik, 'from' => $bulan, 'to' => $bulan])['data'] ?? []) > 0);
    }

    /** HRIS posted (or paid) a payroll of the month $bulan (Y-m): the cached answers of that month are not used any more. */
    public static function postedVersionUp(string $bulan): void
    {
        $key = 'hris-posted-ver|' . $bulan;
        \Illuminate\Support\Facades\Cache::add($key, 0, now()->addDays(400));
        \Illuminate\Support\Facades\Cache::increment($key);
    }
}
