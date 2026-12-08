<?php

namespace App\Models;

class MstLokasi extends ParentModel
{
    protected $primaryKey = 'kode_lokasi';

    protected $keyType = 'string';


     protected $hidden = [];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'mst_lokasi';
    }

}
