<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TingkatJabatanModel extends ParentModel
{
    protected $connection = "hr_master_2026";

    public function __construct()
    {
        $this->table = $this->hr_mst . "mst_tingkat_jabatan";
    }
}
