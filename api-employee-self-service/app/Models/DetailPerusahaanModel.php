<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetailPerusahaanModel extends ParentModel
{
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
