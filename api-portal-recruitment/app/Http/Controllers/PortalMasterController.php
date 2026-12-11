<?php

namespace App\Http\Controllers;

use App\Support\HrisMasters;
use App\Enums\CnbComponent;
use App\Enums\EducationLevel;
use App\Enums\Gender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Portal 2: the options of the candidate's own forms (profile detail, family, references, C&B), with the candidate token.
 * The HR master endpoints need an HR token, so the portal gets its own read-only copies. Only active rows.
 */
class PortalMasterController extends BaseController
{
	/** How many rows a search answers at most. */
	private const SEARCH_LIMIT = 30;

	/**
	 * GET /portal/masters — every short list in one call: {jenis_kelamin, jenjang, agama, status_pernikahan, negara,
	 * hubungan, hubungan_darurat, jurusan, tipe_ptkp, cnb_komponen}. Each row {kode, nama}; cnb_komponen rows {kode, seksi, tipe, kolom}.
	 * The long lists (city, institution) are searched: GET /portal/masters/kota|institusi?search=.
	 */
	public function index()
	{
		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');
		$list = fn(string $table, ?callable $where = null) => DB::table($table)->where('aktif', 1)
			->when($where, $where)->orderBy('nama')->get(['kode', 'nama']);
		// full-api: the HRIS masters from the HRIS API v1 (tipe_ptkp still from hr_master: not in the API yet)
		$hris = fn(string $table, ?callable $where = null) => HrisMasters::list($table, $where);

		return $this->jsonTrue(['data' => [
			'jenis_kelamin' => array_map(fn($g) => ['kode' => $g->value, 'nama' => $g === Gender::LakiLaki ? 'Laki-laki' : 'Perempuan'], Gender::cases()),
			'jenjang' => array_map(fn($level) => ['kode' => $level->value, 'nama' => $level->value], EducationLevel::cases()),
			'agama' => $hris('mst_agama'),
			'status_pernikahan' => $hris('mst_status_pernikahan'),
			'negara' => $hris('mst_negara'),
			'hubungan' => $list((new \App\Models\MstHubunganModel)->getTable()),
			// the emergency contact relations HRIS takes (HrisTransfer::RELATIONS)
			'hubungan_darurat' => $list((new \App\Models\MstHubunganModel)->getTable(), fn($q) => $q->whereIn('kode', \App\Support\HrisTransfer::emergencyRelationCodes())),
			// mst_jurusan_pendidikan also holds certifications (C... codes); majors are the E... codes
			'jurusan' => $hris('mst_jurusan_pendidikan', fn($r) => str_starts_with($r->kode, 'E')),
			'tipe_ptkp' => $list($hrMaster . 'mst_tipe_ptkp'),
			'cnb_komponen' => array_map(fn($c) => ['kode' => $c->value, 'seksi' => $c->section(), 'tipe' => $c->type()->value, 'kolom' => $c->columns(), 'maks_baris' => $c->maxLines(), 'basis_default' => $c->defaultBasis()], CnbComponent::cases()),
		]]);
	}

	/** GET /portal/masters/kota?search=&kode= — cities by name (at most 30), or the one city of `kode` (to show a saved value). */
	public function kota(Request $request)
	{
		return $this->search($request, 'mst_kota');
	}

	/** GET /portal/masters/institusi?search=&kode= — schools and universities by name (at most 30), or the one of `kode`. */
	public function institusi(Request $request)
	{
		return $this->search($request, 'mst_institusi_pendidikan');
	}

	private function search(Request $request, string $table)
	{
		$kode = trim((string) $request->query('kode'));
		$search = trim((string) $request->query('search'));

		// full-api: from the HRIS API v1
		$rows = HrisMasters::list($table, $kode !== '' ? fn($r) => $r->kode === $kode : null, $kode === '' ? $search : '', self::SEARCH_LIMIT);

		return $this->jsonTrue(['data' => $rows]);
	}
}
