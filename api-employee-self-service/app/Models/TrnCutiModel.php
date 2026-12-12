<?php

namespace App\Models;

use App\Models\Concerns\HasPendingSuperiorStage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnCutiModel extends ParentModel
{
	use HasPendingSuperiorStage;

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->ess_trn . 'trn_cuti';
	}

	/** Approved by the superior, has unpaid (potong_gaji) days, so it waits for the final approver. The approver itself is decided in PHP (LeaveSaldoService::potongGajiApprovers). */
	public function scopePendingFinal(Builder $query): Builder
	{
		return $query->whereNotNull('approved_at')->whereNull('approved_final_at')->whereNull('rejected_at')->whereNull('canceled_at')
			->whereHas('cuti_detail', fn(Builder $detail) => $detail->where('tipe', 'potong_gaji'));
	}

	public function cuti_detail(): HasMany
	{
		return $this->hasMany('App\Models\TrnCutiDetailModel', 'id_header', 'id');
	}

	public function cuti_image(): HasMany
	{
		return $this->hasMany('App\Models\TrnCutiImageModel', 'id_trn_cuti', 'id');
	}

	public function biodata(): BelongsTo
	{
		return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
	}

	public function rejecter(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'rejected_by', 'nik');
	}

	public function canceler(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'canceled_by', 'nik');
	}

	public function approver(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'approved_by', 'nik');
	}

	public function final_approver(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'approved_final_by', 'nik');
	}
}
