<?php

// Keep in sync with api-hris/app/Models/SODetailModel.php (ESS: subset, only the table name)

namespace App\Models;

class SODetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'mst_struktur_organisasi_detail';
    }
}
