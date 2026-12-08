<?php

namespace App\Models;

class MstRole extends AccessModel
{
	protected $table = 'mst_role';
	protected $guarded = [];

	public function actions()
	{
		return $this->belongsToMany(MstAction::class, 'trn_role_action', 'role_id', 'action_id');
	}
}
