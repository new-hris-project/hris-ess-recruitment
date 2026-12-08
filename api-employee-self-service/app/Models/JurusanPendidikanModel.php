<?php

namespace App\Models;

class JurusanPendidikanModel extends ParentModel
{
	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->hr_mst . 'mst_jurusan_pendidikan';
	}
}
