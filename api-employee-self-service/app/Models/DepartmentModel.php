<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DepartmentModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . "mst_department";
    }

    public function tipe_organisasi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TipeOrganisasiModel', 'kode_tipe_organisasi', 'kode');
    }
}
