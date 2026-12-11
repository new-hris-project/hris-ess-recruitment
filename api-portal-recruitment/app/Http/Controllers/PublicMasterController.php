<?php

namespace App\Http\Controllers;

use App\Support\HrisMasters;
use App\Models\MstSumberKandidatModel;

/** Master lists the public application form needs, no login. Plain JSON, like the public job vacancies. */
class PublicMasterController extends BaseController
{
	/** The country whose provinces are offered as the applicant's domicile (hr_master.mst_negara.kode of Indonesia). */
	public const DOMICILE_COUNTRY = 'INA';

	/** GET /provinsi — active provinces of Indonesia, by name: [{kode, nama}]. kode is what POST /apply takes as kode_domisili. */
	public function provinsi()
	{
		// full-api: from the HRIS API v1
		$rows = HrisMasters::list('mst_provinsi', fn($r) => ($r->kode_negara ?? null) === self::DOMICILE_COUNTRY);

		return $this->exit(['success' => true, 'data' => $rows], 200, false);
	}

	/**
	 * GET /posisi?search=&kode= — the last-position options of the application form (UAT 2026-11-30): active hr_master.mst_posisi
	 * rows whose name contains the text, by name, at most 30: [{kode, nama}]. kode= returns that one row (to show a saved choice).
	 * kode is what POST /apply takes as kode_posisi; a position not in the list is typed as posisi_pengalaman ("Others").
	 */
	public function posisi(\Illuminate\Http\Request $request)
	{
		$search = trim((string) $request->query('search'));
		$kode = trim((string) $request->query('kode'));
		// full-api: from the HRIS API v1
		$rows = HrisMasters::list('mst_posisi', $kode !== '' ? fn($r) => $r->kode === $kode : null, $kode === '' ? $search : '', 30);

		return $this->exit(['success' => true, 'data' => $rows], 200, false);
	}

	/**
	 * GET /source-info — the "how did you hear about us" options of the application form: active sources HR switched on for the
	 * portal (mst_sumber_kandidat.tampil_di_portal), by urutan then name: [{kode, nama}]. kode is what POST /apply takes as kode_sumber_kandidat.
	 */
	public function sourceInfo()
	{
		$rows = MstSumberKandidatModel::query()
			->where('aktif', true)->where('tampil_di_portal', true)
			->orderBy('urutan')->orderBy('nama')
			->get(['kode', 'nama']);

		return $this->exit(['success' => true, 'data' => $rows], 200, false);
	}
}
