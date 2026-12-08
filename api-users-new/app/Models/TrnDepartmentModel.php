<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnDepartmentModel extends ParentModel
{
    protected $connection = "hr_transaksi_2026";

    public function __construct()
    {
        $this->table = $this->hr_trn . "trn_department";
    }

    public function lokasi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\LokasiModel', 'kode_lokasi', 'kode');
    }

    public function department(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\DepartmentModel', 'kode_department', 'kode');
    }
}
