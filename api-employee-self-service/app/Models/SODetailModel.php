<?php

// Keep in sync with api-hris/app/Models/SODetailModel.php (ESS: subset, only the table name)

namespace App\Models;

class SODetailModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'mst_struktur_organisasi_detail';
    }
}
