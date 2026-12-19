<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\BaseController;
use App\Models\TrnBatasPlafonCutiModel;
use App\Services\CutiPlafonService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * full-api (12-12-2026): ESS data the recruitment portal needs for the C&B proposal (CnbBenefitDefaults), which it read from the
 * ESS databases before. Rows as ESS keeps them; the portal still picks the template and the quota row itself. Header
 * X-Internal-Key (PortalService).
 */
class PortalDataController extends BaseController
{
    /**
     * GET portal/medical_templates?year=YYYY: per kode the latest medical template with tanggal_efektif <= 1 Jan of the year (active
     * or not, as the portal filters), with its assignment rows [{field, nilai}] and detail rows, plus the medical type names.
     */
    public function medical_templates(Request $request)
    {
        $year = (int) $request->query('year');
        if ($year < 2000 || $year > 2100) return $this->jsonFalse('year is required (YYYY).', 400);
        $em = resolve('db_prefix') . resolve('db_ess_mst');

        $versions = DB::table($em . 'mst_template_medical')->where('tanggal_efektif', '<=', $year . '-01-01')
            ->orderByDesc('tanggal_efektif')->get()->unique('kode')->values();
        $ids = $versions->pluck('id')->all();
        $assign = DB::table($em . 'mst_template_medical_assignment')->whereIn('id_template_medical', $ids)->get(['id_template_medical', 'field', 'nilai'])->groupBy('id_template_medical');
        $detail = DB::table($em . 'mst_template_medical_detail')->whereIn('id_template_medical', $ids)->get()->groupBy('id_template_medical');

        return $this->jsonTrue(['data' => [
            'templates' => $versions->map(fn($v) => [
                ...(array) $v,
                'assignment' => ($assign[$v->id] ?? collect())->map(fn($a) => ['field' => $a->field, 'nilai' => $a->nilai])->values()->all(),
                'detail' => ($detail[$v->id] ?? collect())->map(fn($d) => (array) $d)->values()->all(),
            ])->all(),
            'medical_types' => DB::table($em . 'mst_medical_type')->pluck('medical_type', 'kode')->all(),
        ]]);
    }

    /**
     * GET portal/leave_quota?company=: the leave quota headers of the company, then of its business group (trn_batas_plafon_cuti, each newest first) with their detail
     * rows (trn_batas_plafon_cuti_detail).
     */
    public function leave_quota(Request $request)
    {
        $company = trim((string) $request->query('company'));
        if ($company === '') return $this->jsonFalse('company is required.', 400);
        $et = resolve('db_prefix') . resolve('db_ess_trn');

        $headers = TrnBatasPlafonCutiModel::query()->forCompany($company, app(CutiPlafonService::class)->businessGroup($company))
            ->orderByDesc('tanggal_awal')->orderByDesc('id')->toBase()->get();
        $details = DB::table($et . 'trn_batas_plafon_cuti_detail')->whereIn('id_batas_plafon_cuti', $headers->pluck('id')->all())->get()->groupBy('id_batas_plafon_cuti');

        return $this->jsonTrue(['data' => $headers->map(fn($h) => [...(array) $h, 'detail' => ($details[$h->id] ?? collect())->map(fn($d) => (array) $d)->values()->all()])->all()]);
    }

    /**
     * GET portal/shift_days?lokasi=: {kode_shift, hari: [day names]} of the location's first shift (by kode), the days with a start
     * time (the recruitment lead time in working days). No shift: kode_shift null, hari [].
     */
    public function shift_days(Request $request)
    {
        $lokasi = trim((string) $request->query('lokasi'));
        if ($lokasi === '') return $this->jsonFalse('lokasi is required.', 400);
        $em = resolve('db_prefix') . resolve('db_ess_mst');
        $shift = DB::table($em . 'mst_shift')->where('kode_lokasi', $lokasi)->orderBy('kode')->value('kode');
        $days = $shift ? DB::table($em . 'mst_shift_detail')->where('kode_shift', $shift)->whereNotNull('waktu_masuk')->pluck('hari')->all() : [];

        return $this->jsonTrue(['data' => ['kode_shift' => $shift, 'hari' => array_values($days)]]);
    }
}
