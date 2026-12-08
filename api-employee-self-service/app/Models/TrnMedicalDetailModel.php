<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnMedicalDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_medical_detail';
    }

    public function expense(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\MedicalExpenseModel', 'kode_expense', 'kode');
    }
}
