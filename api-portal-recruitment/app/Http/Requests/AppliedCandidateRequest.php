<?php

namespace App\Http\Requests;

use App\Rules\HrisMasterExists;
use App\Enums\AppliedCandidateStatus;
use App\Enums\EducationLevel;
use Illuminate\Validation\Rule;

/** POST /applied-candidates and PUT/PATCH /applied-candidates/{kode}. */
class AppliedCandidateRequest extends ApiRequest
{
	protected string $label = 'Applied candidate';

	public function rules(): array
	{
		$required = $this->requiredOnCreate();

		return [
			'kode_talent_request' => ['nullable', 'string', 'max:13'],
			// Source Name: HR enters only people found outside the job portal (portal applicants come through POST /apply)
			'kode_sumber_kandidat' => [$this->isCreate() ? 'required' : 'sometimes', 'nullable', 'string',
				Rule::exists('talent_recruitment.mst_sumber_kandidat', 'kode')->where('aktif', true)],
			'nama_depan' => [$required, 'string', 'max:100'],
			'nama_belakang' => ['nullable', 'string', 'max:100'],
			'no_hp' => [$required, 'string', 'max:20'],
			'email' => [$required, 'email', 'max:100'],
			'tanggal_lahir' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:today'],
			'kode_domisili' => [$required, 'string', new HrisMasterExists('mst_provinsi')],
			'is_fresh_graduate' => ['sometimes', 'boolean'],
			'pendidikan_terakhir' => ['sometimes', 'nullable', Rule::enum(EducationLevel::class)],
			'tahun_pengalaman' => ['sometimes', 'numeric', 'min:0', 'max:999.9'],
			'posisi_pengalaman' => ['sometimes', 'nullable', 'string', 'max:100'],
			'perusahaan_terakhir' => ['sometimes', 'nullable', 'string', 'max:150'],
			'kode_posisi' => ['nullable', 'string', new HrisMasterExists('mst_posisi')],
			// rejected only through POST /applied-candidates/{kode}/reject (it needs a reason)
			'status' => ['sometimes', Rule::in([AppliedCandidateStatus::Applied->value, AppliedCandidateStatus::Shortlisted->value])],
			'aktif' => ['sometimes', 'boolean'],
			// the screening notes, optional at Prescreen (UAT 2026-12-02); after the pick they are edited on the screening step
			'catatan_screening' => ['sometimes', 'nullable', 'string', 'max:10000'],
			// cv_url is read-only: only candidates upload a CV, through POST /apply
		];
	}
}
