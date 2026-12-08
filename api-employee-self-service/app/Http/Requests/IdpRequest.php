<?php

namespace App\Http\Requests;

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use App\Models\Idp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;

class IdpRequest extends FormRequest
{
	protected $base;
	protected $tipe_idp;
	protected $tipe_idp_str;

	public function __construct()
	{
        $this->base = new BaseController();
        // $Idp = new Idp();
		// $idp = $Idp->getTable();
		$idp = resolve('db_prefix') . resolve('db_talent_acquisition') . 'idp';
		$this->tipe_idp = $this->base->getEnum($idp, 'tipe_idp');
		$this->tipe_idp_str = $this->base->generateStringInSql($this->tipe_idp);
	}

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {

		$riwayat_pekerjaan = resolve('db_hr_transaksi').'trn_riwayat_pekerjaan';

        return [
			'id' => 'present',
            'id_job_history_leader' => [
                'required',
                Rule::exists($riwayat_pekerjaan, 'id')
            ],
            'id_job_history_staff' => [
                'required',
                Rule::exists($riwayat_pekerjaan, 'id')
            ],
            'tipe_idp' => [
                'required',
                Rule::in($this->tipe_idp)
            ],
            'tgl_mulai' => 'required|date|date_format:Y-m-d',
            'tgl_selesai' => 'required|date|date_format:Y-m-d',
            'keterangan_idp' => 'present',
            'idp_targets' => 'present|array',
        ];
    }

    public function messages(): array
    {
        return [
            'id_job_history_leader.required' => __('request_messages.leader_wajib_di_isi_2a2b59'),
            'id_job_history_leader.exists' => __('request_messages.leader_tidak_terdaftar_di_system_43df20'),
            'id_job_history_staff.required' => __('request_messages.staff_wajib_di_isi_59af00'),
            'id_job_history_staff.exists' => __('request_messages.staff_tidak_terdaftar_di_system_9b9d3f'),
            'tipe_idp.required' => __('request_messages.tipe_idp_wajib_diisi_7cc9f4'),
			'tipe_idp.in' => __('request_messages.tipe_idp_hanya_boleh_diisi_value_10b72e', ['arg1' => ($this->tipe_idp_str)]),
        ];
    }

    /**
     * Handle a failed validation attempt.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function failedValidation(Validator $validator)
    {
        $message = $validator->errors()->first();
        $this->base->jsonFalse($message);
    }
}

