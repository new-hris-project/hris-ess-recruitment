<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

class TraineeInterviewRequest extends FormRequest
{
	protected $base;
	protected $users;
	protected $trainee;
	protected $trainee_interview;
	protected $trainee_interview_detail;
	protected $status_user;
	protected $status_user_str;
	protected $status_recruitment;
	protected $status_recruitment_str;
	protected $pemberi_nilai;
	protected $pemberi_nilai_str;

	public function __construct()
	{
		$this->base = new BaseController;
		$this->users = resolve('db_prefix') . resolve('db_access') . 'users';
		$this->trainee = resolve('db_talent_acquisition') . 'trainee';

		$this->trainee_interview = resolve('db_prefix') . resolve('db_talent_acquisition') . 'trainee_interview';
		$this->status_user = $this->base->getEnum($this->trainee_interview, 'status_user');
		$this->status_user_str = $this->base->generateStringInSql($this->status_user);
		$this->status_recruitment = $this->base->getEnum($this->trainee_interview, 'status_recruitment');
		$this->status_recruitment_str = $this->base->generateStringInSql($this->status_recruitment);

		$this->trainee_interview_detail = resolve('db_prefix') . resolve('db_talent_acquisition') . 'trainee_interview_detail';
		$this->pemberi_nilai = $this->base->getEnum($this->trainee_interview_detail, 'pemberi_nilai');
		$this->pemberi_nilai_str = $this->base->generateStringInSql($this->pemberi_nilai);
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
			'flag' => [
				'required',
				Rule::in(['user','recruitment'])
			],
            'trainee_id' => [
				'required',
				Rule::exists($this->trainee, 'id')
			],
			'status_user' => [
				'present',
				Rule::when($this->flag == 'user',
					Rule::in($this->status_user)
				),
			],
			'status_recruitment' => [
				'present',
				Rule::when($this->flag == 'recruitment',
					Rule::in($this->status_recruitment)
				),
			],
			'tanggal_interview_user' => [
				'present',
				Rule::when(!empty($this->tanggal_interview_user), [
					'required',
					'date',
					'date_format:Y-m-d',
				]),
			],
			'tanggal_interview_recruitment' => [
				'present',
				Rule::when(!empty($this->tanggal_interview_recruitment), [
					'required',
					'date',
					'date_format:Y-m-d',
				]),
			],
			'file_interview_user' => 'present',
			'file_interview_recruitment' => 'present',
			'catatan_user' => 'present',
			'catatan_recruitment' => 'present',
			'interview_detail' => 'required|array',
        ];
    }

	public function messages(): array
	{
		return [
			'flag.in' => __('request_messages.flag_hanya_boleh_pilih_user_recruitment_a4e48b'),
			'trainee_id.exists' => __('request_messages.id_kandidat_value_tidak_terdaftar_ada325', ['arg1' => ($this->trainee_id)]),
			'status_user.in' => __('request_messages.status_user_hanya_boleh_pilih_value_bf02b1', ['arg1' => ($this->status_user_str)]),
			'status_recruitment.in' => __('request_messages.status_recruitment_hanya_boleh_pilih_value_f2a8b2', ['arg1' => ($this->status_recruitment_str)]),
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
