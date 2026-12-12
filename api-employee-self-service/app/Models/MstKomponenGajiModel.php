<?php

namespace App\Models;

class MstKomponenGajiModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

    protected $primaryKey = 'kode';
    protected $keyType = 'string';
    public $incrementing = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_komponen_gaji";
    }
}
