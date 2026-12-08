<?php

namespace App\Models;

/** Expense yang ditanggung satu baris template, dengan batas opsional (max_amount + tipe_cap per_claim / per_day). */
class TemplateMedicalExpenseModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_mst.'mst_template_medical_expense';
    }
}
