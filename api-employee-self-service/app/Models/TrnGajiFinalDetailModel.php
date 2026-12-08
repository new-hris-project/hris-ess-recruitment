<?php

namespace App\Models;

class TrnGajiFinalDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_gaji_final_detail";
    }
}
