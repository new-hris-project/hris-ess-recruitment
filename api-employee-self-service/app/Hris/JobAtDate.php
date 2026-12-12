<?php

namespace App\Hris;

use App\Models\TrnIDPModel;
use Illuminate\Support\Facades\DB;

/**
 * full-api, option 2: the job of a person on a date (leader_job / staff_job / pic_job of IDP and Talent Development),
 * same SQL as TrnIDPModel::job_at_registration_sql but run on the HRIS tables of the request (HrisLive) after the ESS
 * query, because one SQL can no longer join ESS rows with HRIS rows.
 */
class JobAtDate
{
	/** @param array<string, array{0: string, 1: string}> $map attribute => [NIK attribute, date attribute] */
	public static function fill($models, array $map): mixed
	{
		$niks = [];
		foreach ($models as $m) {
			foreach ($map as [$nikAttr]) {
				if (($n = (string) ($m->getAttributes()[$nikAttr] ?? '')) !== '') {
					$niks[$n] = true;
				}
			}
		}
		if ($niks === []) {
			return $models;
		}
		$live = app(HrisLive::class);
		$sql = TrnIDPModel::job_at_registration_sql(':nik', ':d');
		$seen = [];
		$live->within(array_keys($niks), function () use ($models, $map, $sql, &$seen) {
			foreach ($models as $m) {
				$extra = [];
				foreach ($map as $attr => [$nikAttr, $dateAttr]) {
					$nik = (string) ($m->getAttributes()[$nikAttr] ?? '');
					$date = (string) ($m->getAttributes()[$dateAttr] ?? '');
					$key = $nik . '|' . $date;
					if (!array_key_exists($key, $seen)) {
						$row = $nik === '' ? null : (array) DB::connection(HrisLive::DB)->selectOne($sql, ['nik' => $nik, 'd' => $date]);
						$seen[$key] = $row ? reset($row) : null;
					}
					$extra[$attr] = $seen[$key];
				}
				$m->setRawAttributes(array_merge($m->getAttributes(), $extra), true);
			}
		});

		return $models;
	}
}
