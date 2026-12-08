<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HotelModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_mst.'mst_hotel';
    }

    public function stars(): BelongsTo
    {
        return $this->belongsTo(MstHotelStarsModel::class, 'kode_hotel_stars', 'kode');
    }

    public function room_types(): HasMany
    {
        return $this->hasMany(MstHotelRoomTypeModel::class, 'kode_hotel', 'kode');
    }
}
