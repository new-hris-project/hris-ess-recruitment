<?php

namespace App\Http\Resources;

use App\Models\MstDetailPerusahaan;
use Illuminate\Http\Resources\Json\JsonResource;
// use PhpParser\Node\Expr\Cast\Object_;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
		$kode_lokasi = "";
		$nama_lokasi = "";
		$kode_group_perusahaan = "";
		$kode_wilayah_perusahaan = "";

		if ($this->pengguna->biodata->originalWorkPlace->first()) {
			$kode_lokasi = $this->pengguna->biodata->originalWorkPlace->first()->kode_lokasi;
			$nama_lokasi = $this->pengguna->biodata->originalWorkPlace->first()->nama_lokasi;

			$company_detail = MstDetailPerusahaan::where([
				'kode_perusahaan' => $this->pengguna->biodata->riwayatPekerjaan->first()->kode_perusahaan,
				'kode_lokasi_perusahaan' => $kode_lokasi,
			])->first();
			$kode_group_perusahaan = $company_detail ? $company_detail->kode_group_perusahaan : "";
			$kode_wilayah_perusahaan = $company_detail ? $company_detail->kode_wilayah_perusahaan : "";
		} else if ($this->pengguna->biodata->riwayatPekerjaan->first()) {
			$kode_lokasi = $this->pengguna->biodata->riwayatPekerjaan->first()->kode_lokasi;
			$nama_lokasi = $this->pengguna->biodata->riwayatPekerjaan->first()->nama_lokasi;

			$company_detail = MstDetailPerusahaan::where([
				'kode_perusahaan' => $this->pengguna->biodata->riwayatPekerjaan->first()->kode_perusahaan,
				'kode_lokasi_perusahaan' => $kode_lokasi,
			])->first();
			$kode_group_perusahaan = $company_detail ? $company_detail->kode_group_perusahaan : "";
			$kode_wilayah_perusahaan = $company_detail ? $company_detail->kode_wilayah_perusahaan : "";
		}

        $notification_id = "";
        if ($request->has('notification_id')) {
            if (!empty($request->input('notification_id'))) {
                $notification_id = $request->input('notification_id');
            }
        }

        return [
            'id' => (int) $this->id,
            'nik' => $this->pengguna->nik ? (String) $this->pengguna->nik : "",
            'username' => $this->username ? (String) $this->username : "",
            'nama' => $this->pengguna->biodata ? (String) ucwords(strtolower($this->pengguna->biodata->nama_lengkap)) : "",
            'email' => $this->pengguna->biodata ? (String) $this->pengguna->biodata->email_kantor : "",
            'tgl_bergabung' => $this->pengguna->biodata ? (String) $this->pengguna->biodata->tgl_bergabung : "",
            'notification_id' => $notification_id,

            'kode_group_perusahaan' => (String) $kode_group_perusahaan,
            'kode_wilayah_perusahaan' => (String) $kode_wilayah_perusahaan,

            'kode_perusahaan' => $this->pengguna->biodata->riwayatPekerjaan ? (String) $this->pengguna->biodata->riwayatPekerjaan->first()->kode_perusahaan : "",
            'nama_perusahaan' => $this->pengguna->biodata->riwayatPekerjaan ? (String) $this->pengguna->biodata->riwayatPekerjaan->first()->nama_perusahaan : "",
            'group_organisasi' => $this->pengguna->biodata->riwayatPekerjaan->first()->kode_organisasi ? (String) $this->pengguna->biodata->riwayatPekerjaan->first()->organisasi->group_organisasi : "",
            'kode_organisasi' => $this->pengguna->biodata->riwayatPekerjaan->first()->kode_organisasi ? (String) $this->pengguna->biodata->riwayatPekerjaan->first()->kode_organisasi : "",
            'nama_organisasi' => $this->pengguna->biodata->riwayatPekerjaan->first()->nama_organisasi ? (String) $this->pengguna->biodata->riwayatPekerjaan->first()->nama_organisasi : "",
            'kode_jabatan' => $this->pengguna->biodata->riwayatPekerjaan ? (String) $this->pengguna->biodata->riwayatPekerjaan->first()->kode_jabatan : "",
            'nama_jabatan' => $this->pengguna->biodata->riwayatPekerjaan ? (String) $this->pengguna->biodata->riwayatPekerjaan->first()->nama_jabatan : "",
            'kode_tingkat_jabatan' => $this->pengguna->biodata->riwayatPekerjaan ? (String) $this->pengguna->biodata->riwayatPekerjaan->first()->kode_tingkat_jabatan : "",
            'nama_tingkat_jabatan' => $this->pengguna->biodata->riwayatPekerjaan ? (String) $this->pengguna->biodata->riwayatPekerjaan->first()->nama_tingkat_jabatan : "",
            'kode_lokasi' => (String) $kode_lokasi,
            'nama_lokasi' => (String) $nama_lokasi,
        ];
    }
}
