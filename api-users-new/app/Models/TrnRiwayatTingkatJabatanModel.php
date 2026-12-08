<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnRiwayatTingkatJabatanModel extends ParentModel
{
    protected $connection = "hr_transaksi_2026";

    public function __construct()
    {
        $this->table = $this->hr_trn . "trn_riwayat_tingkat_jabatan";
    }

    public function tingkat_jabatan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TingkatJabatanModel', 'kode_tingkat_jabatan', 'kode');
    }
}
