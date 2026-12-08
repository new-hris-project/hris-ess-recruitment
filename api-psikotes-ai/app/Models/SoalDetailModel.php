<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SoalDetailModel extends Model
{
    use HasFactory;

    protected $table;

    protected $fillable = [
        'id_soal',
        'id_opsi',
        'kunci_jawaban',
        'created_at',
        'updated_at'
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = 'mst_soal_detail';
    }

    public function opsi(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\OpsiModel', 'id', 'id_opsi');
    }
}
