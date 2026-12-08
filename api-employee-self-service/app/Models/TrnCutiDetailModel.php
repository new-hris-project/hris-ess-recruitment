<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnCutiDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_cuti_detail';
    }

    public function cuti(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnCutiModel', 'id_header', 'id');
    }

    public function activity(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\ActivityModel', 'kode_activity', 'kode');
    }
}
