<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParentModel extends Model
{

    protected $prefix;
    protected $corpu;
    // protected $informance;
    public function __construct()
    {
        parent::__construct();

        $prefix = resolve('db_prefix');
        $this->corpu = $prefix.resolve('db_talent_acquisition');
        // $this->informance = $prefix.'informance.';
    }

}
