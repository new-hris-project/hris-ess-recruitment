<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;

class TraineeScreeningRequest extends FormRequest
{
	protected $base;
	protected $trainee;
	protected $trainee_screening;
	protected $status;
	protected $status_str;

	public function __construct()
	{
		$this->base = new BaseController;
		$this->trainee =  resolve('db_talent_acquisition') . 'trainee';
		$this->trainee_screening = resolve('db_prefix') . resolve('db_talent_acquisition') . 'trainee_screening';
		$this->status = $this->base->getEnum($this->trainee_screening, 'status');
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
			'screening_date' => [
				'required',
				'date',
				'date_format:Y-m-d'
			],
			'status' => [
				'required',
				Rule::in($this->status)
			],
			'catatan' => 'present',
        ];
    }

	public function messages(): array
	{
		return [
			'trainee_id.exists' => __('request_messages.id_trainee_value_tidak_terdaftar_55baf8', ['arg1' => ($this->trainee_id)]),
			'status' => __('request_messages.status_wajib_diisi_dan_hanya_boleh_value_df08dc', ['arg1' => ($this->status_str)]),
		];
	}
}
