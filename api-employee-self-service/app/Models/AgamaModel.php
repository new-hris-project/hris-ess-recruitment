<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AgamaModel extends ParentModel
{
    protected $primaryKey = 'nik';
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
		$this->table = $this->hr_mst.'mst_agama';
    }
}
