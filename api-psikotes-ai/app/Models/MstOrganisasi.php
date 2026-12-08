<?php

namespace App\Models;

class MstOrganisasi extends ParentModel
{
    protected $primaryKey = 'kode_organisasi';

    protected $keyType = 'string';


     protected $hidden = [];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'mst_organisasi';
    }

	public function jobHistory()
	{
		return $this->hasMany(TrnRiwayatPekerjaan::class, 'kode_organisasi', 'kode_organisasi');
	}

}
