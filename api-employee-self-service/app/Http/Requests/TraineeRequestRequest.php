<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;

class TraineeRequestRequest extends FormRequest
{
	protected $base;

	public function __construct()
	{
        $this->base = new BaseController();
	}
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
		$mst_jabatan = resolve('db_hr_master').'mst_jabatan';
		$mst_prodi = resolve('db_talent_acquisition').'mst_prodi';
		$trainee_request = resolve('db_talent_acquisition').'trainee_request';

        return [
			'kode_jabatan' => [
                'required',
                Rule::exists($mst_jabatan, 'kode_jabatan')
			],
			'kode_prodi' => [
                'required',
                Rule::exists($mst_prodi, 'kode_prodi')
			],
			'tahun' => [
				'required',
				'integer',
				'digits:4',
				'gte:2000',
				'lte:3000',
				Rule::when(strtolower($this->method()) == 'post',
					Rule::unique($trainee_request)->where(function ($query) {
					return $query->where('tahun', $this->tahun)
								 ->where('start_date', $this->start_date)
								 ->where('kode_jabatan', $this->kode_jabatan);
					}),
				),
			],
			'batch' => ['required', 'integer'],
			'start_date' => ['required', 'date', 'date_format:Y-m-d'],
			'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
			'keterangan' => 'required|string',
			'file_base64' => 'present',
        ];
    }


    public function messages(): array
    {
        return [
            'kode_jabatan.required' => __('request_messages.jabatan_wajib_di_isi_57ae9f'),
            'kode_jabatan.exists' => __('request_messages.jabatan_value_tidak_terdaftar_f466bb', ['arg1' => ($this->kode_jabatan)]),
            'kode_prodi.required' => __('request_messages.prodi_wajib_di_isi_e2f495'),
            'kode_prodi.exists' => __('request_messages.prodi_value_tidak_terdaftar_e92f85', ['arg1' => ($this->kode_prodi)]),
			'tahun.required' => __('request_messages.tahun_wajib_diisi_aac83c'),
			'tahun.digits' => __('request_messages.tahun_harus_4_digit_250005'),
			'tahun.unique' => __('request_messages.data_trainee_sudah_terinput_untuk_kode_jabatan_value_tahun_value_dan_tanggal_1edb1a', ['arg1' => ($this->kode_jabatan), 'arg2' => ($this->tahun), 'arg3' => ($this->start_date)]),
			'batch.required' => __('request_messages.batch_wajib_diisi_angka_683031'),
			'batch.digits' => __('request_messages.batch_harus_1_digit_angka_d5c97b'),
			'end_date.after_or_equal' => __('request_messages.tanggal_akhir_harus_lebih_besar_atau_sama_dengan_tanggal_awal_129f44')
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
