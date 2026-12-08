<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnRiwayatPosisiModel extends ParentModel
{
    protected $connection = "hr_transaksi_2026";

    public function __construct()
    {
        $this->table = $this->hr_trn . "trn_riwayat_posisi";
    }

    public function trn_posisi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnPosisiModel', 'id_posisi', 'id');
    }
}
