<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class User extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->hr_access . 'users';
	}

	public function pengguna(): BelongsTo
	{
		return $this->belongsTo(PenggunaModel::class, 'username', 'pengguna');
	}
}
