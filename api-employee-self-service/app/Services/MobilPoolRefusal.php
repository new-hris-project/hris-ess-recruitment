<?php

namespace App\Services;

use RuntimeException;

/** A Mobil Pool request refused with a message for the app (code = HTTP status, 422 when not given). */
class MobilPoolRefusal extends RuntimeException
{
	public function __construct(string $message, int $code = 422)
	{
		parent::__construct($message, $code);
	}
}
