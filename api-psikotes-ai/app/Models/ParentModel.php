<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParentModel extends Model
{

    protected $prefix;
    protected $hr_trn;
    protected $hr_mst;
    protected $corpu;
    protected $psikotes;
    // protected $informance;
    public function __construct()
    {
        parent::__construct();

        $prefix = resolve('db_prefix');
        $this->corpu = $prefix.resolve('db_talent_acquisition');
        $this->hr_trn = $prefix.resolve('db_hr_transaksi');
        $this->hr_mst = $prefix.resolve('db_hr_master');
        $this->psikotes = $prefix.resolve('db_connection');
        // $this->informance = $prefix.'informance.';
    }

}
