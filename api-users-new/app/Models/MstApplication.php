<?php

namespace App\Models;

class MstApplication extends AccessModel
{
	protected $table = 'mst_application';
	protected $guarded = [];

	public function modules()
	{
		return $this->hasMany(MstModule::class, 'application_id');
	}
}
