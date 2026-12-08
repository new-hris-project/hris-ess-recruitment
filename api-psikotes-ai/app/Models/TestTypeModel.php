<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TestTypeModel extends Model
{
    use HasFactory;

    protected $table;

    protected $fillable = [
        'duration'
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = 'mst_test_type';
    }

    public function soal(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\SoalModel', 'kode_test', 'kode_test');
    }
}
