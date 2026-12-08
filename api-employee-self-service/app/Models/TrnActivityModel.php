<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnActivityModel extends ParentModel
{
	protected $fillable = ['time_out'];

    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_activity';
    }

    public function activity(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\ActivityModel', 'kode_activity', 'kode');
    }
}
