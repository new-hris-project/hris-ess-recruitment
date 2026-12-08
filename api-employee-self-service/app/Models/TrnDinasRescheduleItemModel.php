<?php

// Keep in sync with api-hris/app/Models/TrnDinasRescheduleItemModel.php

namespace App\Models;

class TrnDinasRescheduleItemModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    protected $casts = ['original_values' => 'array', 'issued_values' => 'array'];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_reschedule_item';
    }
}
