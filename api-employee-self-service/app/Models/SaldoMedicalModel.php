<?php

namespace App\Models;

/**
 * Saldo medical per karyawan per periode, di-generate dari mst_medical_plafon (sesuai level karyawan saat generate).
 * Sisa saldo = amount - used. used bertambah saat klaim diajukan dan berkurang saat klaim di-cancel / di-reject.
 */
class SaldoMedicalModel extends ParentModel
{
    protected $casts = [
        'amount' => 'float',
        'plafon_proporsional' => 'float',
        'used' => 'float',
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_saldo_medical';
    }

    public function medical_type(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\MedicalTypeModel', 'kode_medical', 'kode');
    }

    public function usage(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\SaldoMedicalUsageModel', 'id_saldo_medical', 'id');
    }
}
