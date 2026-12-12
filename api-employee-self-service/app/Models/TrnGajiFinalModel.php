<?php

namespace App\Models;

use Carbon\Carbon;

class TrnGajiFinalModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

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
        // full-api, option 2: asked from HRIS every time (GET /hris-api/v1/payroll/periods: runs Posted / Transferred / Paid with
        // a posted result of this employee), not from trn_gaji_final; nothing kept, so a payroll posted just now locks at once.
        // HRIS not reachable = an exception (the caller decides).
        $bulan = Carbon::parse($tanggal)->format('Y-m');

        return count(\App\Support\HrisApi::get('payroll/periods', ['employee_no' => $nik, 'from' => $bulan, 'to' => $bulan])['data'] ?? []) > 0;
    }
}
