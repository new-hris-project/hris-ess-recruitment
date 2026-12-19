<?php

namespace App\Services;

use App\Models\PlafonCutiModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnPlafonCutiExtensionModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Extend Annual Leave (A5-52, 19-12-2026): memperpanjang exp_date satu periode cuti (trn_plafon_cuti) di luar regulasi. Tiap
 * perpanjangan satu baris trn_plafon_cuti_extension dengan tanggal lama dan baru, jadi bisa diubah atau dikembalikan. Hanya
 * perpanjangan terakhir suatu periode yang boleh diubah / dihapus.
 */
class LeaveExtensionService
{
	/** Batas: 31 Desember tiga tahun sesudah tahun periode (hitungan pesangon HRIS membaca periode sampai tiga tahun ke belakang). */
	public static function maxDate(string $start): string
	{
		return ((int)substr($start, 0, 4) + 3) . '-12-31';
	}

	/**
	 * Memperpanjang periode yang mulai tahun [year] untuk [niks]. Karyawan yang tidak bisa diperpanjang dilewati dengan alasannya.
	 *
	 * @param list<string> $niks
	 * @return array{extended: list<array>, skipped: list<array{nik: string, reason: string}>}
	 */
	public function extend(int $year, array $niks, string $until, string $description, ?string $by): array
	{
		return DB::transaction(function () use ($year, $niks, $until, $description, $by) {
			$extended = $skipped = [];
			$rows = PlafonCutiModel::whereIn('nik', $niks)->whereYear('date', $year)->orderBy('id')->lockForUpdate()->get()->groupBy(fn($p) => (string)$p->nik);
			foreach ($niks as $nik) {
				$plafon = $rows->get($nik)?->last();
				$old = $plafon ? substr((string)$plafon->exp_date, 0, 10) : '';
				$reason = match (true) {
					!$plafon => "No leave period of $year",
					$until <= $old => "Already valid until $old",
					$until > self::maxDate((string)$plafon->date) => 'Extended Until can be at most ' . self::maxDate((string)$plafon->date),
					default => null,
				};
				if ($reason !== null) {
					$skipped[] = ['nik' => $nik, 'reason' => $reason];
					continue;
				}
				$row = new TrnPlafonCutiExtensionModel();
				$row->id_plafon = $plafon->id;
				$row->nik = $nik;
				$row->exp_date_lama = $old;
				$row->exp_date_baru = $until;
				$row->description = $description;
				$row->created_at = $row->updated_at = Carbon::now();
				$row->created_by = $row->updated_by = $by;
				$row->save();
				$this->move($plafon, $until, $by);
				$extended[] = ['nik' => $nik, 'id' => (int)$row->id, 'from' => $old, 'until' => $until];
			}
			$this->rebalance(array_column($extended, 'nik'));

			return ['extended' => $extended, 'skipped' => $skipped];
		});
	}

	/** Mengubah Extended Until / Description perpanjangan terakhir. Hasil: pesan penolakan atau null. */
	public function change(int $id, string $until, string $description, ?string $by): ?string
	{
		return DB::transaction(function () use ($id, $until, $description, $by) {
			[$row, $plafon, $no] = $this->latest($id);
			if ($no !== null) {
				return $no;
			}
			$old = substr((string)$row->exp_date_lama, 0, 10);
			$max = self::maxDate((string)$plafon->date);
			if ($until <= $old) {
				return __('domain.leave_extend_after', ['arg1' => $old]);
			}
			if ($until > $max) {
				return __('domain.leave_extend_max', ['arg1' => $max]);
			}
			if (($no = $this->usedAfter((int)$plafon->id, $until)) !== null) {
				return $no;
			}
			$row->exp_date_baru = $until;
			$row->description = $description;
			$row->updated_at = Carbon::now();
			$row->updated_by = $by;
			$row->save();
			$this->move($plafon, $until, $by);
			$this->rebalance([(string)$plafon->nik]);

			return null;
		});
	}

	/** Menghapus perpanjangan terakhir: exp_date kembali ke tanggal sebelumnya. Hasil: pesan penolakan atau null. */
	public function remove(int $id, ?string $by): ?string
	{
		return DB::transaction(function () use ($id, $by) {
			[$row, $plafon, $no] = $this->latest($id);
			$old = $row ? substr((string)$row->exp_date_lama, 0, 10) : '';
			if (($no ??= $this->usedAfter((int)$plafon->id, $old)) !== null) {
				return $no;
			}
			$row->deleted_at = Carbon::now();
			$row->deleted_by = $by;
			$row->save();
			$this->move($plafon, $old, $by);

			return null;
		});
	}

	/** @return array{0: ?TrnPlafonCutiExtensionModel, 1: ?PlafonCutiModel, 2: ?string} perpanjangan, periodenya (terkunci), penolakan */
	private function latest(int $id): array
	{
		$row = TrnPlafonCutiExtensionModel::where('id', $id)->whereNull('deleted_at')->first();
		$plafon = $row ? PlafonCutiModel::where('id', $row->id_plafon)->lockForUpdate()->first() : null;
		if (!$row || !$plafon) {
			return [null, null, __('domain.leave_extend_not_found')];
		}
		$row = TrnPlafonCutiExtensionModel::where('id', $id)->whereNull('deleted_at')->lockForUpdate()->first();
		if (!$row) {
			return [null, null, __('domain.leave_extend_not_found')];
		}
		$later = TrnPlafonCutiExtensionModel::where('id_plafon', $row->id_plafon)->where('id', '>', $id)->whereNull('deleted_at')->exists();

		return [$row, $plafon, $later ? __('domain.leave_extend_not_latest') : null];
	}

	/** Hari cuti periode ini (tidak ditolak / dibatalkan) sesudah [date]: tanggal itu tidak boleh menjadi tanggal habis. */
	private function usedAfter(int $plafon, string $date): ?string
	{
		$used = TrnCutiDetailModel::where('id_plafon', $plafon)->where('tipe', 'plafon')->whereDate('date', '>', $date)
			->whereHas('cuti', fn($q) => $q->whereNull('rejected_at')->whereNull('canceled_at'))->orderBy('date')->pluck('date')
			->map(fn($d) => substr((string)$d, 0, 10))->unique()->values();

		return $used->isEmpty() ? null : __('domain.leave_extend_used', ['arg1' => $used->take(5)->implode(', ') . ($used->count() > 5 ? ', ...' : ''), 'arg2' => $date]);
	}

	private function move(PlafonCutiModel $plafon, string $until, ?string $by): void
	{
		$plafon->exp_date = $until;
		$plafon->updated_at = Carbon::now();
		$plafon->updated_by = $by;
		$plafon->save();
	}

	/** Hari pinjam yang kini masuk masa berlaku periode dipindah ke sisa periode itu (LeaveSaldoService::rebalance). */
	private function rebalance(array $niks): void
	{
		if (!$niks) {
			return;
		}
		$debt = TrnCutiDetailModel::with('cuti')->where('tipe', 'pinjam')->whereNull('id_plafon')
			->whereHas('cuti', fn($q) => $q->whereIn('nik', $niks)->whereNull('rejected_at')->whereNull('canceled_at'))->get()
			->map(fn($d) => (string)$d->cuti->nik)->unique()->values()->all();
		app(CutiPlafonService::class)->preload($debt);
		foreach ($debt as $nik) {
			app(LeaveSaldoService::class)->rebalance($nik);
		}
	}
}
