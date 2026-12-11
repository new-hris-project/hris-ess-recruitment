<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;

class TraineePsikotestRequest extends FormRequest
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

        return [
			'trainee_id' => [
				'required',
				Rule::exists($this->trainee, 'id')
			],
            'user_interview' => [
				'required',
				Rule::exists($this->users, 'id')
			],
			'tanggal_psikotest' =>  'required|date|date_format:Y-m-d',
			'status' => [
				'required',
				Rule::in($this->status)
			],
			// 'file_psikotest_1' => 'required|string',
			// 'file_psikotest_2' => 'required|string',
			// 'file_psikotest_3' => 'present',
			// 'file_psikotest_4' => 'present',
			//// uncomment below if psikotest one by one
			// 'nilai_disc' => 'present',
			// 'nilai_numerik' => 'present',
			// 'nilai_nalar' => 'present',
			// 'nilai_verbal' => 'present',
			// 'nilai_adversity' => 'present',
			// 'nilai_cfit' => 'present',
			// 'nilai_creaplin' => 'present',
        ];
    }

	public function messages(): array
	{
		$trainee_id = $this->trainee_id;
		$user_interview_id = $this->user_interview_id;
		$status_str = $this->status_str;

		return [
			'trainee_id.exists' => __('request_messages.trainee_id_value_tidak_terdaftar_104da4', ['arg1' => ($trainee_id)]),
			'user_interview_id.exists' => __('request_messages.user_id_value_tidak_terdaftar_2de2c2', ['arg1' => ($user_interview_id)]),
			'status.in' => __('request_messages.status_hanya_boleh_diisi_value_631eb1', ['arg1' => ($status_str)]),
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
