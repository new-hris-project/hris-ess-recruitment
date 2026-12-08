<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnIDPActualFileModel extends ParentModel
{
	public $timestamps = false;
	protected $fillable = ['idp_actual_id', 'file_path'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_development . 'trn_idp_actual_file';
	}

	public function idpActual(): BelongsTo
	{
		return $this->belongsTo(TrnIDPActualModel::class, 'idp_actual_id', 'id');
	}
}
