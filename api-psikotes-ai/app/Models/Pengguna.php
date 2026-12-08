<?php

namespace App\Models;

class Pengguna extends ParentModel
{

    protected $primaryKey = 'pengguna';

    protected $keyType = 'string';

    /**
     * @var array
     * @property string $pengguna
     * @property string $nik
     * @property int $is_informance
     * @property int $is_bsc
     * @property int $is_ess
     * @property int $is_hris
     * @property int $is_hi
     * @property int $is_corpu_web
     * @property int $aktif
     * @property string $created_by
     * @property string $created_at
     * @property string $updated_by
     * @property string $updated_at
     */

     protected $hidden = [];

     public String $username_exists = 'NIK %s sudah terdaftar pada master pengguna';
     public String $username_exists_active = 'NIK %s sudah terdaftar untuk pengguna aktif pada master pengguna';
     public String $username_not_exists = 'NIK %s belum terdaftar pada master pengguna';
     public String $username_not_active = 'NIK %s belum aktif pada master pengguna';
     public String $username_ta_not_active = 'NIK %s belum aktif untuk aplikasi Talent Acquisition';
     public String $username_informance_mobile_not_active = 'NIK %s belum aktif untuk aplikasi Informance Mobile';
     public String $username_corpu_web_not_active = 'NIK %s belum aktif untuk aplikasi CorpU Web';
     public String $username_bsc_web_not_active = 'NIK %s belum aktif untuk aplikasi BSC Web';
     public String $username_bsc_fap_web_not_active = 'NIK %s belum aktif untuk aplikasi BSC FAP Web';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'mst_pengguna';
    }

	/**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\Biodata', 'nik', 'nik');
    }

}
