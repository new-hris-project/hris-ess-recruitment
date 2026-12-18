<?php

namespace App\Services;

use App\Support\AfterResponse;
use App\Support\HrisApi;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mobil Pool (the user, 18-12-2026): a company car of a location, asked for on a business trip or on its own from the menu
 * Mobil Pool (no approval). Office Management processes it in HRIS (picks the cars, one description each, or rejects it).
 * A request of a trip reaches OM once the superior approved the trip; a canceled or rejected trip cancels it (read, not written).
 * Keep the status rules the same as hris-backend App\Services\MobilPoolService.
 */
class MobilPoolService
{
	/** OM gets an email of a new request (HRIS User Group: Approve of menu Mobil Pool Request) */
	public const OM_EMAIL_KEY = 'hris_web.om.ess_mobil_pool_request.send_email';

	/** the status as everybody sees it: a request of a canceled or rejected trip is canceled */
	public const STATUS_SQL = "CASE WHEN p.status IN ('pending','approved') AND d.id IS NOT NULL AND (d.canceled_at IS NOT NULL OR d.rejected_at IS NOT NULL) THEN 'canceled' ELSE p.status END";

	public function __construct(private string $nik) {}

	private static function db()
	{
		return DB::connection('ess_transaction');
	}

	/** the cars (ess_master, by its full name as the other ESS masters; read on their own, never joined with ess_transaction) */
	private static function cars()
	{
		return DB::table(resolve('db_prefix') . resolve('db_ess_mst') . 'mst_mobil_pool');
	}

	/** the locations that have an active pool car, with their names and cities from HRIS */
	public static function locations(): array
	{
		$rows = self::cars()->where('active', 1)->groupBy('kode_lokasi')
			->selectRaw('kode_lokasi, COUNT(*) n')->pluck('n', 'kode_lokasi')->all();
		if (!$rows) {
			return [];
		}
		$names = [];
		foreach (HrisApi::masterRecords('locations', array_map('strval', array_keys($rows))) as $r) {
			$names[(string) ($r['code'] ?? '')] = $r;
		}
		$out = [];
		foreach ($rows as $code => $n) {
			$r = $names[(string) $code] ?? null;
			$out[] = ['kode_lokasi' => (string) $code, 'nama_lokasi' => $r['name'] ?? (string) $code,
				'kode_kota' => $r['attributes']['kode_kota'] ?? null, 'jumlah_mobil' => (int) $n];
		}
		usort($out, fn ($a, $b) => strcmp($a['nama_lokasi'], $b['nama_lokasi']));

		return $out;
	}

	/**
	 * What the form needs: the locations and the one to start with. A trip starts with the office in the city the trip goes to
	 * (the user, 18-12-2026, choice A), else the employee's own work location; either only when it has pool cars.
	 */
	public function form(?string $idDinas): array
	{
		$locations = self::locations();
		$codes = array_column($locations, 'kode_lokasi');
		$default = null;
		$trip = null;
		if ($idDinas) {
			$trip = $this->trip($idDinas);
			$cities = self::db()->table('trn_dinas_destination')->where('id_dinas', $idDinas)->whereNull('canceled_at')->orderBy('seq')->pluck('destination_city')
				->map(fn ($c) => (string) $c)->all();
			foreach ($cities as $city) {
				foreach ($locations as $l) {
					if ($default === null && (string) $l['kode_kota'] === $city && $city !== (string) $trip->origin_city) {
						$default = $l['kode_lokasi'];
					}
				}
			}
		}
		if ($default === null) {
			try {
				$own = (string) (HrisApi::get('employees/' . rawurlencode($this->nik))['data']['location_code'] ?? '');
			} catch (Throwable) {
				$own = '';
			}
			$default = in_array($own, $codes, true) ? $own : null;
		}

		return ['locations' => $locations, 'default_lokasi' => $default,
			'trip' => $trip ? ['id' => $trip->id, 'start_date' => (string) $trip->start_date, 'end_date' => (string) $trip->end_date, 'approved' => (bool) $trip->approved_at] : null];
	}

	/** the requests of the employee: from the menu (no trip), or those of one trip */
	public function list(?string $idDinas, ?string $status = null): array
	{
		$q = $this->query();
		if ($idDinas) {
			$this->trip($idDinas, false);
			$q->where('p.id_dinas', $idDinas);
		} else {
			$q->whereNull('p.id_dinas')->where('p.nik', $this->nik);
		}
		if ($status) {
			$q->whereRaw(self::STATUS_SQL . ' = ?', [$status]);
		}

		return self::present($q->orderByDesc('p.tanggal')->orderByDesc('p.jam_mulai')->orderByDesc('p.id')->limit(200)->get()->all());
	}

	public function detail(int $id): array
	{
		return self::present([$this->mine($id)])[0];
	}

	public function create(array $in, ?string $idDinas): array
	{
		$trip = $idDinas ? $this->trip($idDinas) : null;
		$v = $this->check($in, $trip);
		$now = Carbon::now()->format('Y-m-d H:i:s');
		$id = self::db()->table('trn_mobil_pool')->insertGetId($v + ['id_dinas' => $trip?->id, 'nik' => $this->nik, 'status' => 'pending',
			'created_at' => $now, 'updated_at' => $now, 'created_by' => $this->nik, 'updated_by' => $this->nik]);
		$row = $this->detail($id);
		// on its own it goes to OM at once; a trip's request waits for the superior, so OM is told when the trip is approved
		if (!$trip || $trip->approved_at) {
			self::tellOm('New Mobil Pool request', self::text($row) . ' is waiting for Office Management.');
		}

		return $row;
	}

	public function cancel(int $id): array
	{
		$p = $this->mine($id);
		if (!in_array($p->status_now, ['pending', 'approved'], true)) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_not_cancelable'));
		}
		if (Carbon::parse($p->tanggal . ' ' . $p->jam_mulai)->isPast()) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_started'));
		}
		$now = Carbon::now()->format('Y-m-d H:i:s');
		self::db()->table('trn_mobil_pool')->where('id', $id)->whereIn('status', ['pending', 'approved'])
			->update(['status' => 'canceled', 'canceled_at' => $now, 'canceled_by' => $this->nik, 'updated_at' => $now, 'updated_by' => $this->nik]);
		$row = $this->detail($id);
		self::tellOm('Mobil Pool request canceled', self::text($row) . ' was canceled by the requester.');

		return $row;
	}

	/** the request of a trip that was just approved by the superior: OM is told now (DinasNotificationService::approved) */
	public static function trip_approved(string $idDinas): void
	{
		try {
			$n = self::db()->table('trn_mobil_pool')->where('id_dinas', $idDinas)->where('status', 'pending')->count();
			if ($n > 0) {
				self::tellOm('New Mobil Pool request', 'Business trip ' . $idDinas . ' is approved and has ' . $n . ' Mobil Pool request(s) waiting for Office Management.');
			}
		} catch (Throwable $e) {
			Log::error('Mobil Pool notice failed', ['id_dinas' => $idDinas, 'error' => $e->getMessage()]);
		}
	}

	private static function tellOm(string $subject, string $text): void
	{
		AfterResponse::run(function () use ($subject, $text): void {
			try {
				$om = app(AccessKeyService::class)->holders(self::OM_EMAIL_KEY);
				if ($om) {
					(new StaffEmailService())->send($om, $subject, $text, [], ['source' => 'mobil_pool']);
				}
			} catch (Throwable $e) {
				Log::error('Mobil Pool email failed', ['error' => $e->getMessage()]);
			}
		});
	}

	private static function text(array $r): string
	{
		return 'Mobil Pool request #' . $r['id'] . ' (' . $r['nama_lokasi'] . ', ' . Carbon::parse($r['tanggal'])->format('d-m-Y') . ' '
			. $r['jam_mulai'] . '-' . $r['jam_selesai'] . ', ' . $r['jumlah_mobil'] . ' car(s))';
	}

	/** @return array<string, mixed> the values to save */
	private function check(array $in, ?object $trip): array
	{
		$s = fn ($k) => trim((string) ($in[$k] ?? ''));
		$v = ['kode_lokasi' => $s('kode_lokasi'), 'tanggal' => $s('tanggal'), 'jam_mulai' => $s('jam_mulai'), 'jam_selesai' => $s('jam_selesai'),
			'tujuan' => $s('tujuan'), 'jumlah_penumpang' => $s('jumlah_penumpang'), 'jumlah_mobil' => $s('jumlah_mobil')];
		$locations = self::locations();
		$here = collect($locations)->firstWhere('kode_lokasi', $v['kode_lokasi']);
		if (!$here) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_location'));
		}
		if (!preg_match('/^\d{4}-\d\d-\d\d$/', $v['tanggal']) || !checkdate((int) substr($v['tanggal'], 5, 2), (int) substr($v['tanggal'], 8, 2), (int) substr($v['tanggal'], 0, 4))) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_date'));
		}
		foreach (['jam_mulai', 'jam_selesai'] as $k) {
			if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:00)?$/', $v[$k])) {
				throw new MobilPoolRefusal(__('domain.mobil_pool_time'));
			}
			$v[$k] = substr($v[$k], 0, 5);
		}
		if ($v['jam_selesai'] <= $v['jam_mulai']) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_time_order'));
		}
		if (Carbon::parse($v['tanggal'] . ' ' . $v['jam_mulai'])->isPast()) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_past'));
		}
		if ($trip && ($v['tanggal'] < (string) $trip->start_date || $v['tanggal'] > (string) $trip->end_date)) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_outside_trip', ['from' => Carbon::parse($trip->start_date)->format('d-m-Y'), 'to' => Carbon::parse($trip->end_date)->format('d-m-Y')]));
		}
		if ($v['tujuan'] === '' || mb_strlen($v['tujuan']) > 255) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_destination'));
		}
		if (!ctype_digit($v['jumlah_penumpang']) || (int) $v['jumlah_penumpang'] < 1 || (int) $v['jumlah_penumpang'] > 999) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_passengers'));
		}
		if (!ctype_digit($v['jumlah_mobil']) || (int) $v['jumlah_mobil'] < 1 || (int) $v['jumlah_mobil'] > $here['jumlah_mobil']) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_cars', ['max' => $here['jumlah_mobil']]));
		}
		$v['jumlah_penumpang'] = (int) $v['jumlah_penumpang'];
		$v['jumlah_mobil'] = (int) $v['jumlah_mobil'];

		return $v;
	}

	/** a trip of the employee (traveller or requester) that is still going on */
	private function trip(string $id, bool $open = true): object
	{
		$t = self::db()->table('trn_dinas_new')->where('id', $id)->first();
		if (!$t || ((string) $t->nik !== $this->nik && (string) $t->created_by !== $this->nik)) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_trip_not_found'), 404);
		}
		if ($open && ($t->canceled_at || $t->rejected_at || $t->finished_at || $t->kode_candidate)) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_trip_closed'));
		}

		return $t;
	}

	private function query()
	{
		return self::db()->table('trn_mobil_pool as p')->leftJoin('trn_dinas_new as d', 'd.id', '=', 'p.id_dinas')
			->select('p.*', 'd.approved_at as trip_approved_at')->selectRaw(self::STATUS_SQL . ' as status_now');
	}

	private function mine(int $id): object
	{
		$p = $this->query()->where('p.id', $id)->first();
		if (!$p || ((string) $p->nik !== $this->nik && !($p->id_dinas && self::db()->table('trn_dinas_new')->where('id', $p->id_dinas)
			->where(fn ($w) => $w->where('nik', $this->nik)->orWhere('created_by', $this->nik))->exists()))) {
			throw new MobilPoolRefusal(__('domain.mobil_pool_not_found'), 404);
		}

		return $p;
	}

	/** rows for the app: the location name, the cars OM picked (type, plate, description) */
	public static function present(array $rows): array
	{
		if (!$rows) {
			return [];
		}
		// two queries, no join across databases (full-api rule)
		$units = self::db()->table('trn_mobil_pool_unit')->whereIn('id_mobil_pool', array_map(fn ($r) => $r->id, $rows))->orderBy('id')
			->get(['id_mobil_pool', 'kode_mobil', 'deskripsi']);
		$cars = self::cars()->whereIn('kode', $units->pluck('kode_mobil')->unique()->all())->get(['kode', 'tipe_kendaraan', 'plat_nomor'])->keyBy('kode');
		$units = $units->map(fn ($u) => (object) ['id_mobil_pool' => $u->id_mobil_pool, 'kode_mobil' => $u->kode_mobil, 'deskripsi' => $u->deskripsi,
			'tipe_kendaraan' => $cars[$u->kode_mobil]->tipe_kendaraan ?? null, 'plat_nomor' => $cars[$u->kode_mobil]->plat_nomor ?? null])->groupBy('id_mobil_pool');
		try {
			$names = collect(HrisApi::masterRecords('locations', array_values(array_unique(array_map(fn ($r) => (string) $r->kode_lokasi, $rows)))))
				->mapWithKeys(fn ($r) => [(string) ($r['code'] ?? '') => $r['name'] ?? null])->all();
		} catch (Throwable) {
			$names = [];
		}

		return array_map(fn ($r) => [
			'id' => (int) $r->id, 'id_dinas' => $r->id_dinas, 'nik' => $r->nik, 'kode_lokasi' => $r->kode_lokasi, 'nama_lokasi' => $names[(string) $r->kode_lokasi] ?? $r->kode_lokasi,
			'tanggal' => (string) $r->tanggal, 'jam_mulai' => substr((string) $r->jam_mulai, 0, 5), 'jam_selesai' => substr((string) $r->jam_selesai, 0, 5),
			'tujuan' => $r->tujuan, 'jumlah_penumpang' => (int) $r->jumlah_penumpang, 'jumlah_mobil' => (int) $r->jumlah_mobil,
			// waiting_trip: a trip's request is not with OM until the superior approves the trip
			'status' => $r->status_now, 'waiting_trip' => $r->status_now === 'pending' && $r->id_dinas !== null && !$r->trip_approved_at,
			'alasan_tolak' => $r->alasan_tolak, 'diproses_at' => $r->diproses_at, 'canceled_at' => $r->canceled_at, 'created_at' => $r->created_at,
			'mobil' => ($units[$r->id] ?? collect())->map(fn ($u) => ['kode' => $u->kode_mobil, 'tipe_kendaraan' => $u->tipe_kendaraan, 'plat_nomor' => $u->plat_nomor, 'deskripsi' => $u->deskripsi])->values()->all(),
		], $rows);
	}
}
