<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BiodataModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = 'mst_biodata';
    }

    public function riwayat_detail_perusahaan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatDetailPerusahaanModel', 'nik', 'nik')->latestOfMany();
    }

    public function riwayat_posisi(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatPosisiModel', 'nik', 'nik')->latestOfMany();
    }

//    public function riwayat_jabatan(): \Illuminate\Database\Eloquent\Relations\HasOne
//    {
//        return $this->hasOne('App\Models\TrnRiwayatJabatanModel', 'nik', 'nik')->latestOfMany();
//    }

    public function riwayat_tingkat_jabatan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatTingkatJabatanModel', 'nik', 'nik')->latestOfMany();
    }
}
