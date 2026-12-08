<?php

namespace App\Models;

class PenggunaModel extends ParentModel
{
	protected $primaryKey = 'pengguna';
	protected $keyType = 'string';

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->hr_mst . 'mst_pengguna';
	}
}
