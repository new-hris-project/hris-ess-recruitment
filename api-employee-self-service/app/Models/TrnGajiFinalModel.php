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
        $periode_awal = Carbon::parse($tanggal)->firstOfMonth()->format('Y-m-d');
        $periode_akhir = Carbon::parse($tanggal)->lastOfMonth()->format('Y-m-d');

        return self::where('nik', $nik)->whereBetween('tanggal_periode', [$periode_awal, $periode_akhir])
            ->whereNotNull('tanggal_posting')->exists();
    }
}
