<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnPsikotes extends Model
{
    use HasFactory;

    protected $table;

    protected $fillable = [
        'id_peserta',
        'id_soal',
        'created_at',
        'updated_at'
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = 'trn_psikotes';
    }

    public function soal(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\SoalModel', 'id', 'id_soal');
    }

    public function trn_psikotes_detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnPsikotesDetailModel', 'id', 'id_trn_psikotes');
    }
}