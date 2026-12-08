<?php

namespace App\Models;

/**
 * Pemakaian saldo medical oleh satu klaim. Satu klaim bisa memakai lebih dari satu saldo (mis. Frame+Lens memakai saldo
 * Frame dan saldo Lens), jadi pemakaiannya dicatat per saldo agar bisa dikembalikan persis saat cancel / reject.
 */
class SaldoMedicalUsageModel extends ParentModel
{
    protected $casts = [
        'amount' => 'float',
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_saldo_medical_usage';
    }

    public function saldo(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\SaldoMedicalModel', 'id_saldo_medical', 'id');
    }

    public function trn_medical(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnMedicalModel', 'id_trn_medical', 'id');
    }
}
