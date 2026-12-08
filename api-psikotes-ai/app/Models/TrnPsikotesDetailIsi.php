<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnPsikotesDetailIsi extends Model
{
    use HasFactory;

    protected $table;

    protected $fillable = [
        'id_trn_psikotes',
        'id_soal_detail',
        'created_at',
        'updated_at'
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = 'trn_psikotes_detail_isi';
    }
}
