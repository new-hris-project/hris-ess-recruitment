<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OpsiModel extends Model
{
    use HasFactory;

    protected $table;

    protected $fillable = [
        'jawaban',
        'type',
        'created_at',
        'updated_at'
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = 'mst_opsi';
    }
}
