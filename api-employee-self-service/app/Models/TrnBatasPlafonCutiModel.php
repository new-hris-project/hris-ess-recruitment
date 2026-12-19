<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnBatasPlafonCutiModel extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->ess_trn . 'trn_batas_plafon_cuti';
	}

	/**
	 * Regulasi untuk karyawan perusahaan [company]: baris perusahaan itu lebih dulu (menimpa), lalu baris grup bisnisnya [group]
	 * (kode_perusahaan kosong, A5-53); masing-masing yang paling baru dibuat lebih dulu. Sama dengan HRIS (generate_cuti).
	 */
	public function scopeForCompany($query, string $company, ?string $group)
	{
		return $query->where(function ($q) use ($company, $group) {
			$q->where('kode_perusahaan', $company);
			if ((string)$group !== '') {
				$q->orWhere(fn($g) => $g->where('kode_perusahaan', '')->where('kode_grup_bisnis', $group));
			}
		})->orderByRaw("CASE WHEN kode_perusahaan = '' THEN 1 ELSE 0 END");
	}

	public function detail(): HasMany
	{
		return $this->hasMany(TrnBatasPlafonCutiDetailModel::class, 'id_batas_plafon_cuti', 'id');
	}
}
