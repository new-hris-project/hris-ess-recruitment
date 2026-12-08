<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrnOriginalWorkPlace extends ParentModel
{
	public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn.'trn_original_work_place';
    }

	/**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\Biodata', 'nik', 'nik');
    }

}
