<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The positions HRIS may file a PTK for (Add PTK of Employee Request; the user, 17-12-2026): vacant ones that nobody above them in
 * the structure can request in MSS, e.g. a G position without an H superior. Every other position is requested by its superior in
 * MSS. Also who approves a PTK of a slot. Who may request and who approves follow PTK Rule (TalentRequestRule) the same way as
 * api-employee-self-service (MSSController: requestNodes, vacantNodes, talentRequestApprovers): change both together.
 */
class TalentRequestSlots
{
	/** @var array<int, list<string>>|null slot => NIKs holding it today who still work here */
	private static ?array $holders = null;

	/**
	 * The vacant positions without a superior who can request them, by department then position.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function requestable(?string $search = null): array
	{
		$today = now(resolve('app_timezone'))->toDateString();
		$slots = OrgSlots::all()->filter(fn($s) => $s->end_date === null || $s->end_date >= $today);
		if (trim((string) $search) !== '') $slots = OrgSlots::search($slots, trim((string) $search));
		$open = self::openPtks();
		$out = [];
		foreach ($slots as $id => $slot) {
			if (self::free($id, $open) < 1 || self::requester($id) !== null) continue;
			$s = HrisOrg::slot($id);
			$pick = fn($code, $name) => $code ? ['kode' => $code, 'nama' => $name] : null;
			$out[] = [
				'id_struktur_organisasi_detail' => $id,
				'posisi' => $pick($s['job_title_code'] ?? $s['position_code'] ?? null, $slot->nama),
				'department' => $pick($s['department_code'], $slot->department),
				'lokasi' => $pick($s['location_code'] ?? null, HrisMasters::value('mst_lokasi', $s['location_code'] ?? null)),
				'kode_group_tingkat_jabatan' => $s['job_level_group_code'],
				'kosong' => self::free($id, $open),
				'last_holder' => self::lastHolder($id, $open),
			];
		}
		usort($out, fn($a, $b) => strcasecmp(($a['department']['nama'] ?? '') . ' ' . ($a['posisi']['nama'] ?? ''), ($b['department']['nama'] ?? '') . ' ' . ($b['posisi']['nama'] ?? '')));

		return $out;
	}

	/** Free seats of a slot: its budget, minus who holds it today, minus the PTKs that already take a seat. */
	public static function free(int $slot, ?array $open = null): int
	{
		return (int) (HrisOrg::slot($slot)['budget'] ?? 0) - count(self::holders()[$slot] ?? []) - count(($open ?? self::openPtks())[$slot] ?? []);
	}

	/** The PTKs that take a seat of a slot: not cancelled or closed, and of a kind of hire with check_so = 1. [slot => [{kode, nik_digantikan}]] */
	public static function openPtks(): array
	{
		return DB::table((new \App\Models\TrnTalentRequestModel)->getTable() . ' as r')
			->joinSub(SqlRows::master('mst_tipe_karyawan', ['kode', 'check_so']), 'tks', 'tks.kode', '=', 'r.kode_tipe_karyawan')
			->where('tks.check_so', 1)->whereNull('r.canceled_at')->whereNull('r.closed_at')
			->orderBy('r.kode')->get(['r.kode', 'r.id_struktur_organisasi_detail as slot', 'r.nik_digantikan'])
			->groupBy('slot')->map(fn($rows) => $rows->values()->all())->all();
	}

	/**
	 * Who sat on the free seat before ({nik, nama, tanggal_terakhir_bekerja}): the latest person who left the slot and is not replaced
	 * by an open PTK yet. Null: a new seat.
	 */
	public static function lastHolder(int $slot, ?array $open = null): ?array
	{
		$today = now(resolve('app_timezone'))->toDateString();
		$now = self::holders()[$slot] ?? [];
		$taken = array_column(($open ?? self::openPtks())[$slot] ?? [], 'nik_digantikan');
		$left = [];
		foreach (HrisOrg::slot($slot)['holders'] ?? [] as $h) {
			$nik = (string) $h['employee_no'];
			if (($h['start_date'] ?? null) === null || $h['start_date'] > $today || in_array($nik, $now, true) || in_array($nik, $taken, true)) continue;
			// someone who resigned but still sits in the structure left on the day they resigned
			$end = ($h['end_date'] ?? null) !== null && $h['end_date'] <= $today ? $h['end_date'] : HrisPeople::find($nik)?->tanggal_resign;
			if ($end !== null && $end > ($left[$nik] ?? '')) $left[$nik] = $end;
		}
		if (!$left) return null;
		arsort($left);
		$nik = (string) array_key_first($left);

		return ['nik' => $nik, 'nama' => HrisPeople::name($nik), 'tanggal_terakhir_bekerja' => $left[$nik]];
	}

	/** The nearest person above the slot who can request a PTK for it in MSS, or null. */
	public static function requester(int $slot): ?string
	{
		$own = HrisOrg::slot($slot)['job_level_group_code'] ?? null;
		foreach (OrgChain::climb(OrgChain::parentMap(), $slot, 50) as $id) {
			$node = HrisOrg::slot((int) $id);
			$grup = TalentRequestApproverPicker::letter($node['job_level_group_code'] ?? '');
			if (!$node || !($node['allow_request_ptk'] ?? false) || in_array($grup, TalentRequestApproverPicker::EXCLUDED, true)) continue;
			foreach (self::holders()[$id] ?? [] as $nik) {
				$person = HrisPeople::find($nik)?->api ?? [];
				$level = (string) (($person['job_level_group_code'] ?? null) ?: substr((string) ($person['job_level_code'] ?? ''), 0, 1));
				[, $lowest] = TalentRequestRule::forCompany($person['company_code'] ?? null);
				if (TalentRequestApproverPicker::allowed($level, $lowest) && TalentRequestApproverPicker::above($grup !== '' ? $grup : $level, $own)) return $nik;
			}
		}

		return null;
	}

	/**
	 * Who approves a PTK HRIS files for the slot: the nearest holder above it of each grade group from $minApprover up, at most $count.
	 * There is no requester in the structure, so the slot itself is the reference. [{nik, id_struktur_organisasi_detail}]; empty = nobody,
	 * the PTK is approved at once.
	 */
	public static function approvers(int $slot, int $count, string $minApprover): array
	{
		$nodes = array_map(fn($id) => [
			'id' => (int) $id,
			'grup' => (string) (HrisOrg::slot((int) $id)['job_level_group_code'] ?? ''),
			'holders' => self::holders()[$id] ?? [],
		], array_values(OrgChain::climb(OrgChain::parentMap(), $slot, 50)));
		$picked = TalentRequestApproverPicker::pick((string) (HrisOrg::slot($slot)['job_level_group_code'] ?? ''), $nodes, $count, $minApprover);

		return array_map(fn($a) => ['nik' => $a['nik'], 'id_struktur_organisasi_detail' => $a['id_so_detail']], $picked);
	}

	/** Who holds each slot today, without people who resigned (their seat is vacant, as ESS shows it). */
	private static function holders(): array
	{
		if (self::$holders !== null) return self::$holders;
		$rows = HrisOrg::holdings();
		$people = HrisPeople::many(array_column($rows, 'nik'));
		$today = now(resolve('app_timezone'))->toDateString();
		$out = [];
		foreach ($rows as $r) {
			$resign = ($people[$r['nik']] ?? null)?->tanggal_resign;
			if ($resign === null || $resign > $today) $out[$r['slot']][] = $r['nik'];
		}
		// the rules of every company above a slot with one call
		TalentRequestRule::read(array_map(fn($p) => $p->api['company_code'] ?? null, array_values($people)));

		return self::$holders = $out;
	}

	/** tests */
	public static function forget(): void
	{
		self::$holders = null;
	}
}
