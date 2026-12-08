<?php

namespace App\Http\Requests;

/** /hubungan */
class MstHubunganRequest extends MasterDataRequest
{
	protected string $label = 'Hubungan';

	protected function table(): string
	{
		return 'mst_hubungan';
	}
}
