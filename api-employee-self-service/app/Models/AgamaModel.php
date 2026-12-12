<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AgamaModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

    protected $primaryKey = 'nik';
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
		$this->table = $this->hr_mst.'mst_agama';
    }
}
