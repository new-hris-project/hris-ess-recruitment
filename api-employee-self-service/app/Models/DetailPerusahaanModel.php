<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetailPerusahaanModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->hr_mst . 'mst_detail_perusahaan';
	}

	public function shift(): BelongsTo
	{
		return $this->belongsTo(ShiftModel::class, 'kode_shift', 'shift_code');
	}

	public function lokasiPerusahaan(): BelongsTo
	{
		return $this->belongsTo(LokasiModel::class, 'kode_lokasi_perusahaan', 'kode');
	}
}
