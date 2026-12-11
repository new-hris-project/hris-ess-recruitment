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
        $bulan = Carbon::parse($tanggal)->format('Y-m');

        return \Illuminate\Support\Facades\Cache::remember('hris-posted|' . $nik . '|' . $bulan, 300,
            fn () => count(\App\Support\HrisApi::get('payroll/periods', ['employee_no' => $nik, 'from' => $bulan, 'to' => $bulan])['data'] ?? []) > 0);
    }
}
