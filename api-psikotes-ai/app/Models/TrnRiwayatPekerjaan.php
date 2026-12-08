<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrnRiwayatPekerjaan extends ParentModel
{
	public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn.'trn_riwayat_pekerjaan';
    }

	/**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\Biodata', 'nik', 'nik');
    }

	/**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function organisasi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\MstOrganisasi', 'kode_organisasi', 'kode_organisasi');
    }
}
