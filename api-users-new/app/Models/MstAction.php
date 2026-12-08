<?php

namespace App\Models;

class MstAction extends AccessModel
{
	protected $table = 'mst_action';
	protected $guarded = [];

	public function feature()
	{
		return $this->belongsTo(MstFeature::class, 'feature_id');
	}

	/** application.module.feature.action, built from the four kode values (load feature.module.application first). */
	public function fullKey(): string
	{
		$feature = $this->feature;
		$module = $feature->module;
		return implode('.', [$module->application->kode, $module->kode, $feature->kode, $this->kode]);
	}
}
