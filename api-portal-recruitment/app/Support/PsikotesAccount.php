<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** full-api (12-12-2026): a psikotes account as api-psikotes answers it (was PesertaPsikotesModel read in the psikotes database). */
class PsikotesAccount
{
	public int $id;
	public string $email;
	public int $login_chances;
	public ?Carbon $login_at;
	public ?Carbon $created_at;

	public function __construct(array $a)
	{
		$this->id = (int) $a['id'];
		$this->email = (string) $a['email'];
		$this->login_chances = (int) ($a['login_chances'] ?? 0);
		$this->login_at = !empty($a['login_at']) ? Carbon::parse($a['login_at']) : null;
		$this->created_at = !empty($a['created_at']) ? Carbon::parse($a['created_at']) : null;
	}
}
