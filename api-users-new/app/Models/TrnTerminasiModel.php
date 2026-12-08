<?php

namespace App\Models;

class TrnTerminasiModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn . 'trn_terminasi';
    }
}
