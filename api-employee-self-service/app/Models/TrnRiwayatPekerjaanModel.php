<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnRiwayatPekerjaanModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

    public function __construct()
    {
        parent::__construct();
		$this->table = $this->hr_trn.'trn_riwayat_pekerjaan';
    }

    public function detail_perusahaan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\DetailPerusahaanModel', 'kode_perusahaan', 'kode_perusahaan');
    }

    public function tingkat_jabatan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TingkatJabatanModel', 'kode_tingkat_jabatan', 'kode_tingkat_jabatan');
    }

    public function jabatan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\JabatanModel', 'kode_jabatan', 'kode_jabatan');
    }

    public function organisasi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\OrganisasiModel', 'kode_organisasi', 'kode_organisasi');
    }

    public function lokasi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\LokasiModel', 'kode_lokasi', 'kode_lokasi');
    }

    public function perusahaan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\PerusahaanModel', 'kode_perusahaan', 'kode_perusahaan');
    }
}
