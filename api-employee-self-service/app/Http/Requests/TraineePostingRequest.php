<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;

class TraineePostingRequest extends FormRequest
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
		$trainee_request = resolve('db_talent_acquisition') . 'trainee_request';
		$trainee_posting = resolve('db_talent_acquisition') . 'trainee_posting';
		$tpTable = resolve('db_prefix') . resolve('db_talent_acquisition') . 'trainee_posting';

		$media_platform = $this->base->getEnum($tpTable, 'media_platform'); //db enum

        return [
			'trainee_request_id' => [
				'required',
				Rule::exists($trainee_request, 'id')
			],
			'media_platform' => [
				'required',
				Rule::in($media_platform),
				Rule::when(strtolower($this->method()) == 'post',
					Rule::unique($trainee_posting)->where(function ($query) {
					return $query->where('trainee_request_id', $this->trainee_request_id)
								 ->where('media_platform', $this->media_platform);
					}),
				),
			],
			'link_media_platform' => [
				Rule::when($this->link_media_platform, 'required|url|starts_with:https')
			],
			'tanggal_berlaku' => 'required|date|date_format:Y-m-d',
			'file_base64' => 'present',
        ];
    }

	public function messages(): array
    {
		$tpTable = resolve('db_prefix') . resolve('db_talent_acquisition') . 'trainee_posting';

		$media_platform = $this->base->getEnum($tpTable, 'media_platform'); //db enum
		$media_platform_str = $this->base->generateStringInSql($media_platform);

        return [
			'trainee_request_id.required' => __('request_messages.ptr_id_wajib_diisi_6569b8'),
			'trainee_request_id.exists' => __('request_messages.ptr_id_value_terdaftar_di_dalam_system_550794', ['arg1' => ($this->trainee_request_id)]),
			'media_platform.in' => __('request_messages.media_platform_wajib_dipilih_dan_hanya_boleh_value_39d5d5', ['arg1' => ($media_platform_str)]),
			'media_platform.unique' => __('request_messages.media_platform_value_sudah_terdaftar_cff554', ['arg1' => ($this->media_platform)]),
			'link_media_platform' => __('request_messages.link_media_platform_wajib_diisi_dan_harus_diawali_https_5c04e7'),
			'tanggal_berlaku' => __('request_messages.tanggal_berlaku_wajib_diisi_dengan_format_tanggal_y_m_d_7024e2'),
			'file_base64' => __('request_messages.dokumen_pendukung_wajib_diupload_dengan_format_pdf_jpg_png_dan_ukuran_file_m_7f86e9'),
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
