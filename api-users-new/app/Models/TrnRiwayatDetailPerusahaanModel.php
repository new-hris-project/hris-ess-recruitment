<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnRiwayatDetailPerusahaanModel extends ParentModel
{
    protected $connection = "hr_transaksi_2026";

    public function __construct()
    {
        $this->table = $this->hr_trn . "trn_riwayat_detail_perusahaan";
    }

    public function detail_perusahaan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\DetailPerusahaanModel', 'id_detail_perusahaan', 'id');
    }
}
