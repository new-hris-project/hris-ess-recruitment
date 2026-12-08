<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnTransportModel extends ParentModel
{
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';
    
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_transport';
    }

    public function arrival(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KotaModel', 'arrival_city', 'kode');
    }

    public function departure(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KotaModel', 'departure_city', 'kode');
    }
}
