<?php

namespace App\Models;

use App\Http\Controllers\BaseController;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class BiodataModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

	protected $primaryKey = 'nik';
	protected $keyType = 'string';

	public function __construct()
	{
		parent::__construct();
		$this->base = new BaseController();
		$this->table = $this->hr_mst . 'mst_biodata';
	}

	public function riwayat_detail_perusahaan(): HasOne
	{
		return $this->hasOne(TrnRiwayatDetailPerusahaanModel::class, 'nik', 'nik')->latestOfMany();
	}

	public function riwayat_posisi(): HasOne
	{
		return $this->hasOne('App\Models\TrnRiwayatPosisiModel', 'nik', 'nik')->latestOfMany();
	}

	public function riwayat_tingkat_jabatan(): HasOne
	{
		return $this->hasOne('App\Models\TrnRiwayatTingkatJabatanModel', 'nik', 'nik')->latestOfMany();
	}

	public function riwayat_tipe_karyawan(): HasOne
	{
		return $this->hasOne('App\Models\TrnRiwayatTipeKaryawanModel', 'nik', 'nik')->latestOfMany();
	}

	public function trn_shift(): HasOne
	{
		return $this->hasOne('App\Models\TrnShiftModel', 'nik', 'nik');
	}

	public function status_nikah(): BelongsTo
	{
		return $this->belongsTo('App\Models\StatusPernikahanModel', 'kode_status_pernikahan', 'kode');
	}

	public function trn_activity(): HasMany
	{
		return $this->hasMany('App\Models\TrnActivityModel', 'nik', 'nik');
	}

	public function assessments(): HasMany
	{
		return $this->hasMany('App\Models\TrnAssessmentModel', 'nik', 'nik')->orderBy('year', 'desc');
	}

	/**
	 * Ported from informance's Biodata::getDataByNiks. hr_master_2026 renamed the columns
	 * (nama_lengkap -> nama, jekel -> jenis_kelamin, tgl_* -> tanggal_*); the output aliases stay the same.
	 */
	public function getDataByNiks($niks = false)
	{
		$builder = DB::table($this->table)
			->select(
				'nik',
				'nama',
				'email_pribadi',
				'email_kantor',
				'jenis_kelamin',
				DB::raw("IF(tanggal_lahir IS NULL OR tanggal_lahir = '0000-00-00', '', tanggal_lahir) as tgl_lahir"),
				DB::raw("IF(tanggal_resign IS NULL OR tanggal_resign = '0000-00-00', '', tanggal_resign) as tgl_resign"),
				DB::raw("IF(tanggal_bergabung IS NULL OR tanggal_bergabung = '0000-00-00', '', tanggal_bergabung) as tgl_bergabung"),
			);
		if (is_array($niks)) $builder->whereIn('nik', $niks);
		$data = $builder->get();
		return $data;
	}
}
