<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnIDPTargetModel extends ParentModel
{
	protected $keyType = 'string';
	public $incrementing = false;
	protected $fillable = ['idp_id', 'kode_kompetensi', 'kode_development', 'nik_pic', 'target', 'quantity', 'uom', 'due_date', 'keterangan_target', 'periode', 'allow_mentor', 'allow_mentee', 'allow_pic', 'created_by', 'updated_by', 'created_at', 'updated_at'];

	protected $casts = [
		'pic_job' => 'object',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_development . 'trn_idp_target';
	}

	public function idp(): BelongsTo
	{
		return $this->belongsTo(TrnIDPModel::class, 'idp_id', 'id');
	}

	public function idpActuals(): HasMany
	{
		return $this->hasMany(TrnIDPActualModel::class, 'idp_target_id', 'id');
	}

	public function kompetensi(): BelongsTo
	{
		return $this->belongsTo(KompetensiModel::class, 'kode_kompetensi', 'kode');
	}

	public function developmentType(): BelongsTo
	{
		return $this->belongsTo(DevelopmentTypeModel::class, 'kode_development', 'kode');
	}

	public function pic(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'nik_pic', 'nik');
	}

	/**
	 * Adds `pic_job` (JSON): the job history of this target's PIC as of the date the target was
	 * registered (trn_idp_target.created_at). Same logic as TrnIDPModel::scopeWithJobAtRegistration.
	 * Usage (eager load): 'idpTargets' => function ($query) { $query->withJobAtRegistration(); }
	 */
	public function scopeWithJobAtRegistration($query)
	{
		$query->addSelect('trn_idp_target.*');
		// full-api, option 2: filled after the query from the HRIS tables of the request (JobAtDate)
		$query->afterQuery(fn ($rows) => \App\Hris\JobAtDate::fill($rows, ['pic_job' => ['nik_pic', 'created_at']]));

		return $query;
	}
}
