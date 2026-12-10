<?php

namespace App\Models;

class TrnPenilaianModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		// No replacement table in the talent_development schema yet, so this still reads the old table
		$this->table = $this->talent_acquisition . 'talent_development_nilai';
	}

	private static ?bool $available = null;

	/**
	 * Whether the rating table can be read. It lives only in the old talent_acquisition database, which the new HRIS does not
	 * use (the user, 10-12-2026): without it a talent development has no rating, instead of the whole download failing.
	 */
	public static function available(): bool
	{
		if (self::$available === null) {
			$model = new self();
			try {
				$model->getConnection()->select('select 1 from ' . $model->getTable() . ' limit 0');
				self::$available = true;
			} catch (\Throwable) {
				self::$available = false;
			}
		}

		return self::$available;
	}
}
