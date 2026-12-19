<?php

namespace App\Models;

/** Perpanjangan masa berlaku satu periode cuti (A5-52); deleted_at terisi = dibatalkan, exp_date periode sudah dikembalikan. */
class TrnPlafonCutiExtensionModel extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->ess_trn . 'trn_plafon_cuti_extension';
	}
}
