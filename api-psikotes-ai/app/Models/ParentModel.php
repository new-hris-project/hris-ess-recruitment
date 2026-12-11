<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParentModel extends Model
{

    protected $prefix;
    protected $hr_access;
    protected $corpu;
    protected $psikotes;
    // protected $informance;
    public function __construct()
    {
        parent::__construct();

        $prefix = resolve('db_prefix');
        $this->corpu = $prefix.resolve('db_talent_acquisition');
        $this->hr_access = $prefix . resolve('db_access');
        $this->psikotes = $prefix.resolve('db_connection');
        // $this->informance = $prefix.'informance.';
    }

}
