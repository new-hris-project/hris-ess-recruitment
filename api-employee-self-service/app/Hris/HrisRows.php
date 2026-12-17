<?php

namespace App\Hris;

/**
 * full-api, option 2 (the user, 12-12-2026): HRIS data is asked from the HRIS API v1 when a request needs it, never kept.
 * This class turns HRIS API v1 rows into rows shaped like the old hr_master / hr_transaksi tables that the ESS code reads
 * (moved from the former php artisan hris:cache-sync, removed). HrisLive puts them in the in-memory tables of one request.
 * Ids of department/location, company/location and position pairs are derived from their codes (same within a request).
 */
class HrisRows
{
	/** table => columns: the old tables ESS reads (structure of the former copy) */
	public const TABLES = [
		'mst_agama' => 'kode,nama,aktif,created_at,updated_at,created_by,updated_by',
		'mst_bank' => 'kode,nama,kode_bi,aktif,created_at,updated_at,created_by,updated_by',
		'mst_biodata' => 'nik,nama,tanggal_lahir,tempat_lahir,tanggal_bergabung,tanggal_resign,jenis_kelamin,kode_status_pernikahan,kode_agama,kode_etnis,kewarganegaraan,email_kantor,email_pribadi,no_telp_01,no_telp_02,alamat_ktp,alamat_domisili,nomor_npwp,alamat_npwp,nik_superior_01,nik_superior_02,created_at,updated_at,created_by,updated_by',
		'mst_department' => 'kode,nama,kode_tipe_organisasi,parent,aktif,created_at,updated_at,created_by,updated_by',
		'mst_grup_bisnis' => 'kode,nama,kode_unit_bisnis,aktif,created_at,updated_at,created_by,updated_by',
		'mst_grup_tingkat_jabatan' => 'kode,nama,urutan_ptk,created_at,updated_at,created_by,updated_by',
		'mst_institusi_pendidikan' => 'kode,nama,alamat,no_telp,kode_kota,website,aktif,created_at,updated_at,created_by,updated_by',
		'mst_jurusan_pendidikan' => 'kode,nama,aktif,created_at,updated_at,created_by,updated_by',
		'mst_kota' => 'kode,nama,kode_provinsi,aktif,created_at,updated_at,created_by,updated_by,is_province_level,is_kota_besar,tampil_regional',
		'mst_lokasi' => 'kode,nama,kode_lokasi_grup,kode_tipe_lokasi,kode_kota,aktif,created_at,updated_at,created_by,updated_by',
		'mst_lokasi_grup' => 'kode,nama,aktif,created_at,updated_at,created_by,updated_by',
		'mst_negara' => 'kode,nama,aktif,created_at,updated_at,created_by,updated_by',
		'mst_perusahaan' => 'kode,nama,inisial,kode_grup_bisnis,aktif,created_at,updated_at,created_by,updated_by',
		'mst_posisi' => 'kode,nama,kode_tingkat_jabatan_awal,kode_tingkat_jabatan_akhir,aktif,created_at,updated_at,created_by,updated_by',
		'mst_posisi_detail' => 'id,kode_posisi,main_desc,job_desc,job_req_general,job_req_core,job_req_managerial,job_req_teknikal,job_req_sertifikasi,created_at,created_by,updated_at,updated_by',
		'mst_provinsi' => 'kode,nama,kode_negara,aktif,created_at,updated_at,created_by,updated_by',
		'mst_status_pernikahan' => 'kode,nama,aktif,created_at,updated_at,created_by,updated_by',
		'mst_struktur_organisasi_detail' => 'id,id_so,id_trn_posisi,alias,kode_group_tingkat_jabatan,allow_request_ptk,start_date,end_date,id_so_detail,budget,layer,horizontal,created_at,created_by,updated_at,updated_by',
		'mst_tingkat_jabatan' => 'kode,nama,kode_grup_tingkat_jabatan,aktif,created_at,updated_at,created_by,updated_by',
		'mst_tipe_karyawan' => 'kode,nama,bulan,is_ptk,check_so,is_umr,aktif,created_at,updated_at,created_by,updated_by',
		'mst_tipe_lokasi' => 'kode,nama,aktif,created_at,updated_at,created_by,updated_by',
		'mst_tipe_organisasi' => 'kode,nama,aktif,created_at,updated_at,created_by,updated_by',
		'trn_department' => 'id,kode_department,kode_lokasi,created_at,updated_at,created_by,updated_by',
		'trn_detail_perusahaan' => 'id,kode_perusahaan,kode_lokasi,kode_grup_report,kode_region_report,created_at,updated_at,created_by,updated_by',
		'trn_gaji_final' => 'id,nik,tanggal_periode,tanggal_posting,created_at,updated_at',
		'trn_hari_libur' => 'id,date,deskripsi,created_at,updated_at,created_by,updated_by',
		'trn_kartu_tanda_pengenal' => 'id,nik,tipe_kartu,nomor_kartu,tanggal_kadaluarsa,file_path,created_at,updated_at,created_by,updated_by',
		'trn_keluarga' => 'id,nik,relasi,nama_keluarga,tanggal_lahir,tanggal_nikah,kode_status_pernikahan,hidup,jenis_kelamin,nik_karyawan,created_at,updated_at,created_by,updated_by,is_working,is_student,student_until',
		'trn_pendidikan' => 'id,nik,kode_institusi,kode_jurusan_pendidikan,tingkat_pendidikan,nama_fakultas,nilai,gpa_score,tahun_mulai,tahun_akhir,is_last_education,created_at,updated_at,created_by,updated_by',
		'trn_pengalaman_kerja' => 'id,nik,nama_jabatan,nama_perusahaan,tanggal_awal,tanggal_akhir,created_at,updated_at,created_by,updated_by',
		'trn_posisi' => 'id,id_trn_department,kode_posisi,created_at,updated_at,created_by,updated_by',
		'trn_riwayat_detail_perusahaan' => 'id,nik,id_detail_perusahaan,tanggal_awal,tanggal_akhir,tanggal_akhir_kontrak,created_at,updated_at,created_by,updated_by',
		'trn_riwayat_posisi' => 'id,nik,id_posisi,tanggal_awal,tanggal_akhir,tanggal_akhir_kontrak,created_at,updated_at,created_by,updated_by',
		'trn_riwayat_tingkat_jabatan' => 'id,nik,kode_tingkat_jabatan,tanggal_awal,tanggal_akhir,tanggal_akhir_kontrak,created_at,updated_at,created_by,updated_by',
		'trn_riwayat_tipe_karyawan' => 'id,nik,kode_tipe_karyawan,tanggal_awal,tanggal_akhir,tanggal_akhir_kontrak,created_at,updated_at,created_by,updated_by',
		'trn_struktur_organisasi' => 'id,id_so_detail,nik,start_date,end_date,created_at,updated_at,created_by,updated_by',
	];

	/** HRIS API master name => [table, row mapper name] */
	public const MASTERS = [
		'mst_agama' => 'religions', 'mst_status_pernikahan' => 'marital-statuses', 'mst_negara' => 'countries',
		'mst_lokasi_grup' => 'location-groups', 'mst_tipe_lokasi' => 'location-types', 'mst_tipe_organisasi' => 'organization-types',
		'mst_jurusan_pendidikan' => 'majors', 'mst_grup_bisnis' => 'business-groups', 'mst_perusahaan' => 'companies',
		'mst_provinsi' => 'provinces', 'mst_kota' => 'cities', 'mst_lokasi' => 'locations', 'mst_department' => 'departments',
		'mst_tingkat_jabatan' => 'job-levels', 'mst_grup_tingkat_jabatan' => 'job-level-groups', 'mst_tipe_karyawan' => 'employee-types',
		'mst_bank' => 'banks', 'mst_institusi_pendidikan' => 'schools', 'mst_posisi' => 'job-titles', 'mst_posisi_detail' => 'job-titles',
		'trn_hari_libur' => 'holidays',
	];

	/** employee tables: one row each per employee, from the employee record */
	public const EMPLOYEE = ['mst_biodata', 'trn_riwayat_posisi', 'trn_riwayat_tingkat_jabatan', 'trn_riwayat_detail_perusahaan', 'trn_riwayat_tipe_karyawan'];

	/** detail tables => employees/{no}/{type} */
	public const DETAILS = ['trn_keluarga' => 'family', 'trn_pendidikan' => 'education', 'trn_pengalaman_kerja' => 'work-experience',
		'trn_kartu_tanda_pengenal' => 'id-cards'];

	public const PAIRS = ['trn_department', 'trn_detail_perusahaan', 'trn_posisi'];

	public const ORG = ['mst_struktur_organisasi_detail', 'trn_struktur_organisasi'];

	// ---- masters -------------------------------------------------------------------------------------------------

	/** the rows of one master table from the HRIS API rows of its master */
	/** NOT NULL defaults of the former copy (database/sql/2026_12_11_full_api_hris_cache.sql): used when a row leaves the column out */
	public const DEFAULTS = [
		'mst_agama' => ['aktif' => 1],
		'mst_bank' => ['aktif' => 1],
		'mst_biodata' => ['jenis_kelamin' => 'L'],
		'mst_grup_bisnis' => ['aktif' => 1],
		'mst_institusi_pendidikan' => ['aktif' => 1],
		'mst_jurusan_pendidikan' => ['aktif' => 1],
		'mst_kota' => ['aktif' => 1, 'is_province_level' => 0, 'is_kota_besar' => 0, 'tampil_regional' => 1],
		'mst_lokasi' => ['aktif' => 1],
		'mst_lokasi_grup' => ['aktif' => 1],
		'mst_negara' => ['aktif' => 1],
		'mst_perusahaan' => ['aktif' => 1],
		'mst_posisi' => ['aktif' => 1],
		'mst_provinsi' => ['aktif' => 1],
		'mst_status_pernikahan' => ['aktif' => 1],
		'mst_struktur_organisasi_detail' => ['allow_request_ptk' => 0, 'budget' => 1, 'layer' => 1, 'horizontal' => 1],
		'mst_tingkat_jabatan' => ['kode_grup_tingkat_jabatan' => 'C', 'aktif' => 1],
		'mst_tipe_karyawan' => ['is_ptk' => 0, 'check_so' => 1, 'is_umr' => 1, 'aktif' => 1],
		'mst_tipe_lokasi' => ['aktif' => 1],
		'mst_tipe_organisasi' => ['aktif' => 1],
		'trn_keluarga' => ['hidup' => 1, 'is_working' => 0, 'is_student' => 0],
	];

	public static function master(string $table, array $rows, callable $businessUnits): array
	{
		$base = fn (array $r) => ['kode' => $r['code'], 'nama' => self::s($r['name'] ?? '', 100), 'aktif' => ($r['active'] ?? true) ? 1 : 0];
		$at = fn (array $r, string $k) => ($v = $r['attributes'][$k] ?? null) === '' ? null : $v;

		$out = match ($table) {
			'mst_grup_bisnis' => (function () use ($rows, $base, $businessUnits) {
				$unitOf = collect($businessUnits())->mapWithKeys(fn ($u) => [(string) ($u['attributes']['kode_grup_bisnis'] ?? '') => $u['code']])->all();

				return array_map(fn ($r) => $base($r) + ['kode_unit_bisnis' => $unitOf[$r['code']] ?? ''], $rows);
			})(),
			'mst_perusahaan' => array_map(fn ($r) => $base($r) + ['inisial' => self::s($at($r, 'inisial') ?? $r['code'], 5),
				'kode_grup_bisnis' => $at($r, 'kode_grup_bisnis') ?? ''], $rows),
			'mst_provinsi' => array_map(fn ($r) => $base($r) + ['kode_negara' => $at($r, 'kode_negara')], $rows),
			'mst_kota' => array_map(fn ($r) => $base($r) + ['kode_provinsi' => $at($r, 'kode_provinsi') ?? $r['parent_code'] ?? '',
				'is_kota_besar' => self::yn($at($r, 'is_kota_besar')), 'tampil_regional' => self::yn($at($r, 'tampil_regional'))], $rows),
			'mst_lokasi' => array_map(fn ($r) => $base($r) + ['kode_lokasi_grup' => $at($r, 'kode_lokasi_grup') ?? '',
				'kode_tipe_lokasi' => $at($r, 'kode_tipe_lokasi') ?? '', 'kode_kota' => $at($r, 'kode_kota') ?? ''], $rows),
			// attributes.parent_code = the old mst_department.parent (the top-level parent_code of HRIS can differ)
			'mst_department' => array_map(fn ($r) => $base($r) + ['kode_tipe_organisasi' => $at($r, 'kode_tipe_organisasi') ?? '',
				'parent' => $at($r, 'parent_code') ?? $r['parent_code'] ?? null], $rows),
			'mst_tingkat_jabatan' => array_map(fn ($r) => $base($r) + ['kode_grup_tingkat_jabatan' => $at($r, 'kode_jl_group')], $rows),
			// HRIS sends ptk_order (1 = lowest group) instead of the typed urutan_ptk; kept as its letter (1 = A, ...)
			'mst_grup_tingkat_jabatan' => array_map(fn ($r) => ['kode' => $r['code'], 'nama' => self::s($r['name'] ?? '', 100),
				'urutan_ptk' => is_numeric($o = $at($r, 'ptk_order')) && (int) $o >= 1 && (int) $o <= 26 ? chr(64 + (int) $o) : $at($r, 'urutan_ptk')], $rows),
			'mst_tipe_karyawan' => array_map(fn ($r) => $base($r) + ['bulan' => is_numeric($at($r, 'bulan')) ? (int) $at($r, 'bulan') : null,
				'is_ptk' => self::yn($at($r, 'allow_ptk')), 'check_so' => self::yn($at($r, 'check_so'))], $rows),
			'mst_bank' => array_map(fn ($r) => $base($r) + ['kode_bi' => $at($r, 'kode_bi') ?? ''], $rows),
			'mst_institusi_pendidikan' => array_map(fn ($r) => $base($r) + ['alamat' => $at($r, 'alamat'),
				'no_telp' => self::s($at($r, 'no_telp'), 10), 'kode_kota' => $at($r, 'kode_kota') ?? '', 'website' => $at($r, 'website')], $rows),
			'mst_posisi' => array_map(fn ($r) => $base($r) + ['kode_tingkat_jabatan_awal' => $at($r, 'level_start'),
				'kode_tingkat_jabatan_akhir' => $at($r, 'level_end')], $rows),
			'mst_posisi_detail' => array_map(fn ($r) => ['id' => self::rid((string) $r['code']), 'kode_posisi' => $r['code'], 'main_desc' => $at($r, 'jd_purpose'),
				'job_desc' => $at($r, 'jd_resp'), 'job_req_general' => $at($r, 'js_skill'), 'job_req_core' => null, 'job_req_managerial' => null,
				'job_req_teknikal' => null, 'job_req_sertifikasi' => $at($r, 'js_cert')], $rows),
			'trn_hari_libur' => array_values(array_filter(array_map(fn ($r) => ['id' => self::rid((string) $r['code']),
				'date' => $at($r, 'tanggal') ?? $r['effective_from'] ?? null, 'deskripsi' => $at($r, 'deskripsi') ?? $r['name']],
				// an inactive holiday is no holiday, the same rule as HRIS (attendance and leave read Active only)
				array_values(array_filter($rows, fn ($r) => $r['active'] ?? true))), fn ($h) => $h['date'])),
			default => array_map($base, $rows),
		};

		// full-api, option 2: created_at / updated_at = the record's updated_at in HRIS (the copy had the time it was filled)
		$stamp = fn (array $r) => ($u = self::stamp($r['updated_at'] ?? null)) ? ['created_at' => $u, 'updated_at' => $u] : [];
		$byId = $table === 'trn_hari_libur' ? array_column(array_map(fn ($r) => ['i' => self::rid((string) $r['code']), 's' => $stamp($r)], $rows), 's', 'i') : [];
		foreach ($out as $i => $row) {
			$out[$i] = $row + ($table === 'trn_hari_libur' ? ($byId[$row['id']] ?? []) : $stamp($rows[$i] ?? []));
		}

		return $out;
	}

	/** an API time as the old DATETIME (app timezone), or null */
	public static function stamp(?string $time): ?string
	{
		try {
			return $time ? \Illuminate\Support\Carbon::parse($time)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s') : null;
		} catch (\Throwable) {
			return null;
		}
	}

	// ---- pairs: department/location, company/location, position ---------------------------------------------------

	public static function deptId(?string $dept, ?string $loc): ?int
	{
		return $dept && $loc ? self::code('d|' . $dept . '|' . $loc) : null;
	}

	public static function compId(?string $comp, ?string $loc): ?int
	{
		return $comp && $loc ? self::code('c|' . $comp . '|' . $loc) : null;
	}

	public static function posId(?string $dept, ?string $loc, ?string $pos): ?int
	{
		return $pos && $dept && $loc ? self::code('p|' . $dept . '|' . $loc . '|' . $pos) : null;
	}

	/** the pair rows of one department/location, company/location or position */
	public static function pairRows(?string $dept, ?string $loc, ?string $pos, ?string $comp = null): array
	{
		$out = [];
		if ($d = self::deptId($dept, $loc)) {
			$out['trn_department'][] = ['id' => $d, 'kode_department' => $dept, 'kode_lokasi' => $loc];
			if ($p = self::posId($dept, $loc, $pos)) {
				$out['trn_posisi'][] = ['id' => $p, 'id_trn_department' => $d, 'kode_posisi' => $pos];
			}
		}
		if ($c = self::compId($comp, $loc)) {
			$out['trn_detail_perusahaan'][] = ['id' => $c, 'kode_perusahaan' => $comp, 'kode_lokasi' => $loc];
		}

		return $out;
	}

	// ---- employees -----------------------------------------------------------------------------------------------

	/** table => rows for HRIS API employee records (biodata, one current history row each, and their pair rows) */
	public static function employees(array $rows): array
	{
		$out = [];
		foreach ($rows as $e) {
			$nik = (string) $e['employee_no'];
			$out['mst_biodata'][] = ['nik' => $nik, 'nama' => self::s($e['full_name'] ?? '', 100), 'tanggal_lahir' => $e['birth_date'] ?? '1900-01-01',
				'tempat_lahir' => self::s($e['birth_place'] ?? '', 15), 'tanggal_bergabung' => $e['join_date'] ?? null,
				'tanggal_resign' => $e['termination_date'] ?? null, 'jenis_kelamin' => ['M' => 'L', 'F' => 'P'][$e['gender'] ?? ''] ?? null,
				'kode_status_pernikahan' => (string) ($e['marital_status_code'] ?? ''), 'kode_agama' => (string) ($e['religion_code'] ?? ''),
				'kode_etnis' => $e['ethnic_code'] ?? null, 'kewarganegaraan' => self::s($e['nationality_code'] ?? '', 3),
				'email_kantor' => $e['office_email'] ?? null, 'email_pribadi' => $e['personal_email'] ?? null,
				'no_telp_01' => self::s($e['phone_1'] ?? null, 15), 'no_telp_02' => self::s($e['phone_2'] ?? null, 15),
				'alamat_ktp' => self::s($e['id_card_address'] ?? null, 300), 'alamat_domisili' => self::s($e['domicile_address'] ?? null, 300),
				'nomor_npwp' => self::s($e['npwp'] ?? null, 20), 'alamat_npwp' => self::s($e['npwp_address'] ?? null, 300),
				'nik_superior_01' => $e['superior_1'] ?? null, 'nik_superior_02' => $e['superior_2'] ?? null];
			// one current history row per employee (HRIS API v1 gives no history), id = the employee's own
			$h = ['id' => self::rid($nik), 'nik' => $nik, 'tanggal_awal' => $e['join_date'] ?? '1900-01-01', 'tanggal_akhir' => null];
			$dept = $e['department_code'] ?? null;
			$loc = $e['location_code'] ?? null;
			foreach (self::pairRows($dept, $loc, $e['job_title_code'] ?? null, $e['company_code'] ?? null) as $t => $r) {
				$out[$t] = array_merge($out[$t] ?? [], $r);
			}
			if ($p = self::posId($dept, $loc, $e['job_title_code'] ?? null)) {
				$out['trn_riwayat_posisi'][] = $h + ['id_posisi' => $p];
			}
			if (!empty($e['job_level_code'])) {
				$out['trn_riwayat_tingkat_jabatan'][] = $h + ['kode_tingkat_jabatan' => $e['job_level_code']];
			}
			if ($c = self::compId($e['company_code'] ?? null, $loc)) {
				$out['trn_riwayat_detail_perusahaan'][] = $h + ['id_detail_perusahaan' => $c];
			}
			if (!empty($e['employee_type_code'])) {
				$out['trn_riwayat_tipe_karyawan'][] = $h + ['kode_tipe_karyawan' => $e['employee_type_code']];
			}
		}

		return $out;
	}

	// ---- organization structure ----------------------------------------------------------------------------------

	/** table => rows from org/slots?history=1 (ended slots and past holders too, like the old tables) */
	public static function org(array $slots): array
	{
		$out = ['mst_struktur_organisasi_detail' => [], 'trn_struktur_organisasi' => []];
		$n = 0;
		foreach ($slots as $s) {
			$id = (int) $s['so_detail_id'];
			$dept = $s['department_code'] ?? null;
			$loc = $s['location_code'] ?? null;
			foreach (self::pairRows($dept, $loc, $s['position_code'] ?? null) as $t => $r) {
				$out[$t] = array_merge($out[$t] ?? [], $r);
			}
			$out['mst_struktur_organisasi_detail'][] = ['id' => $id, 'id_so' => $s['so_id'] ?? null, 'id_so_detail' => $s['parent_so_detail_id'] ?? null,
				'id_trn_posisi' => self::posId($dept, $loc, $s['position_code'] ?? null) ?? 0,
				'alias' => $s['alias'] ?? null, 'kode_group_tingkat_jabatan' => (string) ($s['job_level_group_code'] ?? ''),
				'allow_request_ptk' => !empty($s['allow_request_ptk']) ? 1 : 0, 'start_date' => $s['start_date'] ?? '1900-01-01',
				'end_date' => $s['end_date'] ?? null, 'budget' => $s['budget'] ?? null, 'layer' => $s['layer'] ?? null,
				'horizontal' => $s['horizontal'] ?? null];
			foreach ($s['holders'] ?? [] as $h) {
				$out['trn_struktur_organisasi'][] = ['id' => ++$n, 'id_so_detail' => $id, 'nik' => (string) $h['employee_no'],
					'start_date' => $h['start_date'] ?? '1900-01-01', 'end_date' => $h['end_date'] ?? null];
			}
		}

		return $out;
	}

	// ---- family, education, work experience, id cards -------------------------------------------------------------

	/**
	 * The row mapper of one detail table. $ctx: schools / majors (lower name => code), relations (family-relations master),
	 * marital (lower name => code), genders (nik => L/P).
	 */
	public static function detailMapper(string $table, array $ctx): callable
	{
		return match ($table) {
			// The HRIS family form stores the name of master /family_relation (Spouse, Child, ...; old rows Istri / Anak ...) and of
			// /status_pernikahan (Nikah). Spouse = Istri / Suami by the member's gender, else the other gender of the employee.
			'trn_keluarga' => function (string $nik, array $d) use ($ctx) {
				$old = ['child' => 'Anak', 'anak' => 'Anak', 'father' => 'Ayah', 'ayah' => 'Ayah', 'mother' => 'Ibu', 'ibu' => 'Ibu',
					'istri' => 'Istri', 'wife' => 'Istri', 'suami' => 'Suami', 'husband' => 'Suami', 'spouse' => 'Spouse'];
				$marital = $ctx['marital'];
				$codes = array_flip(array_values($marital));
				$a = $d['attributes'] ?? [];
				$word = strtolower(trim((string) ($a['rel'] ?? '')));
				$rel = $old[$ctx['relations'][$word] ?? $word] ?? $old[$word] ?? null;
				$jk = match (strtoupper(substr((string) ($a['jk'] ?? ''), 0, 1))) {
					'M', 'L' => 'L', 'F', 'P' => 'P', default => null,
				};
				if ($rel === 'Spouse') {
					$jk ??= ['L' => 'P', 'P' => 'L'][$ctx['genders'][$nik] ?? ''] ?? null;
					$rel = ['L' => 'Suami', 'P' => 'Istri'][$jk] ?? null;
				}
				if ($rel === null) {
					return null;
				}
				$jk ??= in_array($rel, ['Ayah', 'Suami'], true) ? 'L' : (in_array($rel, ['Ibu', 'Istri'], true) ? 'P' : 'L');
				$kawin = trim((string) ($a['kawin'] ?? ''));

				return ['relasi' => $rel, 'nama_keluarga' => self::s($a['nama'] ?? $d['name'] ?? '', 50),
					'tanggal_lahir' => self::date($a['tgl'] ?? null) ?? '1900-01-01', 'tanggal_nikah' => self::date($a['tgl_nikah'] ?? null),
					'kode_status_pernikahan' => isset($codes[$kawin]) ? $kawin : ($marital[mb_strtolower($kawin)] ?? ''), 'hidup' => ($a['hidup'] ?? 'Yes') === 'No' ? 0 : 1,
					'jenis_kelamin' => $jk, 'nik_karyawan' => ($n = trim((string) ($a['nik_karyawan'] ?? ''))) === '' ? null : self::s($n, 10),
					'is_working' => self::working($a['kerja'] ?? null), 'is_student' => self::yn($a['siswa'] ?? null) ?? 0,
					'student_until' => null];
			},
			'trn_pendidikan' => function (string $nik, array $d) use ($ctx) {
				$level = ['S1' => 'BACHELOR', 'S2' => 'MASTER', 'S3' => 'DOCTORAL', 'D1' => 'DIPLOMA', 'D2' => 'DIPLOMA', 'D3' => 'DIPLOMA',
					'D4' => 'DIPLOMA', 'SMA' => 'SENIOR HIGH SCHOOL', 'SMK' => 'SENIOR HIGH SCHOOL', 'SMP' => 'JUNIOR HIGH SCHOOL', 'SD' => 'PRIMARY SCHOOL'];
				$levels = ['BACHELOR', 'SENIOR HIGH SCHOOL', 'PRIMARY SCHOOL', 'JUNIOR HIGH SCHOOL', 'DIPLOMA', 'MASTER', 'CERTIFICATION', 'DOCTORAL'];
				$a = $d['attributes'] ?? [];
				$j = strtoupper((string) ($a['jenjang'] ?? $d['type_code'] ?? ''));
				$hasil = strtoupper((string) ($a['hasil'] ?? ''));

				return ['kode_institusi' => $ctx['schools'][mb_strtolower((string) ($a['inst'] ?? $d['name'] ?? ''))] ?? '',
					'kode_jurusan_pendidikan' => $ctx['majors'][mb_strtolower((string) ($a['jurusan'] ?? ''))] ?? '',
					'tingkat_pendidikan' => $level[$j] ?? (in_array($j, $levels, true) ? $j : 'CERTIFICATION'),
					'nama_fakultas' => self::s($a['fakultas'] ?? null, 100),
					'nilai' => in_array($hasil, ['LULUS', 'TIDAK LULUS', 'BELUM LULUS'], true) ? $hasil : 'LULUS',
					'gpa_score' => is_numeric($a['ipk'] ?? null) ? (float) $a['ipk'] : null,
					'tahun_mulai' => self::year($a['mulai_th'] ?? null), 'tahun_akhir' => self::year($a['lulus'] ?? null),
					'is_last_education' => self::yn($a['terakhir'] ?? null) ?? 0];
			},
			'trn_pengalaman_kerja' => function (string $nik, array $d) {
				$a = $d['attributes'] ?? [];

				return ['nama_jabatan' => self::s($a['jab'] ?? '', 100), 'nama_perusahaan' => self::s($a['pers'] ?? $d['name'] ?? '', 100),
					'tanggal_awal' => self::date($a['mulai'] ?? $d['date_from'] ?? null) ?? '1900-01-01',
					'tanggal_akhir' => self::date($a['akhir'] ?? $d['date_to'] ?? null)];
			},
			// HRIS gives only the masked number (****1234): a lookup by the full number goes to employees/by-id-card
			'trn_kartu_tanda_pengenal' => function (string $nik, array $d) {
				$a = $d['attributes'] ?? [];
				$tipe = $a['tipe'] ?? $d['type_code'] ?? '';
				if (!in_array($tipe, ['KTP', 'Kartu Keluarga', 'KITAS', 'Paspor'], true) || empty($d['number'])) {
					return null;
				}

				return ['tipe_kartu' => $tipe, 'nomor_kartu' => self::s($d['number'], 50), 'tanggal_kadaluarsa' => self::date($a['exp'] ?? $d['date_to'] ?? null)];
			},
		};
	}

	// ---- helpers -------------------------------------------------------------------------------------------------

	/** a stable numeric id from a NIK (or code) and a sequence (the family id of Medical claims = NIK x 100 + sequence) */
	public static function rid(string $key, int $seq = 0): int
	{
		$base = ctype_digit($key) && strlen($key) <= 15 ? (int) $key : crc32($key);

		return $base * 100 + $seq;
	}

	/** a stable positive id from a text key */
	private static function code(string $key): int
	{
		return crc32($key) ?: 1;
	}

	/** Family work status: the HRIS master code (WRK / NWRK, since 12-12-2026) or the Yes/No of older rows. */
	public static function working($v): int
	{
		return strtoupper(trim((string) $v)) === 'WRK' ? 1 : (self::yn($v) ?? 0);
	}

	public static function yn($v): ?int
	{
		if ($v === null || $v === '') {
			return null;
		}

		return in_array(strtolower((string) $v), ['1', 'yes', 'y', 'true', 'ya'], true) ? 1 : 0;
	}

	public static function s($v, int $max): ?string
	{
		return $v === null ? null : mb_substr((string) $v, 0, $max);
	}

	public static function date($v): ?string
	{
		return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? substr($v, 0, 10) : null;
	}

	public static function year($v): ?int
	{
		return is_numeric($v) && (int) $v >= 1901 && (int) $v <= 2155 ? (int) $v : null;
	}
}
