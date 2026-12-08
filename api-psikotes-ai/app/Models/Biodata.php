<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Http\Controllers\BaseController as BaseController;
use Illuminate\Database\Eloquent\Model;

class Biodata extends ParentModel
{
	// protected $table = 'mst_biodata';
    protected $primaryKey = 'nik';

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'string';

    /**
     * @var array
     * @property string $nik
     * @property string $nama_lengkap
     * @property string $jekel
     * @property string $tgl_lahir
     * @property string $tgl_resign
     * @property string $tgl_bergabung
     * @property string $no_ktp
     * @property string $no_hp
     * @property string $email_pribadi
     * @property string $email_kantor
     * @property string $no_npwp
     * @property string $status_warga_negara
     * @property string $alamat_ktp
     * @property string $alamat_domisili
     * @property string $kode_agama
     * @property string $kode_status_pernikahan
     * @property string $kode_status_pajak
     * @property string $nik_superior_01
     * @property string $nik_superior_02
     * @property string $created_by
     * @property string $created_at
     * @property string $updated_by
     * @property string $updated_at
     */

     protected $hidden = [
        'tgl_lahir',
        'email_pribadi',
        'email_kantor',
    ];
    /**
     * The model's tokenable type.
     *
     * @var string
    */
    protected $tokenable_type = 'biodata';
    protected $base;

    public string $msg_exists = 'NIK %s sudah terdaftar pada master biodata';
    public string $msg_not_exists = 'NIK %s belum terdaftar pada master biodata';
    public string $msg_resign = 'NIK %s sudah resign sejak %s';
    public string $msg_empty_job = 'NIK %s tidak memiliki data pekerjaan yang aktif saat ini';
    public string $msg_success_get_user = 'Berhasil mendapatkan data pengguna';


	protected $hr_mst;
	protected $hr_trn;
    public function __construct()
    {
        parent::__construct();
        $this->base = new BaseController();
		$this->table = $this->hr_mst.'mst_biodata';
    }

	/**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function riwayatPekerjaan(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnRiwayatPekerjaan::class, 'nik', 'nik');
    }


	/**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function originalWorkPlace(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnOriginalWorkPlace::class, 'nik', 'nik');
    }

	/**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function pengguna(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\Pengguna');
    }

    public function getTglLahirAttribute($value)
    {
        if ($value !== null && $value !== '0000-00-00') {
            return $value;
        }

        return '';
    }

    public function getTglResignAttribute($value)
    {
        if ($value !== null && $value !== '0000-00-00') {
            return $value;
        }

        return '';
    }

    public function getTglBergabungAttribute($value)
    {
        if ($value !== null && $value !== '0000-00-00') {
            return $value;
        }

        return '';
    }
}
