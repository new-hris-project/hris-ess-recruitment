<?php

namespace App\Support;

use App\Enums\RecruitmentStatus;
use App\Models\MstAlasanModel;
use App\Models\MstRecruitmentTemplateModel;
use App\Models\TrnAppliedCandidateModel;
use App\Models\TrnCandidateModel;
use App\Models\TrnJobVacancyModel;
use App\Models\TrnTalentRequestBahasaModel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read side of a PTK (talent_recruitment.trn_talent_request, filed here by TalentRequestController::store, approved and cancelled
 * in MSS) joined with this project's vacancy row, plus the helpers filing needs (prefill text, approvers, replacement slot).
 * The status the screens use is derived, never stored.
 */
class TalentRequest
{
	/**
	 * Most approvals an OLDER PTK needs (one without trn_talent_request.jumlah_approver). Mirrors
	 * TrnTalentRequestModel::REQUIRED_APPROVALS in api-employee-self-service. A PTK created since 2026-11-09 stores its own
	 * number (the company rule, TalentRequestRule) and needs exactly that: requiredCountSql().
	 */
	public const REQUIRED_APPROVALS = 2;

	public const STATUSES = ['waiting_approval', 'waiting_verification', 'waiting_od', 'rejected', 'rejected_verification', 'rejected_od', 'cancelled', 'approved', 'posted', 'closed'];

	/** The statuses a PTK does not leave by the recruitment side: no more candidates are picked into it, it cannot be cancelled. */
	public const FINISHED = ['rejected', 'rejected_verification', 'rejected_od', 'cancelled', 'closed'];

	/** Ended before its approvals (and verification) were complete: no SLA clock, not counted as approved. */
	public const REFUSED = ['rejected', 'rejected_verification', 'rejected_od'];

	/** Row r needs the verification of its location and has none yet (same rule as ESS awaitsVerification()). */
	private const VERIFY_SQL = '(r.verified_required = 1 AND COALESCE(r.verified_status, \'\') <> \'verified\')';

	/** trn_talent_request.od_status: OD's decision on an approved PTK (null = not decided yet). */
	public const OD_VERIFIED = 'verified';
	public const OD_REJECTED = 'rejected';

	/** TODO: every PTK asks for one person for now (user, 2026-10-21); POST /talent-requests ignores a sent jumlah_kebutuhan. */
	public const HEADCOUNT = 1;

	/** Allowed values of the form's choice fields (the columns' comments in migration ..._000007). */
	public const NEED_REASONS = ['penggantian', 'posisi_baru'];
	public const NEED_CATEGORIES = ['penggantian', 'penambahan'];
	public const REPLACEMENT_REASONS = ['resign', 'promosi', 'mutasi', 'terminasi', 'pensiun'];
	public const EDUCATION_LEVELS = ['SMA/SMK', 'D1/D2/D3', 'D4/S1', 'S2/S3'];
	public const MARITAL_STATUSES = ['menikah', 'lajang', 'tidak_ditentukan'];
	public const LANGUAGES = ['English', 'Mandarin', 'Indonesia'];
	public const LANGUAGE_LEVELS = ['tidak_perlu', 'dasar', 'menengah', 'mahir'];

	/** The PTK table, full name. The PTK moved from ess_transaction to talent_recruitment (user, 2026-10-20). */
	public static function table(): string
	{
		return resolve('db_prefix') . resolve('db_talent_recruitment') . 'trn_talent_request';
	}

	/**
	 * canceled with a reason -> cancelled (by the recruiter here); rejected at the verification in MSS -> rejected_verification; rejected by OD -> rejected_od; canceled without -> rejected (by an
	 * approver in MSS); a posted onboarding -> closed; too few approvals -> waiting_approval; a PTK of a
	 * location with a verification (verified_required, TalentRequestVerifier) not verified yet -> waiting_verification; approved in MSS but not verified by OD
	 * yet -> waiting_od (UAT 2026-11-30: OD verifies before a recruiter is assigned); a posted vacancy -> posted; else approved.
	 */
	private static function statusSql(): string
	{
		return 'CASE WHEN r.canceled_at IS NOT NULL AND r.kode_alasan_cancel IS NOT NULL THEN \'cancelled\''
			. ' WHEN r.canceled_at IS NOT NULL AND r.verified_status = \'rejected\' THEN \'rejected_verification\''
			. ' WHEN r.canceled_at IS NOT NULL AND r.od_status = \'' . self::OD_REJECTED . '\' THEN \'rejected_od\''
			. ' WHEN r.canceled_at IS NOT NULL THEN \'rejected\''
			. ' WHEN r.closed_at IS NOT NULL THEN \'closed\''
			. ' WHEN (' . self::approvedCountSql() . ') < ' . self::requiredCountSql() . ' THEN \'waiting_approval\''
			. ' WHEN ' . self::VERIFY_SQL . ' THEN \'waiting_verification\''
			. ' WHEN r.od_status IS NULL OR r.od_status <> \'' . self::OD_VERIFIED . '\' THEN \'waiting_od\''
			. ' WHEN v.posted_at IS NOT NULL THEN \'posted\' ELSE \'approved\' END';
	}

	/**
	 * Approvals the PTK of row r needs (= ESS requiredApprovals()): the number stored in r.jumlah_approver when the PTK was
	 * created under the per-company rule, else (an older PTK) all its approver rows, at least 1 and at most REQUIRED_APPROVALS.
	 */
	private static function requiredCountSql(): string
	{
		return 'COALESCE(r.jumlah_approver, GREATEST(1, LEAST(' . self::REQUIRED_APPROVALS . ', (SELECT COUNT(*) FROM ' . self::approverTable() . ' apr WHERE apr.kode_talent_request = r.kode))))';
	}

	/** Approver rows of the PTK that have approved. Same count ESS uses for its own state. */
	private static function approvedCountSql(): string
	{
		return 'SELECT COUNT(*) FROM ' . self::approverTable() . ' ap WHERE ap.kode_talent_request = r.kode AND ap.approved_at IS NOT NULL';
	}

	private static function approverTable(): string
	{
		return self::table() . '_approver';
	}

	/** The PTK's recruiter (the vacancy's nik_recruiter), or null when none is assigned. */
	public static function recruiterOf(?string $kode): ?string
	{
		return $kode ? TrnJobVacancyModel::where('kode_talent_request', $kode)->value('nik_recruiter') : null;
	}

	/** The PTK's candidates still in process: they hold up a cancel. */
	public static function candidatesInProcess(string $kode): Collection
	{
		return TrnCandidateModel::where('kode_talent_request', $kode)->where('status_rekrutmen', RecruitmentStatus::InProcess->value)->get();
	}

	/**
	 * A PTK's creator and approver rows, [nik => requester|approver], the creator first and once (also when ESS stored them as the
	 * approver of an auto-approved PTK). Empty for an unknown PTK. The Shortlist suggests them as the users of a screening review
	 * (the manager may pick anyone, UAT 2026-12-01); PTK notices go to them too.
	 */
	public static function screeningUsers(string $kode): array
	{
		$creator = trim((string) DB::table(self::table())->where('kode', $kode)->value('created_by'));
		$users = $creator !== '' ? [$creator => 'requester'] : [];
		foreach (DB::table(self::approverTable())->where('kode_talent_request', $kode)->orderBy('id')->pluck('nik') as $nik) {
			$nik = trim((string) $nik);
			if ($nik !== '') $users[$nik] ??= 'approver';
		}

		return $users;
	}

	/**
	 * PTKs with their slot's position, department and location, the requester, our vacancy and its recruiter.
	 * Aliases: r PTK, v vacancy, b requester, rb recruiter, mp position, md department, l location. Every join is a
	 * left join: a PTK whose slot, position or location is gone is still listed, with null fields.
	 */
	public static function query(): Builder
	{
		// full-api (12-12-2026): the slot, its position / department / location and the masters come from the HRIS API v1 (HrisOrg,
		// HrisMasters) as derived tables with the old aliases and columns (SqlRows), so the screens' filters and search stay in SQL
		$s = self::slotRows();

		return DB::table(self::table() . ' as r')
			->leftJoin((new TrnJobVacancyModel)->getTable() . ' as v', 'v.kode_talent_request', '=', 'r.kode')
			->leftJoinSub($s['d'], 'd', 'd.id', '=', 'r.id_struktur_organisasi_detail')
			->leftJoinSub(SqlRows::master('mst_posisi', ['kode', 'nama'], $s['posisi']), 'mp', 'mp.kode', '=', 'd.kode_posisi')
			->leftJoinSub(SqlRows::master('mst_department', ['kode', 'nama'], $s['department']), 'md', 'md.kode', '=', 'd.kode_department')
			->leftJoinSub(SqlRows::master('mst_lokasi', ['kode', 'nama', 'kode_lokasi_grup', 'kode_kota'], $s['lokasi']), 'l', 'l.kode', '=', 'd.kode_lokasi')
			->leftJoinSub(SqlRows::master('mst_lokasi_grup', ['kode', 'nama']), 'lg', 'lg.kode', '=', 'l.kode_lokasi_grup')
			// the PTK's company (copied to the vacancy when posted; older vacancies kept their own)
			->leftJoinSub(SqlRows::master('mst_perusahaan', ['kode', 'nama', 'kode_grup_bisnis']), 'vp', 'vp.kode', '=', DB::raw('COALESCE(r.kode_perusahaan, v.kode_perusahaan)'))
			->leftJoinSub(SqlRows::master('mst_grup_bisnis', ['kode', 'nama', 'kode_unit_bisnis']), 'vg', 'vg.kode', '=', 'vp.kode_grup_bisnis')
			->leftJoinSub(SqlRows::master('mst_unit_bisnis', ['kode', 'nama']), 'vu', 'vu.kode', '=', 'vg.kode_unit_bisnis')
			->leftJoinSub(SqlRows::master('mst_tipe_karyawan', ['kode', 'nama', 'check_so']), 'tk', 'tk.kode', '=', 'r.kode_tipe_karyawan')
			->leftJoinSub(SqlRows::master('mst_grup_tingkat_jabatan', ['kode', 'nama']), 'gtj', 'gtj.kode', '=', 'd.kode_group_tingkat_jabatan')
			->leftJoin((new MstAlasanModel)->getTable() . ' as ca', 'ca.kode', '=', 'r.kode_alasan_cancel');
	}

	/**
	 * The slots of the PTKs as a derived table 'd' (id, alias, kode_group_tingkat_jabatan, id_trn_posisi, kode_posisi,
	 * kode_department, kode_lokasi: the old slot joined to its trn_posisi / trn_department) and the codes it uses.
	 *
	 * @return array{d: string, posisi: list<string>, department: list<string>, lokasi: list<string>}
	 */
	private static function slotRows(): array
	{
		$ids = DB::table(self::table())->whereNotNull('id_struktur_organisasi_detail')->distinct()->pluck('id_struktur_organisasi_detail')->all();
		$rows = [];
		foreach ($ids as $id) {
			$slot = HrisOrg::slot((int) $id);
			if (!$slot) continue;
			$hasPosition = $slot['position_id'] !== null;
			$rows[] = ['id' => (int) $slot['so_detail_id'], 'alias' => $slot['alias'], 'kode_group_tingkat_jabatan' => $slot['job_level_group_code'],
				'id_trn_posisi' => $slot['position_id'], 'kode_posisi' => $hasPosition ? $slot['position_code'] : null,
				'kode_department' => $hasPosition ? $slot['department_code'] : null, 'kode_lokasi' => $hasPosition ? $slot['location_code'] : null];
		}

		return [
			'd' => SqlRows::of(['id', 'alias', 'kode_group_tingkat_jabatan', 'id_trn_posisi', 'kode_posisi', 'kode_department', 'kode_lokasi'], $rows),
			'posisi' => array_column($rows, 'kode_posisi'), 'department' => array_column($rows, 'kode_department'), 'lokasi' => array_column($rows, 'kode_lokasi'),
		];
	}

	/** The columns the rows are built from, plus the derived status. */
	public static function select(Builder $query): Builder
	{
		return $query->selectRaw('r.kode, r.aktif, r.kode_recruitment_template, r.tanggal_dibutuhkan, r.kategori_kebutuhan, r.alasan_permohonan, r.jumlah_kebutuhan,'
			. ' r.canceled_at, r.canceled_by, NULL AS canceled_by_nama, r.kode_alasan_cancel, ca.nama AS alasan_cancel_nama, r.catatan_cancel, r.closed_at,'
			. ' r.verified_required, r.verified_status, r.verified_at, r.verified_by, r.verified_catatan,'
			. ' r.od_status, r.od_at, r.od_by, NULL AS od_by_nama, r.od_catatan,'
			. ' r.created_at, r.created_by, NULL AS requester_nama, d.kode_group_tingkat_jabatan AS grup_jabatan_kode, gtj.nama AS grup_jabatan_nama,'
			. " mp.kode AS posisi_kode, mp.nama AS posisi_nama, md.kode AS department_kode, md.nama AS department_nama,"
			. ' l.kode AS lokasi_kode, l.nama AS lokasi_nama, lg.kode AS lokasi_grup_kode, lg.nama AS lokasi_grup_nama,'
			. ' v.id AS vacancy_id, v.job_id, v.nik_recruiter, NULL AS recruiter_nama, v.assigned_at, v.assigned_by, NULL AS assigned_by_nama, COALESCE(r.kode_perusahaan, v.kode_perusahaan) AS kode_perusahaan, v.deskripsi,'
			. ' vp.nama AS perusahaan_nama, vg.kode AS grup_bisnis_kode, vg.nama AS grup_bisnis_nama,'
			. ' vu.kode AS unit_bisnis_kode, vu.nama AS unit_bisnis_nama, r.kode_tipe_karyawan, tk.nama AS tipe_karyawan_nama, r.deskripsi_pekerjaan, r.is_rahasia, r.is_diiklankan,'
				. ' r.durasi_bulan, r.alasan_kebutuhan, r.nik_digantikan, NULL AS digantikan_nama, r.keterangan_penggantian, r.tanggal_terakhir_bekerja,'
				. ' r.is_dianggarkan, r.kompetensi_wajib, r.kompetensi_tambahan, r.pendidikan_minimum, r.jurusan, r.pengalaman_minimum_tahun,'
				. ' r.status_pernikahan, r.usia_min, r.usia_maks, r.preferensi_industri, r.preferensi_wilayah,'
				. ' r.preferensi_perusahaan_universitas, r.informasi_lain,'
			. ' v.tanggal_aktif, v.tanggal_nonaktif, v.posted_at,'
			. ' (' . self::approvedCountSql() . ') AS approved_count, ' . self::requiredCountSql() . ' AS required_count, ' . self::statusSql() . ' AS status');
	}

	/** Narrows to PTKs whose number, job id, position, department or location contains the text. */
	public static function search(Builder $query, string $text): Builder
	{
		return $query->where(fn($q) => $q
			->where('r.kode', 'like', "%$text%")
			->orWhere('v.job_id', 'like', "%$text%")
			->orWhere('mp.nama', 'like', "%$text%")
			->orWhere('d.alias', 'like', "%$text%")
			->orWhere('md.nama', 'like', "%$text%")
			->orWhere('l.nama', 'like', "%$text%"));
	}

	public static function whereStatus(Builder $query, string $status): Builder
	{
		return $query->whereRaw(self::statusSql() . ' = ?', [$status]);
	}

	/** Counts per status over the given (text-filtered) query: all four keys, 0 when none. */
	public static function statusCount(Builder $query): array
	{
		$rows = (clone $query)->selectRaw(self::statusSql() . ' AS status, COUNT(*) AS total')->groupBy(DB::raw(self::statusSql()))->pluck('total', 'status');

		return collect(self::STATUSES)->mapWithKeys(fn($status) => [$status => (int) ($rows[$status] ?? 0)])->all();
	}

	/**
	 * full-api: the people's names (requester, recruiter, assigned by, replaced, canceled by, OD) come from the HRIS API v1
	 * when the row is shown (HrisPeople::name); this asks HRIS for all NIKs of the rows at once first. The *_nama columns of
	 * select() stay, empty.
	 */
	public static function warmNames(iterable $rows): void
	{
		$niks = [];
		foreach ($rows as $r) {
			array_push($niks, $r->created_by ?? null, $r->nik_recruiter ?? null, $r->assigned_by ?? null, $r->nik_digantikan ?? null, $r->canceled_by ?? null, $r->od_by ?? null);
		}
		HrisPeople::many(array_filter($niks));
	}

	/** The PTK as the screens see it, or null. */
	public static function find(string $kode): ?object
	{
		return self::select(self::query())->where('r.kode', $kode)->first();
	}

	/**
	 * The vacancy side of a candidate's row, for the given PTK codes: [kode => {kode_talent_request, job_id, posisi, department,
	 * lokasi, recruiter}], each part null when the PTK, its slot or its vacancy is missing (job id and recruiter come from our
	 * vacancy row; the rest from the PTK's slot, as in the PTK list).
	 */
	public static function lowongan(array $kodes): array
	{
		$kodes = array_values(array_unique(array_filter($kodes)));
		$rows = $kodes ? self::select(self::query())->whereIn('r.kode', $kodes)->get()->keyBy('kode') : collect();
		self::warmNames($rows);
		$pick = fn($kode, $nama) => $kode === null ? null : ['kode' => $kode, 'nama' => $nama];

		return collect($kodes)->mapWithKeys(function ($kode) use ($rows, $pick) {
			$r = $rows->get($kode);

			return [$kode => [
				'kode_talent_request' => $kode,
				'job_id' => $r?->job_id,
				'posisi' => $r ? $pick($r->posisi_kode, $r->posisi_nama) : null,
				'department' => $r ? $pick($r->department_kode, $r->department_nama) : null,
				'lokasi' => $r ? $pick($r->lokasi_kode, $r->lokasi_nama) : null,
				'recruiter' => $r?->nik_recruiter === null ? null : ['nik' => $r->nik_recruiter, 'nama' => HrisPeople::name($r->nik_recruiter)],
			]];
		})->all();
	}

	/** When the PTKs got their last approval in MSS, or their verification when they have one: [kode => Y-m-d H:i:s], PTKs without one left out. */
	public static function approvedAt(array $kodes): array
	{
		if (!$kodes) return [];

		return DB::table(self::table() . ' as r')->whereIn('r.kode', $kodes)
			->selectRaw('r.kode, ' . self::approvedAtSql() . ' AS at')->pluck('at', 'kode')->filter()->all();
	}

	/** The moment row r got every approval in MSS: its verification, else the last approval. The SLA clock starts there. */
	public static function approvedAtSql(): string
	{
		return 'COALESCE(r.verified_at, (SELECT MAX(ax.approved_at) FROM ' . self::approverTable() . ' ax WHERE ax.kode_talent_request = r.kode))';
	}

	/** The people who may approve the PTKs, by kode: [kode => [{nik, nama, approved_at}]]. */
	public static function approversOf(array $kodes): Collection
	{
		if (!$kodes) return collect();

		$rows = DB::table(self::approverTable() . ' as ap')
			->whereIn('ap.kode_talent_request', $kodes)
			->orderBy('ap.id')
			->get(['ap.kode_talent_request as kode', 'ap.nik', 'ap.approved_at']);
		// full-api: the names from the HRIS API v1; same fields and order as the old join (kode, nik, nama, approved_at)
		$names = HrisPeople::names($rows->pluck('nik')->filter()->all());

		return $rows->map(fn($r) => (object) ['kode' => $r->kode, 'nik' => $r->nik, 'nama' => $names[$r->nik] ?? null, 'approved_at' => $r->approved_at])
			->groupBy('kode');
	}

	/** One PTK row for the screens. $approvers is approversOf()'s entry for this PTK. */
	public static function row(object $talentRequest, ?Collection $approvers): array
	{
		$pick = fn($kode, $nama) => $kode === null ? null : ['kode' => $kode, 'nama' => $nama];

		return [
			'kode' => $talentRequest->kode,
			'status' => $talentRequest->status,
			'aktif' => (bool) $talentRequest->aktif,
			'is_rahasia' => (bool) $talentRequest->is_rahasia,
			'is_diiklankan' => (bool) $talentRequest->is_diiklankan,
			'requester' => $talentRequest->created_by === null ? null : ['nik' => $talentRequest->created_by, 'nama' => HrisPeople::name($talentRequest->created_by)],
			'posisi' => $pick($talentRequest->posisi_kode, $talentRequest->posisi_nama),
			'department' => $pick($talentRequest->department_kode, $talentRequest->department_nama),
			'lokasi' => $pick($talentRequest->lokasi_kode, $talentRequest->lokasi_nama),
			// the replaced person's company for a replacement; null for a new seat (chosen at the offering)
			'perusahaan' => $pick($talentRequest->kode_perusahaan, $talentRequest->perusahaan_nama),
			'tanggal_dibutuhkan' => $talentRequest->tanggal_dibutuhkan,
			'kategori_kebutuhan' => $talentRequest->kategori_kebutuhan,
			'alasan_permohonan' => $talentRequest->alasan_permohonan,
			'jumlah_kebutuhan' => (int) $talentRequest->jumlah_kebutuhan,
			'approvals' => ['approved' => (int) $talentRequest->approved_count, 'required' => (int) ($talentRequest->required_count ?? self::REQUIRED_APPROVALS)],
			'approvers' => ($approvers ?? collect())->map(fn($a) => ['nik' => $a->nik, 'nama' => $a->nama, 'approved_at' => $a->approved_at])->values()->all(),
			'canceled_at' => $talentRequest->canceled_at,
			// the recruiter's cancel; null for an approver's rejection in MSS, which has no reason
			'cancellation' => $talentRequest->kode_alasan_cancel === null ? null : [
				'alasan' => $pick($talentRequest->kode_alasan_cancel, $talentRequest->alasan_cancel_nama),
				'catatan' => $talentRequest->catatan_cancel,
				'oleh' => $talentRequest->canceled_by === null ? null : ['nik' => $talentRequest->canceled_by, 'nama' => HrisPeople::name($talentRequest->canceled_by)],
			],
			// rejected in MSS: who cancelled the pending PTK (an approver there) and when; null otherwise
			'rejection' => $talentRequest->status === 'rejected' ? [
				'oleh' => $talentRequest->canceled_by === null ? null : ['nik' => $talentRequest->canceled_by, 'nama' => HrisPeople::name($talentRequest->canceled_by)],
				'at' => $talentRequest->canceled_at,
			] : null,
			'closed_at' => $talentRequest->closed_at,
			'verification' => self::verification($talentRequest),
			'od' => self::od($talentRequest),
			'recruiter' => $talentRequest->nik_recruiter === null ? null : [
				'nik' => $talentRequest->nik_recruiter, 'nama' => HrisPeople::name($talentRequest->nik_recruiter),
				'assigned_at' => $talentRequest->assigned_at,
				'assigned_by' => $talentRequest->assigned_by === null ? null : ['nik' => $talentRequest->assigned_by, 'nama' => HrisPeople::name($talentRequest->assigned_by)],
			],
			'tipe_karyawan' => $pick($talentRequest->kode_tipe_karyawan, $talentRequest->tipe_karyawan_nama),
			// the job level group of the PTK's structure slot (mst_grup_tingkat_jabatan)
			'grup_tingkat_jabatan' => $pick($talentRequest->grup_jabatan_kode ?? null, $talentRequest->grup_jabatan_nama ?? null),
			'tanggal_posting' => self::postingDate($talentRequest),
			'vacancy' => $talentRequest->vacancy_id === null ? null : self::vacancy($talentRequest),
			'created_at' => $talentRequest->created_at,
		];
	}

	/**
	 * The verification between the approvers in MSS and OD: {status: not_yet|waiting|verified|rejected, oleh {nik, nama}, at, catatan,
	 * verifiers [{nik, nama}]}. verifiers = who may do it today (PTK Verification of HRIS), only while it is not decided. null when the
	 * PTK needs none, or when it ended before anyone decided.
	 */
	public static function verification(object $talentRequest): ?array
	{
		if (!$talentRequest->verified_required) return null;
		$status = $talentRequest->verified_status;
		if ($status === null && !in_array($talentRequest->status, ['waiting_approval', 'waiting_verification'], true)) return null;
		$person = fn($nik) => ['nik' => (string) $nik, 'nama' => HrisPeople::name($nik)];

		return [
			'status' => $status ?? ($talentRequest->status === 'waiting_verification' ? 'waiting' : 'not_yet'),
			'oleh' => $talentRequest->verified_by === null ? null : $person($talentRequest->verified_by),
			'at' => $talentRequest->verified_at,
			'catatan' => $talentRequest->verified_catatan,
			'verifiers' => $status !== null ? [] : array_map($person, TalentRequestVerifier::forScreen()[(string) $talentRequest->lokasi_kode] ?? []),
		];
	}

	/**
	 * OD's verification of the PTK: {status: waiting|verified|rejected, oleh {nik, nama}, at, catatan}. null while the PTK still waits
	 * for its approvers (and verification) in MSS, or when it ended before OD decided (rejected by an approver, cancelled).
	 */
	public static function od(object $talentRequest): ?array
	{
		$status = $talentRequest->od_status ?? null;
		if ($status === null) {
			return $talentRequest->status === 'waiting_od' ? ['status' => 'waiting', 'oleh' => null, 'at' => null, 'catatan' => null] : null;
		}

		return [
			'status' => $status,
			'oleh' => $talentRequest->od_by === null ? null : ['nik' => $talentRequest->od_by, 'nama' => HrisPeople::name($talentRequest->od_by)],
			'at' => $talentRequest->od_at,
			'catatan' => $talentRequest->od_catatan,
		];
	}

	/**
	 * One PTK row plus the form fields (as the requester filed them) and the job description and requirements of its position
	 * (the detail, create, recruiter, post and edit responses). The three texts are the PTK's own; uraian_pekerjaan is the
	 * live master, which they were prefilled from.
	 */
	public static function detail(object $talentRequest, ?Collection $approvers): array
	{
		return [
			...self::row($talentRequest, $approvers),
			...self::formFields($talentRequest),
			// the logged-in user may correct the flags (same rule as PATCH /talent-requests/{kode}/flags)
			'can_edit_flags' => !in_array($talentRequest->status, ['posted', ...self::FINISHED], true)
				&& OfferingRoles::isTalentManagementManager(request()->attributes->get('nik')),
			'uraian_pekerjaan' => self::uraian([$talentRequest->posisi_kode])[$talentRequest->posisi_kode] ?? [],
			// HR's choice on the PTK (null = none: the recruiter's template, else the default); changeable while waiting_approval
			'kode_recruitment_template' => $talentRequest->kode_recruitment_template,
			'can_edit_template' => $talentRequest->status === 'waiting_approval',
			// the process candidates of the PTK get when picked (read-only)
			'recruitment_process' => self::template($talentRequest->kode)?->process(),
		];
	}

	/** The PTK form's fields (sections A to C) that the row does not carry already; null / empty when the PTK was filed before them. */
	private static function formFields(object $r): array
	{
		$flag = fn($value) => $value === null ? null : (bool) $value;
		$languages = DB::table((new TrnTalentRequestBahasaModel)->getTable())->where('kode_talent_request', $r->kode)->orderBy('id')
			->get(['bahasa', 'level_tertulis', 'level_lisan'])->map(fn($row) => (array) $row)->all();

		return [
			'durasi_bulan' => $r->durasi_bulan === null ? null : (int) $r->durasi_bulan,
			'alasan_kebutuhan' => $r->alasan_kebutuhan,
			'digantikan' => $r->nik_digantikan === null ? null : ['nik' => $r->nik_digantikan, 'nama' => HrisPeople::name($r->nik_digantikan)],
			'keterangan_penggantian' => $r->keterangan_penggantian,
			'tanggal_terakhir_bekerja' => $r->tanggal_terakhir_bekerja,
			'is_dianggarkan' => $flag($r->is_dianggarkan),
			'deskripsi_pekerjaan' => $r->deskripsi_pekerjaan,
			'kompetensi_wajib' => $r->kompetensi_wajib,
			'kompetensi_tambahan' => $r->kompetensi_tambahan,
			'pendidikan_minimum' => $r->pendidikan_minimum,
			'jurusan' => $r->jurusan,
			'pengalaman_minimum_tahun' => $r->pengalaman_minimum_tahun === null ? null : (float) $r->pengalaman_minimum_tahun,
			'status_pernikahan' => $r->status_pernikahan,
			'usia_min' => $r->usia_min === null ? null : (int) $r->usia_min,
			'usia_maks' => $r->usia_maks === null ? null : (int) $r->usia_maks,
			'bahasa' => $languages,
			'preferensi_industri' => $r->preferensi_industri,
			'preferensi_wilayah' => $r->preferensi_wilayah,
			'preferensi_perusahaan_universitas' => $r->preferensi_perusahaan_universitas,
			'informasi_lain' => $r->informasi_lain,
		];
	}

	/** The position (hr_master.mst_posisi.kode) of an org-structure slot, or null when the slot or its position is missing. */
	public static function positionOfSlot(int $slot): ?string
	{
		$s = HrisOrg::slot($slot);

		return $s && $s['position_id'] !== null ? $s['position_code'] : null;
	}

	/**
	 * The starting text of the PTK form for a position, built from the master rows (mst_posisi_detail) and meant to be edited by
	 * the requester: the job description is deskripsiFromMaster(); the must-have competencies are the general, core, managerial
	 * and technical requirements, the nice-to-have the certifications. Each requirement column is a block headed by its label, the
	 * rows of the position joined by a new line in id order; empty columns are left out. A null text when the master has none.
	 */
	public static function prefill(?string $kodePosisi): array
	{
		$rows = self::uraian([$kodePosisi])[$kodePosisi] ?? [];
		$block = function (array $columns) use ($rows): ?string {
			$blocks = [];
			foreach ($columns as $column => $label) {
				$lines = array_filter(array_map(fn($row) => trim((string) $row[$column]), $rows), fn($text) => $text !== '');
				if ($lines) $blocks[] = $label . ":\n" . implode("\n", $lines);
			}

			return $blocks ? implode("\n\n", $blocks) : null;
		};

		return [
			'deskripsi_pekerjaan' => self::deskripsiFromMaster($kodePosisi),
			'kompetensi_wajib' => $block(['job_req_general' => 'General', 'job_req_core' => 'Core', 'job_req_managerial' => 'Managerial', 'job_req_teknikal' => 'Teknikal']),
			'kompetensi_tambahan' => $block(['job_req_sertifikasi' => 'Sertifikasi']),
			'uraian_pekerjaan' => $rows,
		];
	}

	/**
	 * The company of employee $nik on $date (their company history row covering that day, else their latest one): what a
	 * replacement PTK keeps as kode_perusahaan. null when they have no company history.
	 */
	public static function companyOf(?string $nik, ?string $date = null): ?string
	{
		if (!$nik) return null;
		// full-api (12-12-2026): HRIS keeps the employee's company of today only (API v1 employees, company_code; no history per date
		// yet), which is what LegacySync copied to trn_riwayat_detail_perusahaan
		$company = HrisPeople::find($nik)?->api['company_code'] ?? null;

		return $company === null || $company === '' ? null : (string) $company;
	}

	/**
	 * The slot a replacement PTK is for: the slot the person leaving holds today. Returns [slot id, null], or [null, error message]
	 * when the person holds none, or several and $chosen (the slot the FE sent) is missing or not one of them.
	 */
	public static function replacementSlot(string $nik, ?int $chosen): array
	{
		$slots = OrgChain::slotsOf($nik);
		if (!$slots) return [null, "$nik holds no position today, so there is no slot to file the replacement for."];
		if ($chosen !== null) {
			return in_array($chosen, $slots, true) ? [$chosen, null] : [null, "$nik does not hold slot $chosen."];
		}

		return count($slots) === 1 ? [$slots[0], null]
			: [null, "$nik holds several positions: send id_struktur_organisasi_detail, one of " . implode(', ', $slots) . '.'];
	}

	/**
	 * The company whose rule (TalentRequestRule) applies to a PTK for a slot. This project has no requester, so it is the
	 * company of the person the slot reports to: the first holder (by NIK) of the nearest slot above it that someone holds today.
	 * Null when nobody above holds a slot or the holder has no company (the defaults then apply).
	 */
	public static function ruleCompanyFor(int $slot): ?string
	{
		$chain = OrgChain::climb(OrgChain::parentMap(), $slot, 50);
		$holders = collect(OrgChain::holdersOf(array_values($chain)))->groupBy('slot');
		foreach ($chain as $above) {
			$first = $holders->get($above, collect())->first();
			if ($first) return self::companyOf($first['nik']);
		}

		return null;
	}

	/**
	 * Who may approve a PTK for a slot, by the company rule ([count] people, [levels_above] grade-group letters above the
	 * requester): the same choice as api-employee-self-service (talentRequestApprovers), which approves. There is no requester
	 * here, so the slot's parent stands in for the requester's node: its group is the reference and the chain starts above it.
	 * [{nik, id_struktur_organisasi_detail}], nearest first, one entry per NIK. Empty when nobody is eligible.
	 */
	public static function approversFor(int $slot, int $count, int $levels_above): array
	{
		$chain = OrgChain::climb(OrgChain::parentMap(), $slot, 50);
		$requesterNode = $chain[1] ?? null;
		if ($requesterNode === null) return [];

		$above = array_values(array_slice($chain, 1, null, true));
		$groups = [];
		foreach ($chain as $id) $groups[$id] = HrisOrg::slot((int) $id)['job_level_group_code'] ?? null;
		$holders = collect(OrgChain::holdersOf($above))->groupBy('slot');

		$nodes = array_map(fn($id) => [
			'id' => $id,
			'grup' => (string) ($groups[$id] ?? ''),
			'holders' => $holders->get($id, collect())->pluck('nik')->all(),
		], $above);

		$picked = TalentRequestApproverPicker::pick((string) ($groups[$requesterNode] ?? ''), $nodes, $count, $levels_above);

		return array_map(fn($a) => ['nik' => $a['nik'], 'id_struktur_organisasi_detail' => $a['id_so_detail']], $picked);
	}

	/**
	 * The recruitment template a PTK's candidates get when picked: the one HR chose on the PTK, else its recruiter's, else the
	 * default (MstRecruitmentTemplateModel::forTalentRequest). Null when none applies.
	 */
	public static function template(string $kode): ?MstRecruitmentTemplateModel
	{
		return MstRecruitmentTemplateModel::forTalentRequest(
			DB::table(self::table())->where('kode', $kode)->value('kode_recruitment_template'),
			TrnJobVacancyModel::where('kode_talent_request', $kode)->value('nik_recruiter'),
		);
	}

	/**
	 * The recruitment template a PTK's candidates get, short: {kode, nama, steps: [{tahapan, urutan}]} (the PTK's own choice,
	 * else its recruiter's template, else the default), or null. For the step cards of Recruitment Process.
	 *
	 * @param array<int, string> $kodes
	 * @return array<string, ?array<string, mixed>>
	 */
	public static function templatesOf(array $kodes): array
	{
		$cache = [];
		$out = [];
		foreach ($kodes as $kode) {
			$template = self::template($kode);
			if (!$template) {
				$out[$kode] = null;
				continue;
			}
			$out[$kode] = $cache[$template->kode] ??= [
				'kode' => $template->kode,
				'nama' => $template->nama,
				'steps' => $template->steps()->get(['tahapan', 'urutan'])
					->map(fn($s) => ['tahapan' => is_object($s->tahapan) ? $s->tahapan->value : $s->tahapan, 'urutan' => (int) $s->urutan])->values()->all(),
			];
		}

		return $out;
	}

	/**
	 * The code of a PTK of the slot that is still waiting for approval or verification in MSS (not cancelled), or null.
	 * Only a PTK whose kind of hire takes a seat (mst_tipe_karyawan.check_so = 1) counts: one outside the structure budget sits on
	 * a position node but takes no seat, so it never blocks a PTK of the slot.
	 */
	public static function pendingOnSlot(int $slot): ?string
	{
		return DB::table(self::table() . ' as r')
			->joinSub(SqlRows::master('mst_tipe_karyawan', ['kode', 'check_so']), 'tks', 'tks.kode', '=', 'r.kode_tipe_karyawan')
			->where('tks.check_so', 1)
			->where('r.id_struktur_organisasi_detail', $slot)->whereNull('r.canceled_at')
			->whereRaw('((' . self::approvedCountSql() . ') < ' . self::requiredCountSql() . ' OR ' . self::VERIFY_SQL . ')')
			->orderBy('r.kode')->value('r.kode');
	}

	/**
	 * The job description and requirements of positions, from hr_master.mst_posisi_detail: [kode_posisi => rows in id order],
	 * each row with the master's own column names and text as it is. A position with no rows is not in the result.
	 */
	public static function uraian(array $kodePosisi): array
	{
		$kodePosisi = array_values(array_unique(array_filter($kodePosisi)));
		if (!$kodePosisi) return [];

		// full-api (12-12-2026): the HRIS job title master (API v1 job-titles), one row per position, mapped as api-employee-self-service
		// fills its mst_posisi_detail (HrisCacheSync): main_desc = jd_purpose, job_desc = jd_resp, job_req_general = js_skill,
		// job_req_sertifikasi = js_cert, the others empty (id = null: HRIS gives no row id)
		$out = [];
		foreach (HrisMasters::pluck('mst_posisi', $kodePosisi, 'kode') as $kode => $_) {
			$p = HrisMasters::find('mst_posisi', $kode);
			$out[$kode] = [['id' => null, 'main_desc' => $p->jd_purpose ?? null, 'job_desc' => $p->jd_resp ?? null, 'job_req_general' => $p->js_skill ?? null,
				'job_req_core' => null, 'job_req_managerial' => null, 'job_req_teknikal' => null, 'job_req_sertifikasi' => $p->js_cert ?? null]];
		}

		return $out;
	}

	/**
	 * The starting description of a vacancy: the position's text from the master, then the PTK's own tasks ("Tugas tambahan:"
	 * from the requester's job description) when there are any; the PTK's text alone when the master has none (a new
	 * position); null when both are empty. PTK lines the master already has are left out (ESS pre-fills the PTK tasks from the
	 * master), so the same task is never listed twice.
	 */
	public static function deskripsiForVacancy(?string $kodePosisi, ?string $deskripsiPekerjaan): ?string
	{
		$master = self::deskripsiFromMaster($kodePosisi);
		$own = trim((string) $deskripsiPekerjaan);
		if ($own === '') return $master;
		if ($master === null) return $own;

		$known = array_flip(array_map([self::class, 'taskKey'], preg_split('/\R/', $master)));
		$extra = array_filter(preg_split('/\R/', $own), fn($line) => trim($line) !== '' && !isset($known[self::taskKey($line)]));

		return $extra ? $master . "\n\nTugas tambahan:\n" . implode("\n", $extra) : $master;
	}

	/** A task line compared without its list marker ("1.", "-", "•"), case and extra spaces. */
	private static function taskKey(string $line): string
	{
		return mb_strtolower(preg_replace('/\s+/', ' ', trim(preg_replace('/^\s*([-•*·]|\d+[.)])\s*/u', '', $line))));
	}

	/**
	 * The starting text of a vacancy's description: for each master row of the position, its main description then its job
	 * description (blank parts left out), rows separated by a blank line. Null when the position has none.
	 */
	public static function deskripsiFromMaster(?string $kodePosisi): ?string
	{
		$blocks = [];
		foreach (self::uraian([$kodePosisi])[$kodePosisi] ?? [] as $row) {
			$parts = array_filter([trim((string) $row['main_desc']), trim((string) $row['job_desc'])], fn($part) => $part !== '');
			if ($parts) $blocks[] = implode("\n", $parts);
		}

		return $blocks ? implode("\n\n", $blocks) : null;
	}

	/** The day the vacancy was posted to the recruitment web (Y-m-d), null until HR posts it. */
	public static function postingDate(object $talentRequest): ?string
	{
		return $talentRequest->posted_at === null ? null : substr($talentRequest->posted_at, 0, 10);
	}

	/** The vacancy part of a row. aktif = posted, not cancelled in ESS and today inside the posting window. */
	public static function vacancy(object $talentRequest): array
	{
		return [
			'job_id' => $talentRequest->job_id,
			'kode_perusahaan' => $talentRequest->kode_perusahaan,
			'tanggal_aktif' => $talentRequest->tanggal_aktif,
			'tanggal_nonaktif' => $talentRequest->tanggal_nonaktif,
			'deskripsi' => $talentRequest->deskripsi,
			'posted_at' => $talentRequest->posted_at,
			'aktif' => self::isActive($talentRequest),
		];
	}

	public static function isActive(object $talentRequest): bool
	{
		if ($talentRequest->posted_at === null || $talentRequest->canceled_at !== null || $talentRequest->closed_at !== null) return false;

		$today = now(resolve('app_timezone'))->toDateString();

		return $talentRequest->tanggal_aktif <= $today && $today <= $talentRequest->tanggal_nonaktif;
	}

	/**
	 * Applicants and candidates per PTK: [kode => [applicants, not_reviewed, shortlisted, in_process, hired, failed, withdrawn]].
	 * not_reviewed = applicants nobody marked as read; shortlisted = still waiting to be picked (not picked, not in the pool);
	 * hired = candidates who completed every step.
	 */
	public static function counts(array $kodes): array
	{
		if (!$kodes) return [];

		$applied = (new TrnAppliedCandidateModel)->getTable();
		$candidate = (new TrnCandidateModel)->getTable();
		$applicants = DB::table("$applied as a")->whereIn('a.kode_talent_request', $kodes)->groupBy('a.kode_talent_request')
			->selectRaw('a.kode_talent_request AS kode, COUNT(*) AS total, SUM(a.reviewed_at IS NULL) AS not_reviewed,'
				. " SUM(a.status = 'shortlisted' AND a.kode_talent_pool IS NULL AND NOT EXISTS (SELECT 1 FROM $candidate c WHERE c.kode_applied_candidate = a.kode)) AS shortlisted")
			->get()->keyBy('kode');
		$candidates = DB::table($candidate)->whereIn('kode_talent_request', $kodes)->groupBy('kode_talent_request', 'status_rekrutmen')
			->selectRaw('kode_talent_request AS kode, status_rekrutmen AS s, COUNT(*) AS total')->get()->groupBy('kode');

		return collect($kodes)->mapWithKeys(function ($kode) use ($applicants, $candidates) {
			$a = $applicants->get($kode);
			$c = ($candidates->get($kode) ?? collect())->pluck('total', 's');

			return [$kode => [
				'applicants' => (int) ($a->total ?? 0),
				'not_reviewed' => (int) ($a->not_reviewed ?? 0),
				'shortlisted' => (int) ($a->shortlisted ?? 0),
				'in_process' => (int) ($c['in_process'] ?? 0),
				'hired' => (int) ($c['completed'] ?? 0),
				'failed' => (int) ($c['failed'] ?? 0),
				'withdrawn' => (int) ($c['withdrawn'] ?? 0),
			]];
		})->all();
	}

	/** Companies HR may pick for the PTK's location (trn_detail_perusahaan), with their group company and business unit. */
	public static function companies(?string $kodeLokasi): array
	{
		if ($kodeLokasi === null) return [];

		// full-api (12-12-2026): HRIS company locations and companies (API v1), no hr_master / hr_transaksi
		$out = [];
		foreach (HrisMasters::rows('trn_detail_perusahaan') as $dp) {
			if ((string) $dp->kode_lokasi !== $kodeLokasi) continue;
			$p = HrisMasters::find('mst_perusahaan', $dp->kode_perusahaan);
			if (!$p || (int) $p->aktif !== 1 || isset($out[$p->kode])) continue;
			$g = HrisMasters::find('mst_grup_bisnis', $p->kode_grup_bisnis ?? null);
			$out[$p->kode] = ['kode' => $p->kode, 'nama' => $p->nama, 'inisial' => $p->inisial, 'kode_grup_bisnis' => $p->kode_grup_bisnis ?? null,
				'nama_grup_bisnis' => $g?->nama, 'kode_unit_bisnis' => $g ? (string) ($g->kode_unit_bisnis ?? '') : null, 'nama_unit_bisnis' => HrisMasters::value('mst_unit_bisnis', $g->kode_unit_bisnis ?? null)];
		}
		usort($out, fn($a, $b) => strcasecmp((string) $a['nama'], (string) $b['nama']));

		return array_values($out);
	}
}
