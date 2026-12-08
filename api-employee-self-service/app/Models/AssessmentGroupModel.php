<?php

namespace App\Models;

class AssessmentGroupModel extends ParentModel
{
	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->talent_development . 'mst_assessment_group';
	}
}
