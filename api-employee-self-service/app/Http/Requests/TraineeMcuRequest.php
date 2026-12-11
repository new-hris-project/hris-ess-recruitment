<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

class TraineeMcuRequest extends FormRequest
{
	protected $base;
	protected $users;
	protected $trainee;
	protected $lab_kerjasama;
	protected $trainee_mcu;
	protected $status;
	protected $status_str;
	protected $pemberi_nilai;
	protected $pemberi_nilai_str;

	public function __construct()
	{
		$this->base = new BaseController;
		$this->users = resolve('db_prefix') . resolve('db_access') . 'users';
		$this->trainee = resolve('db_talent_acquisition') . 'trainee';
		$this->lab_kerjasama = resolve('db_talent_acquisition') . 'lab_kerjasama';

		$this->trainee_mcu = resolve('db_prefix') . resolve('db_talent_acquisition') . 'trainee_mcu';
		$this->status = $this->base->getEnum($this->trainee_mcu, 'status');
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
			'tanggal_mcu' => 'required|date|date_format:Y-m-d',
			'status' => [
				'required',
				Rule::in($this->status)
			],
			'id_lab_kerjasama' => [
				'required',
				Rule::exists($this->lab_kerjasama, 'id')
			],
			'biaya_mcu' => 'required|integer',
			'dokumen_mcu_base64' => 'required|string',
			'catatan_mcu' => 'required|string',
			// 'dokumen_mcu_susulan_base64' => 'present',
			'catatan_mcu_susulan' => 'present',
			'dokumen_mcu_susulan' => 'present|array',
        ];
    }

	public function messages(): array
	{
		return [
			'trainee_id.exists' => __('request_messages.id_kandidat_value_tidak_terdaftar_ada325', ['arg1' => ($this->trainee_id)]),
			'status.in' => __('request_messages.status_hanya_boleh_pilih_value_90a04b', ['arg1' => ($this->status_str)]),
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
