<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnMedicalModel extends ParentModel
{
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';
    
     public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_medical';
    }

    /**
     * Waiting on the superior: not yet decided by the superior (HR comes after, so the HR stage is not here), or approved and the
     * employee asked to cancel it with no decision yet (also after HR approved it).
     */
    public function scopePendingSuperior(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereNull('rejected_superior_at')->whereNull('rejected_hrd_at')->whereNull('canceled_at')
            ->where(fn(\Illuminate\Database\Eloquent\Builder $stage) => $stage->whereNull('approved_superior_at')->orWhere(fn(\Illuminate\Database\Eloquent\Builder $cancel) => $cancel->cancelRequested()));
    }

    /** The employee asked to cancel an approved claim and nobody has decided yet. */
    public function scopeCancelRequested(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereNotNull('cancel_requested_at')->whereNull('cancel_approved_at')->whereNull('cancel_rejected_at');
    }

    public function detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnMedicalDetailModel', 'id_trn_medical', 'id');
    }

    public function image(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnMedicalImageModel', 'id_trn_medical', 'id');
    }

    public function medical_type(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\MedicalTypeModel', 'kode_medical_type', 'kode');
    }

    public function saldo_usage(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\SaldoMedicalUsageModel', 'id_trn_medical', 'id');
    }

    public function keluarga(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KeluargaModel', 'id_keluarga', 'id');
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }
}
