<?php

namespace App\Models;

class PenggunaModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

	protected $primaryKey = 'pengguna';
	protected $keyType = 'string';

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->hr_mst . 'mst_pengguna';
	}
}
