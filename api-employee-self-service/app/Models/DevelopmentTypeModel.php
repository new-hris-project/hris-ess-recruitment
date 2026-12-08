<?php

namespace App\Models;

class DevelopmentTypeModel extends ParentModel
{
	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_development . 'mst_development_type';
	}
}
