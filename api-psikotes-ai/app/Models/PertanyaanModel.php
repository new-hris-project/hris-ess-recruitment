<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PertanyaanModel extends Model
{
    use HasFactory;

    protected $table;

    protected $fillable = [
        'pertanyaan',
        'type',
        'created_at',
        'updated_at'
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = 'mst_pertanyaan';
    }
}
