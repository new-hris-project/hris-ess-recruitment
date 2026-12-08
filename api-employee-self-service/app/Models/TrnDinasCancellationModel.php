<?php

// Keep in sync with api-hris/app/Models/TrnDinasCancellationModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnDinasCancellationModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    protected $casts = ['revision' => 'integer'];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_cancellation';
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(TrnDinasNewModel::class, 'id_dinas', 'id');
    }
}
