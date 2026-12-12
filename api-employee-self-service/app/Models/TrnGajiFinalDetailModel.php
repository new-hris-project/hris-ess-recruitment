<?php

namespace App\Models;

class TrnGajiFinalDetailModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_gaji_final_detail";
    }
}
