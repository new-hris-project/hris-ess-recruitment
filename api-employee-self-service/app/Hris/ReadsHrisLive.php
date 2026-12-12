<?php

namespace App\Hris;

/**
 * full-api, option 2: a model of an old HRIS table (mst_biodata, mst_lokasi, trn_keluarga, ...) reads the HRIS API v1 at the
 * time of the request through the connection "hrisv1" (HrisLive), never a copy and never the HRIS database.
 */
trait ReadsHrisLive
{
	public function getConnectionName()
	{
		return HrisLive::DB;
	}

	/** a related ESS model without its own connection stays on the default (ESS) connection, not on hrisv1 */
	protected function newRelatedInstance($class)
	{
		return tap(new $class, function ($instance) {
			if (!$instance->getConnectionName()) {
				$instance->setConnection(config('database.default'));
			}
		});
	}

	protected function newBaseQueryBuilder()
	{
		$c = $this->getConnection();

		return new HrisLiveQuery($c, $c->getQueryGrammar(), $c->getPostProcessor());
	}
}
