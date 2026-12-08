<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;

class TraineeSelectionRequest extends FormRequest
{

	protected $base;
	protected $jenis_kelamin;
	protected $jenis_kelamin_str;
	protected $pendidikan;
	protected $pendidikan_str;
	protected $pernah_ikut_test;
	protected $pernah_ikut_test_str;
	protected $pekerjaan_orangtua;
	protected $pekerjaan_orangtua_str;

	public function __construct()
	{
        $this->base = new BaseController();
		$trainee_selection = resolve('db_prefix') . resolve('db_talent_acquisition') . 'trainee_selection';
		$this->jenis_kelamin = $this->base->getEnum($trainee_selection, 'jenis_kelamin');
		$this->jenis_kelamin_str = $this->base->generateStringInSql($this->jenis_kelamin);

		$this->pendidikan = $this->base->getEnum($trainee_selection, 'pendidikan');
		$this->pendidikan_str = $this->base->generateStringInSql($this->pendidikan);

		$this->pernah_ikut_test = $this->base->getEnum($trainee_selection, 'pernah_ikut_test');
		$this->pernah_ikut_test_str = $this->base->generateStringInSql($this->pernah_ikut_test);

		$this->pekerjaan_orangtua = $this->base->getEnum($trainee_selection, 'pekerjaan_orangtua');
		$this->pekerjaan_orangtua_str = $this->base->generateStringInSql($this->pekerjaan_orangtua);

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
		$trainee_request = resolve('db_talent_acquisition').'trainee_request';
		$mst_universitas = resolve('db_talent_acquisition').'mst_universitas';
		$mst_kota = resolve('db_hr_master').'mst_kota';

        return [
            'trainee_request_id' => [
				Rule::exists($trainee_request, 'id')
			],
			'kode_universitas' => [
				Rule::exists($mst_universitas, 'kode_universitas')
			],
			'universitas_tak_terdaftar' => [
				Rule::when($this->kode_universitas == 'UNIV0000', 'required')
			],
			'jurusan' => 'required|string',
			'jenis_kelamin' => [
				'required',
				Rule::in($this->jenis_kelamin)
			],
			'usia_tahun_berjalan' => 'required|integer',
			'pendidikan' => [
				'required',
				Rule::in($this->pendidikan)
			],
			'tinggi_badan' => 'required|integer',
			'email' => 'required|email',
			'nama_lengkap' => 'required|string',
			'domisili' => [
				Rule::exists($mst_kota, 'city_code')
			],
			'berat_badan' => 'required|integer',
			'tahun_lulus' => [
				'required',
				'integer',
				'digits:4',
				'gte:1900',
				'lte:3000',
			],
			'ipk' => [
				'required',
				'regex:/^\d{1,3}([.,]\d{1,2})?$/',
				// 'gte:0',
				'lte:4.0',
			],
			'pernah_ikut_test' => [
				'required',
				Rule::in($this->pernah_ikut_test)
			],
			//'penempatan' => 'required|string',
			'no_hp' => 'required|string',
			'riwayat_kesehatan' => 'required|string',
			'pekerjaan_orangtua' => [
				'required',
				Rule::in($this->pekerjaan_orangtua)
			],
			'file_base64' => 'required|string'
        ];
    }

	public function messages(): array
    {
        return [
			'trainee_request_id' => __('request_messages.trainee_request_id_value_tidak_terdaftar_d4a4f3', ['arg1' => ($this->trainee_request_id)]),
			'kode_universitas' => __('request_messages.kode_universitas_value_tidak_terdaftar_918506', ['arg1' => ($this->kode_universitas)]),
			'domisili' => __('request_messages.kode_domisili_value_tidak_terdaftar_9c41dc', ['arg1' => ($this->domisili)]),
			'trainee_request_id.exists' => __('request_messages.ptr_id_value_tidak_terdaftar_23afc7', ['arg1' => ($this->trainee_request_id)]),
			'kode_universitas.exists' => __('request_messages.universitas_value_tidak_terdaftar_062683', ['arg1' => ($this->kode_universitas)]),
			'ipk.required' => __('request_messages.ipk_wajib_diisi_64085e'),
			'ipk.gte' => __('request_messages.ipk_harus_lebih_besar_dari_0_gunakan_tanda_titik_sebagai_koma_1287ff'),
			'ipk.lte' => __('request_messages.ipk_harus_lebih_kecil_dari_4_0_gunakan_tanda_titik_sebagai_koma_78426d'),
			'regex' => __('request_messages.format_penulisan_nilai_ipk_salah_gunakan_tanda_titik_sebagai_koma_80f33c'),
			'jenis_kelamin' => __('request_messages.jenis_kelamin_hanya_boleh_diisi_value_ef33d4', ['arg1' => ($this->jenis_kelamin_str)]),
			'pendidikan' => __('request_messages.pendidikan_hanya_boleh_diisi_value_e40f32', ['arg1' => ($this->pendidikan_str)]),
			'pernah_ikut_test' => __('request_messages.pernah_ikut_test_hanya_boleh_diisi_value_f8c8eb', ['arg1' => ($this->pernah_ikut_test_str)]),
			'pekerjaan_orangtua' => __('request_messages.pekerjaan_orang_tua_hanya_boleh_diisi_value_15e8ee', ['arg1' => ($this->pekerjaan_orangtua_str)]),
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
