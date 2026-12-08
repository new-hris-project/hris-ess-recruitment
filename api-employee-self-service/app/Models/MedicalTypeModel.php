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
