<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MedicalTypeModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_mst.'mst_medical_type';
    }

    /** The diagnosis is asked only for outpatient (RJ) and inpatient (RI) claims (UAT 16-12-2026). Same rule in hris-backend. */
    public function needs_diagnosis(): bool
    {
        return in_array(strtoupper(trim((string) $this->kode_format)), ['RJ', 'RI'], true);
    }

    public function plafon(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\MedicalPlafonModel', 'kode_medical', 'kode');
    }

    public function trn_medical(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnMedicalModel', 'kode_medical_type', 'kode');
    }

    public function trn_plafon(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnPlafonMedicalModel', 'kode_medical', 'kode');
    }
}
