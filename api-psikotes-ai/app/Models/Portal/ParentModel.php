<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;

/**
 * full-api (12-12-2026): the psikotes models the recruitment portal used to read in this database directly, moved here (one owner per
 * database). They keep the portal's names and rules; $psikotes is empty because the tables are in this API's own database.
 */
class ParentModel extends Model
{
	protected $psikotes = '';

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
	}
}
