<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ActivityModel extends ParentModel
{
    protected $casts = [
        'id' => 'string',
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_mst.'mst_activity';
    }
}
