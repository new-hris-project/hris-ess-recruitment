<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PermissionCare extends ParentModel
{

    protected $fillable = ['name','role_id'];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'permissions_app_care';
    }

    public function roles()
    {
        return $this->belongsToMany(RoleCare::class);
    }
}
