<?php

namespace App\Models;

class MstTingkatJabatan extends ParentModel
{
    protected $primaryKey = 'kode_tingkat_jabatan';

    protected $keyType = 'string';


     protected $hidden = [];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'mst_tingkat_jabatan';
    }

}
