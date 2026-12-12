<?php

namespace App\Models;

/**
 * One cutoff date per month (payroll.trn_cutoff_period), e.g. 2026-11-15. Same table as api-hris.
 */
class TrnCutoffDateModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_cutoff_period";
    }
}
