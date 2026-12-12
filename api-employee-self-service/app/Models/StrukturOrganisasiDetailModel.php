<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table mst_struktur_organisasi_detail in the hr_master database. Department / location come through trn_posisi. */
class StrukturOrganisasiDetailModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

    public $timestamps = false;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = $this->hr_mst . "mst_struktur_organisasi_detail";
    }

    public function trn_posisi(): BelongsTo
    {
        return $this->belongsTo(TrnPosisiModel::class, 'id_trn_posisi', 'id');
    }
}
