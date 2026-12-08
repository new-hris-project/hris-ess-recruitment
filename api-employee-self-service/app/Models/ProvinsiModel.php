<?php

namespace App\Models;

class ProvinsiModel extends ParentModel
{
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . 'mst_provinsi';
    }
}
