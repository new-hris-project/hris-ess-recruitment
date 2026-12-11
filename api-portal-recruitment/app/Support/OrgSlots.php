<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Org-structure slots: the position a PTK asks for. A slot's name is its alias, else the name of its position (trn_posisi ->
 * mst_posisi); it also shows its department and structure.
 *
 * full-api (12-12-2026): from the HRIS API v1 (HrisOrg, org/slots) instead of hr_master / hr_transaksi; same rows.
 */
class OrgSlots
{
	/**
	 * Every slot (also the ones that ended) as {id, nama, posisi, department, struktur, end_date, budget, alias}; budget is the
	 * number of seats. Keyed by id.
	 */
	public static function all(): Collection
	{
		return collect(HrisOrg::slots())->map(function (array $s) {
			$posisi = HrisOrg::titleName($s);
			$alias = trim((string) ($s['alias'] ?? ''));

			return (object) [
				'id' => (int) $s['so_detail_id'],
				'nama' => $alias !== '' ? $s['alias'] : $posisi,
				'posisi' => $posisi,
				'department' => $s['department_code'] ? HrisMasters::value('mst_department', $s['department_code']) : null,
				'struktur' => $s['so_name'] ?? null,
				'end_date' => $s['end_date'],
				'budget' => $s['budget'],
				'alias' => $s['alias'],
			];
		});
	}

	/** Narrows the slots to those whose alias, position or department contains $search (no letter case). */
	public static function search(Collection $slots, string $search): Collection
	{
		$has = fn($v) => $v !== null && mb_stripos((string) $v, $search) !== false;

		return $slots->filter(fn($s) => $has($s->alias) || $has($s->posisi) || $has($s->department));
	}

	/** Slots by id. */
	public static function find(array $ids): Collection
	{
		$ids = array_flip(array_map('intval', array_filter($ids)));

		return $ids ? self::all()->filter(fn($s) => isset($ids[$s->id])) : collect();
	}

	/** The slot a PTK asks for, or null. */
	public static function ofTalentRequest(?string $kode): ?int
	{
		if (!$kode) return null;

		$id = DB::table(TalentRequest::table())
			->where('kode', $kode)->value('id_struktur_organisasi_detail');

		return $id ? (int) $id : null;
	}

	/**
	 * The names a PTK shows for its slot: the position (alias, else mst_posisi.nama) and the organization (the department),
	 * cut to the 100 characters of trn_talent_pool. Null when the PTK has no slot or either name is empty.
	 *
	 * @return array{nama_jabatan_ptk: string, nama_organisasi_ptk: string}|null
	 */
	public static function namesForTalentRequest(?string $kode): ?array
	{
		$id = self::ofTalentRequest($kode);
		$slot = $id ? self::find([$id])->get($id) : null;
		$position = trim((string) ($slot->nama ?? ''));
		$organization = trim((string) ($slot->department ?? ''));
		if ($position === '' || $organization === '') return null;

		return ['nama_jabatan_ptk' => mb_substr($position, 0, 100), 'nama_organisasi_ptk' => mb_substr($organization, 0, 100)];
	}
}
