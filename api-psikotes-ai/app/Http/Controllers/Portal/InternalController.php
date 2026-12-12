<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The base of the portal's internal routes: the same jsonTrue / jsonFalse as the portal's BaseController (the code moved from there
 * keeps calling them, also without return), but plain JSON for the portal server, never encrypted. The portal sends the answer on
 * to its own client as it did before.
 */
class InternalController extends Controller
{
	public function jsonFalse($param = false, $code = false)
	{
		$res['success'] = false;
		if (is_string($param)) $res['message'] = $param;
		if (is_array($param)) $res = array_merge($res, $param);

		throw new HttpResponseException(response()->json($res, $code ?: 400));
	}

	public function jsonTrue($param = false)
	{
		$res['success'] = true;
		if (is_string($param)) $res['message'] = $param;
		if (is_array($param)) $res = array_merge($res, $param);

		throw new HttpResponseException(response()->json($res, 200));
	}

	public function base64Image(string $path): string
	{
		return file_exists($path) ? base64_encode(file_get_contents($path)) : '';
	}

	protected function generateRandomStrings($length)
	{
		$characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ!?|';
		$charactersLength = strlen($characters);
		$randomString = '';
		for ($j = 0; $j < $length; $j++) {
			$randomString .= $characters[random_int(0, $charactersLength - 1)];
		}

		return $randomString;
	}
}
