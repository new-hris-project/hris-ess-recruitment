<?php

namespace App\Support;

/**
 * The letterhead (kop surat) of a company for the Offering Letter and the MCU letter (full-api B, 12-12-2026): the HRIS master
 * /kop_surat through API v1 masters/letterheads (HRIS Recruitment > Configuration > Letterhead & District), no longer
 * hr_master.mst_kop_surat + mst_logo_perusahaan. One row per company; an inactive row counts as none. Address 1 and its city
 * are always there (the place of a letter and its reply address); the header shows the addresses only when show_alamat_di_kop,
 * else the company name alone.
 */
class Letterhead
{
	private function __construct(
		public readonly string $kode_perusahaan,
		public readonly ?string $kota_alamat_1,
		public readonly ?string $alamat_1,
		public readonly ?string $kota_alamat_2,
		public readonly ?string $alamat_2,
		public readonly bool $show_alamat_di_kop,
		/** plain base64 (no data: prefix), as mst_logo_perusahaan.logo was; null without a logo */
		public readonly ?string $logo,
	) {
	}

	public static function of(?string $company): ?self
	{
		if ($company === null || $company === '') return null;
		$r = HrisMasters::find('mst_kop_surat', $company);
		if (!$r || (int) $r->aktif !== 1) return null;
		$text = fn($v) => filled($v) ? (string) $v : null;

		return new self((string) $r->kode, $text($r->kota_alamat_1 ?? null), $text($r->alamat_1 ?? null), $text($r->kota_alamat_2 ?? null),
			$text($r->alamat_2 ?? null), (int) ($r->show_alamat_di_kop ?? 0) === 1, self::base64($r->logo ?? null));
	}

	public static function exists(?string $company): bool
	{
		return self::of($company) !== null;
	}

	/** The addresses the header shows, [[kota, alamat]], empty when it shows the company name only. */
	public function headerAddresses(): array
	{
		if (!$this->show_alamat_di_kop) return [];

		return array_values(array_filter([
			[$this->kota_alamat_1, $this->alamat_1],
			[$this->kota_alamat_2, $this->alamat_2],
		], fn($address) => filled($address[1])));
	}

	/** "data:image/png;base64,XXX" (the HRIS image picker) or plain base64 → plain base64 */
	private static function base64(?string $logo): ?string
	{
		$logo = trim((string) $logo);
		if ($logo === '') return null;
		if (str_starts_with($logo, 'data:')) {
			$comma = strpos($logo, ',');
			$logo = $comma === false ? '' : substr($logo, $comma + 1);
		}

		return $logo === '' ? null : $logo;
	}
}
