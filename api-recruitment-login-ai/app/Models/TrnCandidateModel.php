<?php

namespace App\Models;

/**
 * Table trn_candidate in the talent_recruitment database, read-only here. api-portal-recruitment owns it.
 */
class TrnCandidateModel extends ParentModel
{
	protected $primaryKey = 'kode';
	public $incrementing = false;
	protected $keyType = 'string';

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate';
	}

	/** What the candidate sees about themselves after logging in. */
	public function summary(): array
	{
		return [
			'kode' => $this->kode,
			'nama_depan' => $this->nama_depan,
			'nama_belakang' => $this->nama_belakang,
			'status_rekrutmen' => $this->status_rekrutmen,
		];
	}
}
