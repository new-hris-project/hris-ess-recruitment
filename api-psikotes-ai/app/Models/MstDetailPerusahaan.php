<?php

namespace App\Models;

class MstDetailPerusahaan extends ParentModel
{
    protected $primaryKey = 'id';

     protected $hidden = [];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'mst_detail_perusahaan';
    }

}
