<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnIDPActualModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_development . 'trn_idp_actual';
	}

	protected $keyType = 'string';
	public $incrementing = false;
	protected $fillable = ['idp_target_id', 'actual_date', 'actual_value', 'keterangan_actual', 'file_actual', 'created_by', 'updated_by', 'created_at', 'updated_at', 'last_ip_address'];


	// Add a deleting event listener to handle cascading deletes
	protected static function boot()
	{
		parent::boot();

		static::deleting(function ($idpActual) {
			$idpActual->idpActualFiles()->delete();
			$idpActual->idpActualReviews()->delete();
		});
	}

	public function created_nik(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'created_by', 'nik');
	}

	public function updated_nik(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'updated_by', 'nik');
	}

	public function idpTarget(): BelongsTo
	{
		return $this->belongsTo(TrnIDPTargetModel::class, 'idp_target_id', 'id');
	}

	public function idpActualFiles(): HasMany
	{
		return $this->hasMany(TrnIDPActualFileModel::class, 'idp_actual_id', 'id');
	}

	public function idpActualReviews(): HasMany
	{
		return $this->hasMany(TrnIDPActualReviewModel::class, 'idp_actual_id', 'id');
	}
}
