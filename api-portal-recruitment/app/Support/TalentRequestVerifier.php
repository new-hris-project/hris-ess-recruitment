<?php

namespace App\Support;

/**
 * Who verifies a PTK: PTK Verification of HRIS (Recruitment > Configuration; the user, 17-12-2026), read from the HRIS API v1
 * (masters ptk-verifiers). One active row = a location and an employee (NIK). A PTK of a listed location is verified by one of its
 * people after the superiors approved it in MSS and before OD; a location without a row needs no verification. Whether a PTK needs it
 * is kept on the PTK when it is made (verified_required); who may verify is always today's setting.
 * The same rules live in api-employee-self-service: change both together (forScreen is only here).
 */
class TalentRequestVerifier
{
	/**
	 * @return array<string, list<string>> location code => NIKs
	 * @throws \RuntimeException when HRIS cannot answer (no PTK skips its verification on a guess)
	 */
	public static function all(): array
	{
		$out = [];
		foreach (HrisApi::get('masters-bundle', ['names' => 'ptk-verifiers'])['data']['ptk-verifiers'] ?? [] as $row) {
			$location = trim((string) ($row['attributes']['kode_lokasi'] ?? ''));
			$nik = trim((string) ($row['attributes']['nik'] ?? ''));
			if (($row['active'] ?? true) && $location !== '' && $nik !== '') $out[$location][] = $nik;
		}

		return array_map(fn($niks) => array_values(array_unique($niks)), $out);
	}

	/** all() for a screen that only shows the names, read once per request: HRIS not reachable shows none instead of failing. */
	public static function forScreen(): array
	{
		if (!app()->bound('ptk.verifiers')) {
			try {
				$all = self::all();
			} catch (\RuntimeException) {
				$all = [];
			}
			app()->instance('ptk.verifiers', $all);
		}

		return app('ptk.verifiers');
	}

	/** The NIKs that verify a PTK of a location; empty = no verification. */
	public static function of(?string $location): array
	{
		$location = trim((string) $location);

		return $location === '' ? [] : (self::all()[$location] ?? []);
	}

	/** Does a new PTK of this location need the verification? Not when its requester is one of the people who verify. */
	public static function needed(?string $location, string $requester): bool
	{
		$niks = self::of($location);

		return $niks !== [] && !in_array($requester, $niks, true);
	}
}
