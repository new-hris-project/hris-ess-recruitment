<?php

namespace App\Support;

/**
 * full-api: the employee part of the login answer, from the HRIS API v1. Same keys and the same empty values ("") as
 * before, when it was read from mst_biodata + trn_riwayat_* + trn_posisi + trn_department (mobile and web read it).
 */
class LoginProfile
{
	public static function build(array $e, ?string $notificationId): array
	{
		$location = HrisApi::master('locations', $e['location_code'] ?? null);
		$department = HrisApi::master('departments', $e['department_code'] ?? null);
		$orgType = HrisApi::master('organization-types', $department['attributes']['kode_tipe_organisasi'] ?? null);

		return [
			'nik' => (string) $e['employee_no'],
			'nama' => $e['full_name'] ?? '',
			'email' => $e['office_email'] ?? $e['personal_email'] ?? '',
			'no_telp' => $e['phone_1'] ?? $e['phone_2'] ?? '',
			'photo' => '',
			'tgl_bergabung' => $e['join_date'] ?? null,
			'notification_id' => $notificationId,

			'kode_group_perusahaan' => $e['business_group_code'] ?? '',
			'kode_wilayah_perusahaan' => $location['attributes']['kode_lokasi_grup'] ?? '',

			'kode_perusahaan' => $e['company_code'] ?? '',
			'nama_perusahaan' => $e['company_name'] ?? '',
			'group_department' => $orgType['name'] ?? '',
			'kode_department' => $e['department_code'] ?? '',
			'nama_department' => $e['department_name'] ?? '',
			'kode_tingkat_jabatan' => $e['job_level_code'] ?? '',
			'nama_tingkat_jabatan' => $e['job_level_name'] ?? '',
			// "posisi" of the old tables is the job title (mst_posisi); never the alias of an organisation slot
			'kode_posisi' => $e['job_title_code'] ?? '',
			'nama_posisi' => $e['job_title_name'] ?? '',
			'kode_lokasi' => $e['location_code'] ?? '',
			'nama_lokasi' => $e['location_name'] ?? '',
		];
	}
}
