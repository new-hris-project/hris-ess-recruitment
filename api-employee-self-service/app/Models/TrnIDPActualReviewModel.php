<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnIDPActualReviewModel extends ParentModel
{
	protected $fillable = ['id', 'idp_actual_id', 'people_comment', 'review', 'last_ip_address', 'created_by', 'created_at', 'updated_by', 'updated_at'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_development . 'trn_idp_actual_review';
	}

	public function idpActual(): BelongsTo
	{
		return $this->belongsTo(TrnIDPActualModel::class, 'idp_actual_id', 'id');
	}

	public function created_nik(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'created_by', 'nik');
	}

	public function updated_nik(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'updated_by', 'nik');
	}
}
