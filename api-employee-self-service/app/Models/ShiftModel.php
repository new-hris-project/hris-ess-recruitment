<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ShiftModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_mst.'mst_shift';
    }

    public function shift_detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\ShiftDetailModel', 'kode_shift', 'kode');
    }
}
