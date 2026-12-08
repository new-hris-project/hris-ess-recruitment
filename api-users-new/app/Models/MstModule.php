<?php

namespace App\Models;

class MstModule extends AccessModel
{
	protected $table = 'mst_module';
	protected $guarded = [];

	public function application()
	{
		return $this->belongsTo(MstApplication::class, 'application_id');
	}

	public function features()
	{
		return $this->hasMany(MstFeature::class, 'module_id');
	}
}
