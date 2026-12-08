<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnShiftModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . "trn_shift";
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

    public function shift(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\ShiftModel', 'kode_shift', 'kode');
    }
}
