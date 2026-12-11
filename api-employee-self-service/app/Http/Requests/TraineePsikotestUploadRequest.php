<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use App\Models\Pengguna;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Facades\Log;

class TraineePsikotestUploadRequest extends FormRequest
{
	protected $base;
	protected $users;
	protected $trainee;
	protected $trainee_psikotest;
	protected $status;
	protected $status_str;

	public function __construct()
	{
		$this->base = new BaseController;
		$this->users = resolve('db_prefix') . resolve('db_access') . 'users';
		$this->trainee = resolve('db_talent_acquisition') . 'trainee';
		$this->trainee_psikotest = resolve('db_prefix') . resolve('db_talent_acquisition') . 'trainee_psikotest';
		$this->status = $this->base->getEnum($this->trainee_psikotest, 'status');
		$this->status_str = $this->base->generateStringInSql($this->status);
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

		$mst_pengguna = resolve('db_hr_master') . 'mst_pengguna';
		$trainee = resolve('db_talent_acquisition') . 'trainee';

        return [
			'data.*.trainee_id' => [
				'required',
				Rule::exists($trainee, 'id'),
			],
			'data.*.tanggal_psikotest' =>  'required|date|date_format:Y-m-d',
            'data.*.nik_user_interview' => [
				'required',
				Rule::exists($mst_pengguna, 'nik'),
			],
			'data.*.status' => [
				'required',
				Rule::in($this->status)
			],
			'data.*.nilai_disc' => 'required|integer|min:0|max:32767',
			'data.*.nilai_numerik' => 'required|integer|min:0|max:32767',
			'data.*.nilai_nalar' => 'required|integer|min:0|max:32767',
			'data.*.nilai_verbal' => 'required|integer|min:0|max:32767',
			'data.*.nilai_adversity' => 'required|integer|min:0|max:32767',
			'data.*.nilai_cfit' => 'required|integer|min:0|max:32767',
			'data.*.nilai_creaplin' => 'required|integer|min:0|max:32767',
        ];
    }


	public function messages()
	{

		return [
			'data.*.trainee_id' => __('request_messages.trainee_id_input_tidak_terdaftar_748404'),
			'data.*.nik_user_interview' => __('request_messages.nik_user_interview_input_tidak_terdaftar_8bc5dc'),
			'data.*.tanggal_psikotest' => __('request_messages.tanggal_psikotest_input_salah_gunakan_format_yyyy_mm_dd_contoh_2024_01_01_fc7cf6'),
			'data.*.status' => __('request_messages.status_input_tidak_diperbolehkan_hanta_boleh_value_535be4', ['arg1' => ($this->status_str)]),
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
		$errors = $validator->errors();
		Log::error('Validation Errors:', $errors->toArray());
		$message = $errors->first();
		$this->base->jsonFalse($message);
    }
}
