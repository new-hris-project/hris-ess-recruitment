<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnIDPModel extends ParentModel
{
	protected $keyType = 'string';
	public $incrementing = false;
	protected $fillable = ['nik_leader', 'nik_staff', 'created_by', 'updated_by', 'tgl_mulai', 'tgl_selesai', 'tipe_idp', 'keterangan_idp', 'file_idp', 'created_at', 'updated_at', 'cancel_reason', 'canceled_at', 'canceled_by', 'last_ip_address'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_development . 'trn_idp';
	}

	public function biodata_update(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'updated_by');
	}

	public function biodata_create(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'created_by');
	}

	public function leader(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'nik_leader', 'nik');
	}

	public function staff(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'nik_staff', 'nik');
	}

	public function idpTargets(): HasMany
	{
		return $this->hasMany(TrnIDPTargetModel::class, 'idp_id', 'id');
	}

	protected $casts = [
		'leader_job' => 'object',
		'staff_job' => 'object',
	];

	/**
	 * Adds `leader_job` and `staff_job` (JSON) to the same query: the job history of the leader/staff
	 * as of the date the IDP was registered (created_at). The job history is split over 4 riwayat tables,
	 * so per table the record whose tanggal_awal/tanggal_akhir covers that date is picked
	 * (falling back to the person's first record). Usage: Idp::withJobAtRegistration()->...
	 */
	public function scopeWithJobAtRegistration($query)
	{
		$query->addSelect('trn_idp.*');
		// full-api, option 2: filled after the query from the HRIS tables of the request (one SQL cannot join HRIS any more)
		$query->afterQuery(fn ($rows) => \App\Hris\JobAtDate::fill($rows, ['leader_job' => ['nik_leader', 'created_at'], 'staff_job' => ['nik_staff', 'created_at']]));

		return $query;
	}

	public static function job_at_registration_sql($nikColumn, $dateColumn = 'trn_idp.created_at')
	{
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$date = "DATE({$dateColumn})";

		$active = function ($table, $alias) use ($hr_trn, $nikColumn, $date) {
			return "LEFT JOIN {$hr_trn}{$table} {$alias} ON {$alias}.id = COALESCE(
                (SELECT x.id FROM {$hr_trn}{$table} x WHERE x.nik = {$nikColumn} AND x.tanggal_awal <= {$date}
                    AND (x.tanggal_akhir IS NULL OR x.tanggal_akhir = '0000-00-00' OR x.tanggal_akhir >= {$date})
                    ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1),
                (SELECT x.id FROM {$hr_trn}{$table} x WHERE x.nik = {$nikColumn} ORDER BY x.tanggal_awal, x.id LIMIT 1)
            )";
		};

		return "SELECT JSON_OBJECT(
                'nik', {$nikColumn},
                'nama', (SELECT b.nama FROM {$hr_mst}mst_biodata b WHERE b.nik = {$nikColumn} LIMIT 1),
                'nama_jabatan', mp.nama,
                'kode_lokasi', td.kode_lokasi,
                'nama_lokasi', lok.nama,
                'id_riwayat_posisi', rp.id,
                'id_riwayat_tingkat_jabatan', rtj.id,
                'kode_tingkat_jabatan', rtj.kode_tingkat_jabatan,
                'id_riwayat_tipe_karyawan', rtk.id,
                'kode_tipe_karyawan', rtk.kode_tipe_karyawan,
                'id_riwayat_detail_perusahaan', rdp.id,
                'id_detail_perusahaan', rdp.id_detail_perusahaan
            )
            FROM (SELECT 1) dummy
            " . $active('trn_riwayat_posisi', 'rp') . "
            LEFT JOIN {$hr_trn}trn_posisi tp ON tp.id = rp.id_posisi
            LEFT JOIN {$hr_mst}mst_posisi mp ON mp.kode = tp.kode_posisi
            LEFT JOIN {$hr_trn}trn_department td ON td.id = tp.id_trn_department
            LEFT JOIN {$hr_mst}mst_lokasi lok ON lok.kode = td.kode_lokasi
            " . $active('trn_riwayat_tingkat_jabatan', 'rtj') . "
            " . $active('trn_riwayat_tipe_karyawan', 'rtk') . "
            " . $active('trn_riwayat_detail_perusahaan', 'rdp');
	}
}
