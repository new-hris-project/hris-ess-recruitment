<?php

namespace App\Models;

class AssessmentDetailModel extends ParentModel
{
	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	public function __construct()
	{
		parent::__construct();
		// note: the table name is spelled "asessment" in the database
		$this->table = $this->talent_development . 'mst_asessment_detail';
	}
}
