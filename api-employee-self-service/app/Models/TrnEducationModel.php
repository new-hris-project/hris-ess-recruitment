<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnEducationModel extends ParentModel
{
	// full-api, option 2: read from the HRIS API v1 at the time of the request (app/Hris/HrisLive)
	use \App\Hris\ReadsHrisLive;

	protected $casts = [
		'id' => 'string',
	];

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->hr_trn . 'trn_pendidikan';
	}

	public function institusi(): BelongsTo
	{
		return $this->belongsTo(InstitusiPendidikanModel::class, 'kode_institusi', 'kode');
	}

	public function jurusan(): BelongsTo
	{
		return $this->belongsTo(JurusanPendidikanModel::class, 'kode_jurusan_pendidikan', 'kode');
	}
}
