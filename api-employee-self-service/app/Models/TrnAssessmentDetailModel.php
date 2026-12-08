<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnAssessmentDetailModel extends ParentModel
{
	protected $casts = [
		'id' => 'string',
	];

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->talent_development . 'trn_assessment_detail';
	}

	public function group(): BelongsTo
	{
		return $this->belongsTo(AssessmentGroupModel::class, 'kode_assessment_group', 'kode');
	}

	public function detail(): BelongsTo
	{
		return $this->belongsTo(AssessmentDetailModel::class, 'kode_assessment_detail', 'kode');
	}
}
