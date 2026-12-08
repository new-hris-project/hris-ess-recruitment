<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SoalModel extends Model
{
    use HasFactory;

    protected $table;

    protected $fillable = [
        'kode_test',
        'id_pertanyaan',
        'created_at',
        'updated_at'
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = 'mst_soal';
    }

    public function pertanyaan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\PertanyaanModel', 'id', 'id_pertanyaan');
    }

    public function soal_detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\SoalDetailModel', 'id_soal', 'id');
    }
    
}
