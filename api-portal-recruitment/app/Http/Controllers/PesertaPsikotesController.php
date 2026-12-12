<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ForwardsPsikotes;
use Illuminate\Http\Request;

/** Psikotes participants without a batch. full-api (12-12-2026): answered by api-psikotes (it owns the psikotes database). */
class PesertaPsikotesController extends BaseController
{
	use ForwardsPsikotes;

	/** POST /psikotes/candidates {email, nama_lengkap}: registers a participant with a generated password. */
	public function register(Request $request)
	{
		return $this->forwardPsikotes('POST', 'peserta/register', $request->only(['email', 'nama_lengkap']));
	}

	/** POST /psikotes/candidates/{email}/reset-login: the participant can log in again (3 chances). */
	public function resetTokenPsikotes($email)
	{
		return $this->forwardPsikotes('POST', 'peserta/' . rawurlencode($email) . '/reset-login');
	}
}
