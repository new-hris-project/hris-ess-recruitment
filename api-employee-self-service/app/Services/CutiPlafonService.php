<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\PerusahaanModel;
use App\Models\TrnBatasPlafonCutiModel;
use App\Support\HrisApi;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Jatah cuti per periode plafon (trn_plafon_cuti). Periode (id, date, exp_date) tetap dari trn_plafon_cuti, tetapi
 * jumlah harinya dihitung dari regulasi perusahaan (trn_batas_plafon_cuti + detail), sama seperti generate_cuti di HRIS:
 * regulasi terbaru yang tanggal_awal-nya <= tanggal periode, lalu detail sesuai grup tingkat jabatan dan masa kerja.
 */
class CutiPlafonService
{
	/** used when HRIS does not send the days yet (Leave Policy › Working Month) */
	private const ENTRY_DAY = 15;
	private const RESIGN_DAY = 20;

	/** @var array{0: int, 1: int}|null entry day and resignation day of Leave Policy, read once per request */
	private ?array $month_days = null;

	/** business group per company, read once per request */
	private array $groups = [];

	/** biodata read ahead for many NIKs, keyed by NIK (preload) */
	private array $biodata = [];

	/**
	 * Reads the biodata (job level history, company history) of many employees in one go. Without it amounts() asks HRIS for each
	 * employee alone: 192 employees took 7.5 seconds, nearly all of it waiting for the HRIS API (13-12-2026).
	 */
	public function preload(array $niks): void
	{
		$niks = array_values(array_diff(array_unique(array_map('strval', $niks)), array_keys($this->biodata)));
		if (!$niks) {
			return;
		}
		$found = BiodataModel::with([
			'riwayat_tingkat_jabatan.tingkat_jabatan',
			'riwayat_detail_perusahaan.detail_perusahaan',
		])->whereIn('nik', $niks)->get()->keyBy(fn($b) => (string)$b->nik);
		foreach ($niks as $nik) {
			$this->biodata[$nik] = $found->get($nik);
		}
	}

	/**
	 * Jatah cuti tiap periode di [plafon_cuti] (Collection PlafonCutiModel milik [nik]), keyed by id plafon: hasil regulasi
	 * ditambah kolom penyesuaian (Adjust Leave Entitlement HRIS).
	 */
	public function amounts(string $nik, Collection $plafon_cuti): Collection
	{
		if ($plafon_cuti->isEmpty()) {
			return collect();
		}

		if (!array_key_exists($nik, $this->biodata)) {
			$this->preload([$nik]);
		}
		$biodata = $this->biodata[$nik];

		$grup = $biodata?->riwayat_tingkat_jabatan?->tingkat_jabatan?->kode_grup_tingkat_jabatan;
		$kode_perusahaan = $biodata?->riwayat_detail_perusahaan?->detail_perusahaan?->kode_perusahaan;

		// semua versi regulasi perusahaan karyawan lalu grup bisnisnya, yang paling baru dibuat lebih dulu
		$regulasi = isset($kode_perusahaan)
			? TrnBatasPlafonCutiModel::with('detail')->forCompany((string)$kode_perusahaan, $this->businessGroup((string)$kode_perusahaan))->orderByDesc('id')->get()
			: collect();

		return $plafon_cuti->mapWithKeys(function ($item) use ($biodata, $grup, $regulasi) {
			// grup tingkat jabatan, tanggal bergabung, atau tanggal periode tidak diketahui: pakai jumlah yang sudah di-generate HRIS
			// + penyesuaian: Adjust Leave Entitlement dari HRIS (hari, boleh minus; keputusan pengguna 11-12-2026)
			$adjust = (int)($item->penyesuaian ?? 0);
			if (!isset($grup) || !isset($biodata->tanggal_bergabung) || !isset($item->date)) {
				return [$item->id => $this->sampaiKeluar((int)$item->amount, $biodata, $item->date) + $adjust];
			}

			$jatah = $this->hitung($regulasi, $grup, Carbon::parse($biodata->tanggal_bergabung)->startOfDay(), Carbon::parse($item->date)->startOfDay());
			return [$item->id => $this->sampaiKeluar($jatah, $biodata, $item->date) + $adjust];
		});
	}

	/**
	 * A5-55 (keputusan pengguna 19-12-2026): karyawan yang keluar di tengah periode hanya mendapat jatah sebanyak bulan kerjanya
	 * di periode itu; bulan keluar dihitung jika keluar pada / sesudah Resignation Date (Leave Policy, default 20). Periode yang
	 * sudah lewat 12 bulan tetap penuh. Karyawan aktif tidak berubah.
	 */
	private function sampaiKeluar(int $jatah, ?BiodataModel $biodata, $tanggal_mulai): int
	{
		$keluar = (string)($biodata?->tanggal_resign ?? '');
		if ($jatah <= 0 || $keluar === '' || str_starts_with($keluar, '0000') || !isset($tanggal_mulai)) {
			return $jatah;
		}
		$keluar = Carbon::parse($keluar)->startOfDay();
		// masuk lagi sesudah keluar: tanggal keluar yang lama tidak berlaku
		if (isset($biodata->tanggal_bergabung) && Carbon::parse($biodata->tanggal_bergabung)->startOfDay()->gt($keluar)) {
			return $jatah;
		}
		$mulai = Carbon::parse($tanggal_mulai);
		$bulan = ($keluar->year - $mulai->year) * 12 + $keluar->month - $mulai->month;
		if ($bulan >= 12) {
			return $jatah;
		}
		$bulan += $keluar->day >= $this->monthDays()[1] ? 1 : 0;

		return (int)round($jatah * max(0, $bulan) / 12);
	}

	/** The business group of a company in the HRIS master (A5-53); null when it has none. */
	public function businessGroup(string $company): ?string
	{
		if (!array_key_exists($company, $this->groups)) {
			$this->groups[$company] = (string)(PerusahaanModel::where('kode', $company)->first()?->kode_grup_bisnis ?? '') ?: null;
		}

		return $this->groups[$company];
	}

	/** @return array{0: int, 1: int} entry day, resignation day */
	private function monthDays(): array
	{
		if ($this->month_days === null) {
			$data = HrisApi::get('report-settings')['data'] ?? [];
			$this->month_days = [(int)($data['leave_entry_day'] ?? self::ENTRY_DAY), (int)($data['leave_resign_day'] ?? self::RESIGN_DAY)];
		}

		return $this->month_days;
	}

	private function hitung(Collection $regulasi, string $grup, Carbon $tanggal_bergabung, Carbon $tanggal_mulai): int
	{
		$tahun_jatah = $tanggal_mulai->year - 1;
		if ($tanggal_bergabung->year > $tahun_jatah) {
			return 0;
		}
		$masa_kerja = $tanggal_bergabung->diff($tanggal_mulai)->y;

		$berlaku = $regulasi->first(fn($item) => Carbon::parse($item->tanggal_awal)->startOfDay()->lte($tanggal_mulai));
		$tingkat = $berlaku?->detail->where('kode_grup_tingkat_jabatan', $grup)->where('length_of_service', '<=', $masa_kerja)->sortByDesc('length_of_service')->first();
		$hak_cuti = isset($tingkat) ? (int)$tingkat->batas_plafon : null;

		// belum ada regulasi yang cocok: A-B 12 hari, selain itu 12/15/18 hari sesuai masa kerja
		if (!isset($hak_cuti)) {
			if (in_array($grup, ['A', 'B'])) {
				$hak_cuti = 12;
			} else if ($tanggal_bergabung->copy()->addYears(10)->lt($tanggal_mulai)) {
				$hak_cuti = 18;
			} else if ($tanggal_bergabung->copy()->addYears(5)->lt($tanggal_mulai)) {
				$hak_cuti = 15;
			} else {
				$hak_cuti = 12;
			}
		}

		// tahun masuk: prorata per bulan, bulan masuk dihitung jika masuk pada Entry Date (Leave Policy, default 15) ke bawah
		if ($tanggal_bergabung->year === $tahun_jatah) {
			$bulan = 12 - $tanggal_bergabung->month + ($tanggal_bergabung->day <= $this->monthDays()[0] ? 1 : 0);
			return max(0, (int)round($hak_cuti * $bulan / 12));
		}

		return $hak_cuti;
	}
}
