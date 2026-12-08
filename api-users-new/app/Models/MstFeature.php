<?php

namespace App\Models;

class MstFeature extends AccessModel
{
	protected $table = 'mst_feature';
	protected $guarded = [];

	public function module()
	{
		return $this->belongsTo(MstModule::class, 'module_id');
	}

	public function actions()
	{
		return $this->hasMany(MstAction::class, 'feature_id');
	}
}
