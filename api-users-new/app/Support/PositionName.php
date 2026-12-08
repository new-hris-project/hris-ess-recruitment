<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

// Same rule as api-employee-self-service/app/Support/PositionName.php (keep in sync).

/**
 * The title shown for an employee: the alias of the structure node they hold today, else null so the
 * caller keeps the position name (mst_posisi). The alias only counts when the node is of the employee's
 * own position (d.id_trn_posisi = their trn_posisi id).
 */
class PositionName
{
    public static function aliasOf(string $nik, int $idTrnPosisi): ?string
    {
        $hr_mst = resolve('db_prefix') . resolve('db_hr_master');
        $hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');

        $alias = DB::selectOne("SELECT d.alias FROM {$hr_trn}trn_struktur_organisasi so
            JOIN {$hr_mst}mst_struktur_organisasi_detail d ON d.id = so.id_so_detail
            WHERE so.nik = ? AND d.id_trn_posisi = ?
            AND so.start_date <= CURDATE() AND (so.end_date IS NULL OR so.end_date > CURDATE())
            ORDER BY so.start_date DESC, so.id DESC LIMIT 1", [$nik, $idTrnPosisi])?->alias;

        return trim((string)$alias) !== '' ? trim($alias) : null;
    }
}
