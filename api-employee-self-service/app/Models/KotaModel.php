<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KotaModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->hr_mst.'mst_kota';
    }
}
