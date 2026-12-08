<?php

namespace App\Services;

use App\Models\KeluargaModel;
use App\Models\MedicalTypeModel;
use App\Models\SaldoMedicalLanjutanModel;
use App\Models\TemplateMedicalDetailModel;
use App\Models\TrnRiwayatTipeKaryawanModel;
use App\Models\SaldoMedicalModel;
use App\Models\SaldoMedicalUsageModel;
use App\Models\TrnMedicalModel;
use App\Models\TrnPlafonMedicalModel;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Saldo medical karyawan (trn_saldo_medical), di-generate api-hris dari medical template karyawan. Di sini saldo hanya dibaca,
 * dipotong saat klaim diajukan, dan dikembalikan saat klaim di-cancel / di-reject.
 *
 * Plafon = saldo yang ter-generate, bukan template yang aktif sekarang. Aturan klaim saldo dari template (2026-10 ke atas) ikut
 * baris template yang membuat saldonya (trn_saldo_medical.id_template_medical_detail), lihat TemplateMedicalDetailModel; aturannya
 * sama dengan api-hris. Saldo lama tanpa baris template memakai aturan mst_medical_type (gender, is_married, is_waiting, lifetime).
 *
 * Semua method yang menulis harus dipanggil di dalam DB transaction milik pemanggil.
 */
class MedicalSaldoService
{
	/**
	 * Tipe medical (tunggal) yang punya saldo aktif untuk [biodata] pada [date], keyed by kode, urut kode. Tipe tanpa saldo tidak
	 * ada (tidak ditanggung template karyawan, atau belum di-generate). Tiap item: type, saldo (semua pemegang), detail (baris
	 * template dengan expense, null = saldo lama), total_plafon, total_biaya (used), sisa_plafon, dan not_eligible (null bila bisa
	 * diklaim, selain itu ['reason' => empty|frequency|gender|married|waiting|lifetime, 'from' => tanggal pertama bisa klaim / null]).
	 *
	 * [biodata] butuh nik, jenis_kelamin, tanggal_bergabung dan status_nikah.
	 */
	public function lines($biodata, ?Carbon $date = null): Collection
	{
		$date = $date ?? Carbon::now();
		$tanggal = $date->format('Y-m-d');
		$nik = (string)$biodata->nik;

		$types = MedicalTypeModel::orderBy('kode')->get()->filter(fn($type) => $type->is_many != 1)->keyBy('kode');

		$saldo = SaldoMedicalModel::where('nik', $nik)
			->whereIn('kode_medical', $types->keys()->all())
			->whereDate('start_date', '<=', $date)
			->whereDate('exp_date', '>=', $date)
			->orderBy('exp_date')
			->get()
			->groupBy('kode_medical');

		$id_detail = $saldo->flatten()->pluck('id_template_medical_detail')->filter()->unique()->values()->all();
		$details = empty($id_detail) ? collect() : TemplateMedicalDetailModel::with('expense')->whereIn('id', $id_detail)->get()->keyBy('id');
		$klaim = empty($id_detail) ? [] : TemplateMedicalDetailModel::klaim_medical($nik);

		$last_claim = TrnPlafonMedicalModel::where('nik', $nik)->get()->keyBy('kode_medical');

		return $types->filter(fn($type) => isset($saldo[$type->kode]))->map(function ($type) use ($saldo, $details, $klaim, $last_claim, $biodata, $date, $tanggal, $nik) {
			$rows = $saldo[$type->kode];
			$detail = $details[$rows->pluck('id_template_medical_detail')->filter()->first()] ?? null;

			$total_plafon = $rows->sum('amount');
			$total_biaya = $rows->sum('used');
			$sisa_plafon = $total_plafon - $total_biaya;

			if (isset($detail)) {
				// jumlah klaim dihitung dari saldo karyawan / pooled, atau saldo pertama bila hanya ada saldo keluarga
				$saldo_utama = $rows->whereNull('id_keluarga')->first() ?? $rows->first();
				TemplateMedicalDetailModel::cek_frekuensi($detail, $saldo_utama, $nik, $type->kode, null, $tanggal, $reason, $klaim[$type->kode] ?? collect(), $berikutnya);
				$not_eligible = $sisa_plafon <= 0 ? ['reason' => 'empty', 'from' => null]
					: (isset($reason) ? ['reason' => 'frequency', 'from' => $berikutnya] : null);
				// persalinan hanya sampai anak ke-max_anak
				if ($not_eligible === null && TemplateMedicalDetailModel::persalinan_penuh($detail, TemplateMedicalDetailModel::data_keluarga($nik)['keluarga'][$nik], $tanggal)) {
					$not_eligible = ['reason' => 'max_children', 'from' => null, 'max_anak' => (int)$detail->max_anak];
				}
			} else {
				$not_eligible = $this->not_eligible($type, collect([$type]), $biodata, $date, $last_claim)
					?? ($sisa_plafon <= 0 ? ['reason' => 'empty', 'from' => null] : null);
			}

			return [
				"type" => $type,
				"saldo" => $rows,
				"detail" => $detail,
				"total_plafon" => $total_plafon,
				"total_biaya" => $total_biaya,
				"sisa_plafon" => $sisa_plafon,
				"not_eligible" => $not_eligible,
			];
		});
	}

	/** Tipe yang bisa diklaim sekarang (lines tanpa not_eligible); [kode] membatasi ke tipe itu. */
	public function available($biodata, ?Carbon $date = null, ?string $kode = null): Collection
	{
		return $this->lines($biodata, $date)
			->filter(fn($item) => $item["not_eligible"] === null && ($kode === null || $item["type"]->kode === $kode));
	}

	/** Semua tipe yang punya saldo aktif untuk layar Medical balance, juga yang sedang tidak bisa diklaim. */
	public function balance($biodata, ?Carbon $date = null): Collection
	{
		return $this->lines($biodata, $date)->values();
	}

	/**
	 * Alasan tipe saldo lama (tanpa template) tidak bisa diklaim, atau null: gender, status pernikahan (is_married), masa tunggu
	 * sejak bergabung (is_waiting), dan batas klaim per lifetime komponennya (Frame 3 tahun, Lens 1 tahun).
	 */
	private function not_eligible(MedicalTypeModel $type, Collection $components, $biodata, Carbon $date, Collection $last_claim): ?array
	{
		if (!in_array($biodata->jenis_kelamin, explode('/', $type->gender))) {
			return ['reason' => 'gender', 'from' => null];
		}

		if ($biodata->status_nikah?->nama != "Nikah" && $type->is_married == 1) {
			return ['reason' => 'married', 'from' => null];
		}

		$joined = Carbon::parse($biodata->tanggal_bergabung);
		if ($joined->gt($date->copy()->subYears($type->is_waiting))) {
			return ['reason' => 'waiting', 'from' => $joined->copy()->addYears($type->is_waiting)->format('Y-m-d')];
		}

		foreach ($components as $component) {
			if ($component->limit_by_lifetime != 1) {
				continue;
			}

			$last = $last_claim[$component->kode]->last_claim ?? null;
			$years = $component->plafon_lifetime ?? 1;
			if ($last !== null && Carbon::parse($last)->gte($date->copy()->subYears($years))) {
				return ['reason' => 'lifetime', 'from' => Carbon::parse($last)->addYears($years)->format('Y-m-d')];
			}
		}

		return null;
	}

	/** Relasi keluarga yang dihitung sebagai pasangan. */
	public const SPOUSE = TemplateMedicalDetailModel::RELASI_PASANGAN;

	/**
	 * Keluarga yang bisa dipilih sebagai pasien: pasangan hidup (pernikahan pertama), lalu semua anak hidup dari yang tertua.
	 * Siapa yang boleh per tipe dikirim get_medical_type.family_ids. Sama dengan GET /get_family_member.
	 */
	public function family(string $nik): Collection
	{
		$spouse = KeluargaModel::where('nik', $nik)->whereIn('relasi', self::SPOUSE)->where('hidup', 1)->orderBy('tanggal_nikah', 'asc')->first();
		$children = KeluargaModel::where('nik', $nik)->where('relasi', 'Anak')->where('hidup', 1)->orderBy('tanggal_lahir', 'asc')->get();

		return collect($spouse ? [$spouse] : [])->concat($children)->values();
	}

	/** Karyawan berstatus Probation (trn_riwayat_tipe_karyawan PRB yang berlaku pada [date]). */
	public function is_probation(string $nik, ?Carbon $date = null): bool
	{
		$date = $date ?? Carbon::now();
		$tipe = TrnRiwayatTipeKaryawanModel::where('nik', $nik)
			->whereDate('tanggal_awal', '<=', $date)
			->where(fn($q) => $q->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>=', $date))
			->orderByDesc('tanggal_awal')
			->first();

		return $tipe?->kode_tipe_karyawan === 'PRB';
	}

	/** Tipe persalinan / melahirkan, dikenali dari namanya (mst_medical_type tidak punya penanda khusus). */
	public function is_maternity(MedicalTypeModel $type): bool
	{
		$name = strtolower($type->medical_type ?? '');
		return str_contains($name, 'melahirkan') || str_contains($name, 'persalinan');
	}

	/**
	 * Siapa yang boleh jadi pasien [item] (dari lines) untuk [biodata] pada [date]: ['self' => bool, 'family' => [id keluarga],
	 * 'reason' => ?string]. reason 'not_covered' bila tidak ada keluarga yang boleh.
	 * - Saldo template: allow_self / allow_spouse / allow_child dengan max_anak, max_umur_anak, anak_belum_menikah,
	 *   anak_tidak_bekerja, anak_pelajar, dan pasangan_karyawan (TemplateMedicalDetailModel, sama dengan api-hris).
	 * - Saldo lama: probation hanya diri sendiri; is_spouse / is_child (N anak pertama di bawah 23 tahun dan bukan karyawan);
	 *   persalinan karyawan wanita untuk dirinya sendiri, karyawan pria hanya untuk istrinya.
	 */
	public function patients(array $item, $biodata, Collection $family, bool $probation, ?Carbon $date = null): array
	{
		$type = $item["type"];
		$detail = $item["detail"] ?? null;

		if (isset($detail)) {
			$nik = (string)$biodata->nik;
			$data = TemplateMedicalDetailModel::data_keluarga($nik);
			$tanggal = ($date ?? Carbon::now())->format('Y-m-d');
			## tipe_karyawan_keluarga: mis. hanya karyawan permanen yang klaim untuk keluarga, yang lain hanya untuk dirinya sendiri
			$tipe_boleh = TemplateMedicalDetailModel::tipe_boleh_keluarga($detail, $nik, $tanggal);
			$tanggung = $tipe_boleh && TemplateMedicalDetailModel::tanggung_keluarga($detail, $nik, $biodata->jenis_kelamin, $data['keluarga'], $data['aktif']);
			$ids = collect(TemplateMedicalDetailModel::keluarga_berhak($detail, $data['keluarga'][$nik], $tanggal, $tanggung))
				->pluck('id')->map(fn($id) => (string)$id)->values()->all();

			## maternity: persalinan karyawan wanita hanya untuk dirinya; gender: baris ini menanggung keluarga, tapi hanya diajukan
			## karyawan gender lain (klaim_keluarga_oleh)
			$reason = match (true) {
				count($ids) > 0 => null,
				TemplateMedicalDetailModel::is_persalinan($detail) && strtoupper((string)$biodata->jenis_kelamin) !== 'L' => 'maternity',
				($detail->allow_spouse || $detail->allow_child) && !$tipe_boleh => 'employee_type',
				($detail->allow_spouse || $detail->allow_child) && !TemplateMedicalDetailModel::gender_boleh_keluarga($detail, $biodata->jenis_kelamin) => 'gender',
				default => 'not_covered',
			};

			return ['self' => TemplateMedicalDetailModel::boleh_sendiri($detail, $biodata->jenis_kelamin), 'family' => $ids, 'reason' => $reason, 'family_by' => $detail->klaim_keluarga_oleh ?? 'laki_laki',
				'family_types' => $reason === 'employee_type' ? TemplateMedicalDetailModel::nama_tipe_keluarga($detail) : []];
		}

		$maternity = $this->is_maternity($type);
		$male = strtoupper((string)$biodata->jenis_kelamin) === 'L';
		$self = !($maternity && $male);

		if ($probation) {
			return ['self' => $self, 'family' => [], 'reason' => 'probation'];
		}

		$spouse = $type->is_spouse == 1 && (!$maternity || $male)
			? $family->filter(fn($k) => in_array($k->relasi, self::SPOUSE))
			: collect();
		$children = $maternity ? collect() : $family->where('relasi', 'Anak')
			->filter(fn($a) => Carbon::parse($a->tanggal_lahir)->age < 23 && !isset($a->nik_karyawan))
			->take(max(0, (int)$type->is_child));
		$ids = $spouse->concat($children)->pluck('id')->map(fn($id) => (string)$id)->values()->all();

		return ['self' => $self, 'family' => $ids, 'reason' => count($ids) === 0 ? 'not_covered' : null];
	}

	/**
	 * Saldo untuk klaim baru: saldo tipe [kode] yang periodenya mencakup tanggal kwitansi [tgl_dokumen], milik pasien [id_keluarga].
	 * Saldo per orang (id_keluarga = pasien) dipakai bila ada, selain itu saldo karyawan / pooled (id_keluarga kosong).
	 * Sama dengan for_claim api-hris.
	 */
	public function for_claim(string $nik, string $kode, $id_keluarga, string $tgl_dokumen): Collection
	{
		$id_keluarga = empty($id_keluarga) ? null : $id_keluarga;

		$saldo = SaldoMedicalModel::where('nik', $nik)
			->where('kode_medical', $kode)
			->whereDate('start_date', '<=', $tgl_dokumen)
			->whereDate('exp_date', '>=', $tgl_dokumen)
			->where(function ($query) use ($id_keluarga) {
				$query->whereNull('id_keluarga');
				if (isset($id_keluarga)) {
					$query->orWhere('id_keluarga', $id_keluarga);
				}
			})
			->orderBy('exp_date')
			->get();

		// saldo per orang milik pasien lebih dulu dari saldo pooled
		if (isset($id_keluarga) && $saldo->contains('id_keluarga', (int)$id_keluarga)) {
			return $saldo->where('id_keluarga', (int)$id_keluarga)->values();
		}

		return $saldo->whereNull('id_keluarga')->values();
	}

	/** Baris template saldo [saldo] (dengan expense), null = saldo lama. */
	public function detail_of(Collection $saldo): ?TemplateMedicalDetailModel
	{
		$id = $saldo->pluck('id_template_medical_detail')->filter()->first();

		return isset($id) ? TemplateMedicalDetailModel::with('expense')->where('id', $id)->first() : null;
	}

	/**
	 * Takes [amount] for [trn] from [saldo] (in that order), records it in trn_saldo_medical_usage and the last_claim
	 * of [trn]'s components. Returns the part of [amount] that could not be taken (saldo used meanwhile), the caller
	 * must roll back when it is more than 0.
	 */
	public function consume(TrnMedicalModel $trn, Collection $saldo, float $amount, string $nik): float
	{
		$ids = $saldo->pluck('id')->all();
		$locked = SaldoMedicalModel::whereIn('id', $ids)->lockForUpdate()->get()
			->sortBy(fn($s) => array_search($s->id, $ids));

		$remaining = $amount;
		foreach ($locked as $s) {
			// saldo yang sudah ditutup re-generate tidak boleh melebihi sisa saldo penggantinya
			$take = min($remaining, $s->amount - $s->used, $this->sisa_turunan($s->id));
			if ($take <= 0) {
				continue;
			}

			$usage = new SaldoMedicalUsageModel();
			$usage->id_saldo_medical = $s->id;
			$usage->id_trn_medical = $trn->id;
			$usage->amount = $take;
			$usage->created_at = Carbon::now();
			$usage->updated_at = Carbon::now();
			$usage->created_by = $nik;
			$usage->updated_by = $nik;
			$usage->save();

			$s->used = $s->used + $take;
			$s->updated_at = Carbon::now();
			$s->updated_by = $nik;
			$s->save();
			$this->lanjutkan($s->id, $take, $nik);

			$remaining -= $take;
			if ($remaining <= 0) {
				break;
			}
		}

		foreach ($this->trn_components($trn) as $component) {
			if ($component->is_trn_plafon != 1) {
				continue;
			}

			$trn_plafon = TrnPlafonMedicalModel::where('nik', $trn->nik)->where('kode_medical', $component->kode)->first();
			if (!isset($trn_plafon)) {
				$trn_plafon = new TrnPlafonMedicalModel();
				$trn_plafon->nik = $trn->nik;
				$trn_plafon->kode_medical = $component->kode;
				$trn_plafon->created_at = Carbon::now();
				$trn_plafon->created_by = $nik;
			}
			$trn_plafon->last_claim = Carbon::now();
			$trn_plafon->updated_at = Carbon::now();
			$trn_plafon->updated_by = $nik;
			$trn_plafon->save();
		}

		return max(0, $remaining);
	}

	/**
	 * Gives back the saldo [trn] used and clears the last_claim of its components (cancel / reject). Safe to call twice:
	 * the usage rows are removed.
	 */
	public function release(TrnMedicalModel $trn, string $nik): void
	{
		$usages = SaldoMedicalUsageModel::where('id_trn_medical', $trn->id)->get();
		if (count($usages) > 0) {
			$saldo = SaldoMedicalModel::whereIn('id', $usages->pluck('id_saldo_medical')->unique()->all())->lockForUpdate()->get()->keyBy('id');

			foreach ($usages as $usage) {
				$s = $saldo[$usage->id_saldo_medical];
				$sebelum = $s->used;
				$s->used = max(0, $s->used - $usage->amount);
				$s->updated_at = Carbon::now();
				$s->updated_by = $nik;
				$s->save();
				$this->lanjutkan($s->id, $s->used - $sebelum, $nik);

				$usage->delete();
			}
		}

		foreach ($this->trn_components($trn) as $component) {
			if ($component->is_trn_plafon != 1) {
				continue;
			}

			TrnPlafonMedicalModel::where('nik', $trn->nik)->where('kode_medical', $component->kode)->update([
				'last_claim' => null,
				'updated_at' => Carbon::now(),
				'updated_by' => $nik
			]);
		}
	}

	/** Sisa terkecil saldo pengganti [id_saldo] (rantai re-generate), INF bila saldo belum pernah di-re-generate. */
	private function sisa_turunan(int $id_saldo): float
	{
		$id_turunan = SaldoMedicalLanjutanModel::turunan([$id_saldo]);
		if (empty($id_turunan)) {
			return INF;
		}

		return (float)SaldoMedicalModel::whereIn('id', $id_turunan)->lockForUpdate()->get()->min(fn($saldo) => $saldo->amount - $saldo->used);
	}

	/**
	 * Saldo yang sudah ditutup re-generate lalu used-nya berubah [delta] (klaim terlambat, klaim dibatalkan): amount semua saldo
	 * penggantinya berubah sebaliknya, supaya total satu periode tetap. Sama dengan lanjutkan() api-hris.
	 */
	private function lanjutkan(int $id_saldo, float $delta, string $nik): void
	{
		if ($delta == 0) {
			return;
		}

		$id_turunan = SaldoMedicalLanjutanModel::turunan([$id_saldo]);
		if (empty($id_turunan)) {
			return;
		}

		foreach (SaldoMedicalModel::whereIn('id', $id_turunan)->lockForUpdate()->get() as $turunan) {
			$turunan->amount = $turunan->amount - $delta;
			$turunan->updated_at = Carbon::now();
			$turunan->updated_by = $nik;
			$turunan->save();
		}
	}

	/** [type] itself, or for a combined type ("Frame+Lens") the types it consists of. */
	private function components(MedicalTypeModel $type, Collection $all_types): Collection
	{
		if ($type->is_many != 1) {
			return collect([$type]);
		}

		return $all_types->whereIn('medical_type', explode("+", $type->medical_type))->values();
	}

	private function trn_components(TrnMedicalModel $trn): Collection
	{
		$all_types = MedicalTypeModel::get();
		$type = $all_types->firstWhere('kode', $trn->kode_medical_type);

		return isset($type) ? $this->components($type, $all_types) : collect();
	}
}
