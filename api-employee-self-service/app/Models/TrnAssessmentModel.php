<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnAssessmentModel extends ParentModel
{
	protected $casts = [
		'id' => 'string',
		'year' => 'string'
	];

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->talent_development . 'trn_assessment';
	}

	public function details(): HasMany
	{
		return $this->hasMany(TrnAssessmentDetailModel::class, 'id_trn_assessment', 'id');
	}
}
