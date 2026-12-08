<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DepartmentModel extends ParentModel
{
    protected $connection = "hr_master_2026";

    public function __construct()
    {
        $this->table = $this->hr_mst . "mst_department";
    }

    public function tipe_organisasi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TipeOrganisasiModel', 'kode_tipe_organisasi', 'kode');
    }
}
