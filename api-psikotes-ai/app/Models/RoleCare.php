<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoleCare extends ParentModel
{

    protected $fillable = ['name'];


    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'roles_app_care';
    }

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

	public function permissions()
    {
        return $this->hasMany(PermissionCare::class);
    }
}
