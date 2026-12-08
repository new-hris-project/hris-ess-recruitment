<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnPosisiModel extends ParentModel
{
    protected $connection = "hr_transaksi_2026";

    public function __construct()
    {
        $this->table = $this->hr_trn . "trn_posisi";
    }

    public function posisi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\PosisiModel', 'kode_posisi', 'kode');
    }

    public function trn_department(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnDepartmentModel', 'id_trn_department', 'id');
    }
}
