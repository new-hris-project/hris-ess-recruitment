<?php

namespace App\Models;

class User extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->hr_access . 'users';
	}
}
