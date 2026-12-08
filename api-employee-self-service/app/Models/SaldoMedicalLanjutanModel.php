<?php

namespace App\Models;

/**
 * Rantai saldo yang ditutup re-generate (PCN / perubahan keluarga) di api-hris: id_saldo_lama diganti id_saldo_baru.
 * Sama dengan App\Models\SaldoMedicalLanjutanModel di api-hris.
 */
class SaldoMedicalLanjutanModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_saldo_medical_lanjutan';
    }

    /** Semua id saldo pengganti [ids] sampai ujung rantai, tanpa [ids] itu sendiri. */
    public static function turunan($ids): array
    {
        $hasil = array_fill_keys(array_map('intval', (array)$ids), true);
        $level = array_keys($hasil);

        while (!empty($level)) {
            $berikut = self::whereIn('id_saldo_lama', $level)->where('id_saldo_baru', '!=', 0)
                ->whereColumn('id_saldo_baru', '!=', 'id_saldo_lama')->pluck('id_saldo_baru')->all();

            $level = [];
            foreach ($berikut as $id) {
                if (!isset($hasil[(int)$id])) {
                    $hasil[(int)$id] = true;
                    $level[] = (int)$id;
                }
            }
        }

        return array_values(array_diff(array_keys($hasil), array_map('intval', (array)$ids)));
    }
}
