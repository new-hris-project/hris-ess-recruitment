<?php

namespace App\Models;

/**
 * One cutoff date per month (payroll.trn_cutoff_period), e.g. 2026-11-15. Same table as api-hris.
 */
class TrnCutoffDateModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_cutoff_period";
    }
}
