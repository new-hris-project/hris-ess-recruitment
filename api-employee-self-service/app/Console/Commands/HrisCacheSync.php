<?php

namespace App\Console\Commands;

use App\Support\HrisApi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * full-api: fills the HRIS copy of api-ess (HRIS_CACHE_DATABASE, tables named like the old hr_master / hr_transaksi
 * tables, structure in database/sql/2026_12_11_full_api_hris_cache.sql) from the HRIS API v1 only. api-ess reads that
 * copy and never connects to the old HRIS databases. Nothing else writes the copy.
 *
 * Without --full only the employees changed since the last run (and their family, education, work experience, id cards)
 * are fetched again; masters and the organization structure are always fetched whole (small lists).
 * Ids of the copy (positions, department/location pairs, histories, details) are its own: nothing outside it keeps them.
 */
class HrisCacheSync extends Command
{
	protected $signature = 'hris:cache-sync {--full : every employee and detail again, rows HRIS no longer gives are removed}
		{--nik=* : only these employees (and their details), e.g. from the HRIS webhook}';

	protected $description = 'Fill the HRIS copy of api-ess from the HRIS API v1';

	private string $db = '';

	/** "dept|loc" => trn_department.id, "comp|loc" => trn_detail_perusahaan.id, "deptId|pos" => trn_posisi.id */
	private array $dept = [];
	private array $comp = [];
	private array $pos = [];

	public function handle(): int
	{
		$cache = resolve('db_hris_cache');
		if (!$cache) {
			$this->error('HRIS_CACHE_DATABASE is not set.');
			return self::FAILURE;
		}
		$this->db = resolve('db_prefix') . $cache . '.';
		$full = (bool) $this->option('full');
		$started = now('Asia/Jakarta');

		try {
			if ($only = array_values(array_filter(array_map('strval', (array) $this->option('nik'))))) {
				$this->loadPairs();
				$rows = array_map(fn ($nik) => HrisApi::get('employees/' . rawurlencode($nik))['data'] ?? null, $only);
				$this->details($this->employees(null, false, array_values(array_filter($rows))), false);
				$this->info('HRIS copy filled for ' . count($only) . ' employee(s).');

				return self::SUCCESS;
			}
			$this->masters();
			$this->org();
			$since = $full ? null : DB::table($this->t('cache_sync_state'))->where('part', 'employees')->value('synced_at');
			$niks = $this->employees($since ? \Carbon\Carbon::parse($since, 'Asia/Jakarta')->subMinutes(10) : null, $full);
			$this->details($niks, $full);
			$this->mark('employees', $started, count($niks));
		} catch (\RuntimeException $e) {
			$this->error($e->getMessage());
			return self::FAILURE;
		}
		$this->info('HRIS copy filled.');

		return self::SUCCESS;
	}

	// ---- masters -------------------------------------------------------------------------------------------------

	private function masters(): void
	{
		$m = fn (string $name) => HrisApi::all('masters/' . $name);
		$base = fn (array $r) => ['kode' => $r['code'], 'nama' => $this->s($r['name'] ?? '', 100), 'aktif' => ($r['active'] ?? true) ? 1 : 0];
		$at = fn (array $r, string $k) => ($v = $r['attributes'][$k] ?? null) === '' ? null : $v;

		$simple = ['religions' => 'mst_agama', 'marital-statuses' => 'mst_status_pernikahan', 'countries' => 'mst_negara',
			'location-groups' => 'mst_lokasi_grup', 'location-types' => 'mst_tipe_lokasi', 'organization-types' => 'mst_tipe_organisasi',
			'majors' => 'mst_jurusan_pendidikan'];
		foreach ($simple as $name => $table) {
			$this->replace($table, array_map($base, $m($name)), 'kode');
		}

		$units = collect($m('business-units'));
		$unitOf = $units->mapWithKeys(fn ($u) => [(string) ($u['attributes']['kode_grup_bisnis'] ?? '') => $u['code']])->all();
		$this->replace('mst_grup_bisnis', array_map(fn ($r) => $base($r) + ['kode_unit_bisnis' => $unitOf[$r['code']] ?? ''], $m('business-groups')), 'kode');
		$this->replace('mst_perusahaan', array_map(fn ($r) => $base($r) + ['inisial' => $this->s($at($r, 'inisial') ?? $r['code'], 5),
			'kode_grup_bisnis' => $at($r, 'kode_grup_bisnis') ?? ''], $m('companies')), 'kode');
		$this->replace('mst_provinsi', array_map(fn ($r) => $base($r) + ['kode_negara' => $at($r, 'kode_negara')], $m('provinces')), 'kode');
		$this->replace('mst_kota', array_map(fn ($r) => $base($r) + ['kode_provinsi' => $at($r, 'kode_provinsi') ?? $r['parent_code'] ?? '',
			'is_kota_besar' => $this->yn($at($r, 'is_kota_besar')), 'tampil_regional' => $this->yn($at($r, 'tampil_regional'))], $m('cities')), 'kode');
		$this->replace('mst_lokasi', array_map(fn ($r) => $base($r) + ['kode_lokasi_grup' => $at($r, 'kode_lokasi_grup') ?? '',
			'kode_tipe_lokasi' => $at($r, 'kode_tipe_lokasi') ?? '', 'kode_kota' => $at($r, 'kode_kota') ?? ''], $m('locations')), 'kode');
		$this->replace('mst_department', array_map(fn ($r) => $base($r) + ['kode_tipe_organisasi' => $at($r, 'kode_tipe_organisasi') ?? '',
			// attributes.parent_code = the old mst_department.parent (the top-level parent_code of HRIS can differ)
			'parent' => $at($r, 'parent_code') ?? $r['parent_code'] ?? null], $m('departments')), 'kode');
		$this->replace('mst_tingkat_jabatan', array_map(fn ($r) => $base($r) + ['kode_grup_tingkat_jabatan' => $at($r, 'kode_jl_group')], $m('job-levels')), 'kode');
		$this->replace('mst_grup_tingkat_jabatan', array_map(fn ($r) => ['kode' => $r['code'], 'nama' => $this->s($r['name'] ?? '', 100),
			// full-api: HRIS sends ptk_order (1 = lowest group) instead of the typed urutan_ptk; kept as its letter (1 = A, ...)
			'urutan_ptk' => is_numeric($o = $at($r, 'ptk_order')) && (int) $o >= 1 && (int) $o <= 26 ? chr(64 + (int) $o) : $at($r, 'urutan_ptk')], $m('job-level-groups')), 'kode');
		$this->replace('mst_tipe_karyawan', array_map(fn ($r) => $base($r) + ['bulan' => is_numeric($at($r, 'bulan')) ? (int) $at($r, 'bulan') : null,
			'is_ptk' => $this->yn($at($r, 'allow_ptk')), 'check_so' => $this->yn($at($r, 'check_so'))], $m('employee-types')), 'kode');
		$this->replace('mst_bank', array_map(fn ($r) => $base($r) + ['kode_bi' => $at($r, 'kode_bi') ?? ''], $m('banks')), 'kode');
		$this->replace('mst_institusi_pendidikan', array_map(fn ($r) => $base($r) + ['alamat' => $at($r, 'alamat'),
			'no_telp' => $this->s($at($r, 'no_telp'), 10), 'kode_kota' => $at($r, 'kode_kota') ?? '', 'website' => $at($r, 'website')], $m('schools')), 'kode');

		$titles = $m('job-titles');
		$this->replace('mst_posisi', array_map(fn ($r) => $base($r) + ['kode_tingkat_jabatan_awal' => $at($r, 'level_start'),
			'kode_tingkat_jabatan_akhir' => $at($r, 'level_end')], $titles), 'kode');
		$this->replace('mst_posisi_detail', array_map(fn ($r) => ['kode_posisi' => $r['code'], 'main_desc' => $at($r, 'jd_purpose'),
			'job_desc' => $at($r, 'jd_resp'), 'job_req_general' => $at($r, 'js_skill'), 'job_req_core' => null, 'job_req_managerial' => null,
			'job_req_teknikal' => null, 'job_req_sertifikasi' => $at($r, 'js_cert')], $titles), 'kode_posisi');

		$holidays = array_map(fn ($r) => ['id' => $this->rid($r['code']), 'date' => $at($r, 'tanggal') ?? $r['effective_from'],
			'deskripsi' => $at($r, 'deskripsi') ?? $r['name']], $m('holidays'));
		$this->replace('trn_hari_libur', array_values(array_filter($holidays, fn ($h) => $h['date'])), 'id');

		// pairs: own ids, kept by their codes; positions point at the department/location pair of the copy
		$this->loadPairs();
		foreach ($m('department-locations') as $r) {
			$this->deptId($at($r, 'kode_department'), $at($r, 'kode_lokasi'));
		}
		foreach ($m('company-locations') as $r) {
			$this->compId($at($r, 'kode_perusahaan'), $at($r, 'kode_lokasi'));
		}
		foreach ($m('positions') as $r) {
			$this->posId($at($r, 'kode_department'), $at($r, 'kode_lokasi'), $at($r, 'kode_posisi'));
		}
		$this->mark('masters', now('Asia/Jakarta'), count($titles));
	}

	// ---- organization structure ----------------------------------------------------------------------------------

	private function org(): void
	{
		// with history: ended slots and past holders too (PTK: who is replaced, vacant since), like the old tables
		$slots = HrisApi::all('org/slots', ['history' => 1]);
		$details = $holders = [];
		foreach ($slots as $s) {
			$id = (int) $s['so_detail_id'];
			$details[] = ['id' => $id, 'id_so' => $s['so_id'] ?? null, 'id_so_detail' => $s['parent_so_detail_id'] ?? null,
				'id_trn_posisi' => $this->posId($s['department_code'] ?? null, $s['location_code'] ?? null, $s['position_code'] ?? null) ?? 0,
				'alias' => $s['alias'] ?? null, 'kode_group_tingkat_jabatan' => (string) ($s['job_level_group_code'] ?? ''),
				'allow_request_ptk' => !empty($s['allow_request_ptk']) ? 1 : 0, 'start_date' => $s['start_date'] ?? '1900-01-01',
				'end_date' => $s['end_date'] ?? null, 'budget' => $s['budget'] ?? null, 'layer' => $s['layer'] ?? null,
				'horizontal' => $s['horizontal'] ?? null];
			foreach ($s['holders'] ?? [] as $h) {
				$holders[] = ['id_so_detail' => $id, 'nik' => (string) $h['employee_no'], 'start_date' => $h['start_date'] ?? '1900-01-01', 'end_date' => $h['end_date'] ?? null];
			}
		}
		$this->replace('mst_struktur_organisasi_detail', $details, 'id');
		// holders: kept by (slot, nik, start); the ones HRIS no longer gives are removed
		$this->upsert('trn_struktur_organisasi', $holders);
		$keep = array_map(fn ($h) => $h['id_so_detail'] . '|' . $h['nik'] . '|' . $h['start_date'], $holders);
		DB::table($this->t('trn_struktur_organisasi'))->get(['id', 'id_so_detail', 'nik', 'start_date'])
			->reject(fn ($r) => in_array($r->id_so_detail . '|' . $r->nik . '|' . substr((string) $r->start_date, 0, 10), $keep, true))
			->pluck('id')->chunk(500)->each(fn ($ids) => DB::table($this->t('trn_struktur_organisasi'))->whereIn('id', $ids->all())->delete());
		$this->mark('org', now('Asia/Jakarta'), count($details));
	}

	// ---- employees -----------------------------------------------------------------------------------------------

	/** @return string[] the NIKs fetched */
	private function employees(?\Carbon\Carbon $since, bool $full, ?array $rows = null): array
	{
		$query = ['status' => 'all'] + ($since ? ['updated_since' => $since->toIso8601String()] : []);
		$rows ??= HrisApi::all('employees', $query);
		$bio = $posisi = $level = $comp = $type = [];
		$noPos = [];
		foreach ($rows as $e) {
			$nik = (string) $e['employee_no'];
			$bio[] = ['nik' => $nik, 'nama' => $this->s($e['full_name'] ?? '', 100), 'tanggal_lahir' => $e['birth_date'] ?? '1900-01-01',
				'tempat_lahir' => $this->s($e['birth_place'] ?? '', 15), 'tanggal_bergabung' => $e['join_date'] ?? null,
				'tanggal_resign' => $e['termination_date'] ?? null, 'jenis_kelamin' => ['M' => 'L', 'F' => 'P'][$e['gender'] ?? ''] ?? null,
				'kode_status_pernikahan' => (string) ($e['marital_status_code'] ?? ''), 'kode_agama' => (string) ($e['religion_code'] ?? ''),
				'kode_etnis' => $e['ethnic_code'] ?? null, 'kewarganegaraan' => $this->s($e['nationality_code'] ?? '', 3),
				'email_kantor' => $e['office_email'] ?? null, 'email_pribadi' => $e['personal_email'] ?? null,
				'no_telp_01' => $this->s($e['phone_1'] ?? null, 15), 'no_telp_02' => $this->s($e['phone_2'] ?? null, 15),
				'alamat_ktp' => $this->s($e['id_card_address'] ?? null, 300), 'alamat_domisili' => $this->s($e['domicile_address'] ?? null, 300),
				'nomor_npwp' => $this->s($e['npwp'] ?? null, 20), 'alamat_npwp' => $this->s($e['npwp_address'] ?? null, 300),
				'nik_superior_01' => $e['superior_1'] ?? null, 'nik_superior_02' => $e['superior_2'] ?? null];
			// one current history row per employee (HRIS API v1 gives no history), id = the employee's own
			$h = ['id' => $this->rid($nik), 'nik' => $nik, 'tanggal_awal' => $e['join_date'] ?? '1900-01-01', 'tanggal_akhir' => null];
			($p = $this->posId($e['department_code'] ?? null, $e['location_code'] ?? null, $e['job_title_code'] ?? null))
				? $posisi[] = $h + ['id_posisi' => $p] : $noPos[] = $h['id'];
			if (!empty($e['job_level_code'])) {
				$level[] = $h + ['kode_tingkat_jabatan' => $e['job_level_code']];
			}
			if ($c = $this->compId($e['company_code'] ?? null, $e['location_code'] ?? null)) {
				$comp[] = $h + ['id_detail_perusahaan' => $c];
			}
			if (!empty($e['employee_type_code'])) {
				$type[] = $h + ['kode_tipe_karyawan' => $e['employee_type_code']];
			}
		}
		$this->upsert('mst_biodata', $bio);
		$this->upsert('trn_riwayat_posisi', $posisi);
		$this->upsert('trn_riwayat_tingkat_jabatan', $level);
		$this->upsert('trn_riwayat_detail_perusahaan', $comp);
		$this->upsert('trn_riwayat_tipe_karyawan', $type);
		// a field HRIS emptied: its history row goes
		$fetched = array_map(fn ($b) => $this->rid($b['nik']), $bio);
		foreach (['trn_riwayat_posisi' => $posisi, 'trn_riwayat_tingkat_jabatan' => $level, 'trn_riwayat_detail_perusahaan' => $comp,
			'trn_riwayat_tipe_karyawan' => $type] as $table => $rowsOf) {
			$gone = array_diff($fetched, array_column($rowsOf, 'id'));
			foreach (array_chunk($gone, 500) as $ids) {
				DB::table($this->t($table))->whereIn('id', $ids)->delete();
			}
		}
		if ($full) {
			$niks = array_column($bio, 'nik');
			DB::table($this->t('mst_biodata'))->whereNotIn('nik', $niks ?: [''])->delete();
			foreach (['trn_riwayat_posisi', 'trn_riwayat_tingkat_jabatan', 'trn_riwayat_detail_perusahaan', 'trn_riwayat_tipe_karyawan'] as $table) {
				DB::table($this->t($table))->whereNotIn('nik', $niks ?: [''])->delete();
			}
		}
		$this->line(count($bio) . ' employees');

		return array_column($bio, 'nik');
	}

	// ---- family, education, work experience, id cards -------------------------------------------------------------

	private function details(array $niks, bool $full): void
	{
		$schools = DB::table($this->t('mst_institusi_pendidikan'))->pluck('kode', 'nama')->mapWithKeys(fn ($k, $n) => [mb_strtolower($n) => $k])->all();
		$majors = DB::table($this->t('mst_jurusan_pendidikan'))->pluck('kode', 'nama')->mapWithKeys(fn ($k, $n) => [mb_strtolower($n) => $k])->all();
		$level = ['S1' => 'BACHELOR', 'S2' => 'MASTER', 'S3' => 'DOCTORAL', 'D1' => 'DIPLOMA', 'D2' => 'DIPLOMA', 'D3' => 'DIPLOMA',
			'D4' => 'DIPLOMA', 'SMA' => 'SENIOR HIGH SCHOOL', 'SMK' => 'SENIOR HIGH SCHOOL', 'SMP' => 'JUNIOR HIGH SCHOOL', 'SD' => 'PRIMARY SCHOOL'];
		$levels = ['BACHELOR', 'SENIOR HIGH SCHOOL', 'PRIMARY SCHOOL', 'JUNIOR HIGH SCHOOL', 'DIPLOMA', 'MASTER', 'CERTIFICATION', 'DOCTORAL'];

		// The HRIS family form stores the name of master /family_relation (Spouse, Child, ...; old rows Istri / Anak ...) and of
		// /status_pernikahan (Nikah). Read like the removed HRIS LegacyDetailsSync (12-12-2026): Spouse = Istri / Suami by the member's
		// gender, else the other gender of the employee; the marital status as its code; the employee id of a spouse who also works here.
		$relations = [];
		foreach (HrisApi::all('masters/family-relations') as $r) {
			$sys = strtolower(trim((string) ($r['attributes']['sys_rel'] ?? '')));
			foreach ([$r['code'] ?? null, $r['name'] ?? null] as $k) {
				if ($k !== null && $k !== '') {
					$relations[strtolower((string) $k)] = $sys ?: strtolower((string) $r['name']);
				}
			}
		}
		$old = ['child' => 'Anak', 'anak' => 'Anak', 'father' => 'Ayah', 'ayah' => 'Ayah', 'mother' => 'Ibu', 'ibu' => 'Ibu',
			'istri' => 'Istri', 'wife' => 'Istri', 'suami' => 'Suami', 'husband' => 'Suami', 'spouse' => 'Spouse'];
		$marital = DB::table($this->t('mst_status_pernikahan'))->pluck('kode', 'nama')->mapWithKeys(fn ($k, $n) => [mb_strtolower($n) => $k])->all()
			+ ['single' => 'MS001', 'married' => 'MS004', 'widowed' => 'MS002'];
		$codes = array_flip(array_values($marital));
		$genders = DB::table($this->t('mst_biodata'))->whereIn('nik', $niks)->pluck('jenis_kelamin', 'nik')->all();

		$sections = [
			'family' => ['trn_keluarga', function (string $nik, array $d) use ($relations, $old, $marital, $codes, $genders) {
				$a = $d['attributes'] ?? [];
				$word = strtolower(trim((string) ($a['rel'] ?? '')));
				$rel = $old[$relations[$word] ?? $word] ?? $old[$word] ?? null;
				$jk = match (strtoupper(substr((string) ($a['jk'] ?? ''), 0, 1))) {
					'M', 'L' => 'L', 'F', 'P' => 'P', default => null,
				};
				if ($rel === 'Spouse') {
					$jk ??= ['L' => 'P', 'P' => 'L'][$genders[$nik] ?? ''] ?? null;
					$rel = ['L' => 'Suami', 'P' => 'Istri'][$jk] ?? null;
				}
				if ($rel === null) {
					return null;
				}
				$jk ??= in_array($rel, ['Ayah', 'Suami'], true) ? 'L' : (in_array($rel, ['Ibu', 'Istri'], true) ? 'P' : 'L');
				$kawin = trim((string) ($a['kawin'] ?? ''));

				return ['relasi' => $rel, 'nama_keluarga' => $this->s($a['nama'] ?? $d['name'] ?? '', 50),
					'tanggal_lahir' => $this->date($a['tgl'] ?? null) ?? '1900-01-01', 'tanggal_nikah' => $this->date($a['tgl_nikah'] ?? null),
					'kode_status_pernikahan' => isset($codes[$kawin]) ? $kawin : ($marital[mb_strtolower($kawin)] ?? ''), 'hidup' => ($a['hidup'] ?? 'Yes') === 'No' ? 0 : 1,
					'jenis_kelamin' => $jk, 'nik_karyawan' => ($n = trim((string) ($a['nik_karyawan'] ?? ''))) === '' ? null : $this->s($n, 10),
					'is_working' => $this->yn($a['kerja'] ?? null) ?? 0, 'is_student' => $this->yn($a['siswa'] ?? null) ?? 0,
					'student_until' => null];
			}],
			'education' => ['trn_pendidikan', function (string $nik, array $d) use ($schools, $majors, $level, $levels) {
				$a = $d['attributes'] ?? [];
				$j = strtoupper((string) ($a['jenjang'] ?? $d['type_code'] ?? ''));
				$hasil = strtoupper((string) ($a['hasil'] ?? ''));

				return ['kode_institusi' => $schools[mb_strtolower((string) ($a['inst'] ?? $d['name'] ?? ''))] ?? '',
					'kode_jurusan_pendidikan' => $majors[mb_strtolower((string) ($a['jurusan'] ?? ''))] ?? '',
					'tingkat_pendidikan' => $level[$j] ?? (in_array($j, $levels, true) ? $j : 'CERTIFICATION'),
					'nama_fakultas' => $this->s($a['fakultas'] ?? null, 100),
					'nilai' => in_array($hasil, ['LULUS', 'TIDAK LULUS', 'BELUM LULUS'], true) ? $hasil : 'LULUS',
					'gpa_score' => is_numeric($a['ipk'] ?? null) ? (float) $a['ipk'] : null,
					'tahun_mulai' => $this->year($a['mulai_th'] ?? null), 'tahun_akhir' => $this->year($a['lulus'] ?? null),
					'is_last_education' => $this->yn($a['terakhir'] ?? null) ?? 0];
			}],
			'work-experience' => ['trn_pengalaman_kerja', function (string $nik, array $d) {
				$a = $d['attributes'] ?? [];

				return ['nama_jabatan' => $this->s($a['jab'] ?? '', 100), 'nama_perusahaan' => $this->s($a['pers'] ?? $d['name'] ?? '', 100),
					'tanggal_awal' => $this->date($a['mulai'] ?? $d['date_from'] ?? null) ?? '1900-01-01',
					'tanggal_akhir' => $this->date($a['akhir'] ?? $d['date_to'] ?? null)];
			}],
			// HRIS gives only the masked number (****1234): a lookup by the full number finds nothing in the copy
			'id-cards' => ['trn_kartu_tanda_pengenal', function (string $nik, array $d) {
				$a = $d['attributes'] ?? [];
				$tipe = $a['tipe'] ?? $d['type_code'] ?? '';
				if (!in_array($tipe, ['KTP', 'Kartu Keluarga', 'KITAS', 'Paspor'], true) || empty($d['number'])) {
					return null;
				}

				return ['tipe_kartu' => $tipe, 'nomor_kartu' => $this->s($d['number'], 50), 'tanggal_kadaluarsa' => $this->date($a['exp'] ?? $d['date_to'] ?? null)];
			}],
		];

		foreach (array_chunk($niks, 200) as $chunk) {
			foreach ($sections as $type => [$table, $map]) {
				$rows = [];
				foreach (HrisApi::details($chunk, $type) as $nik => $list) {
					foreach ($list as $d) {
						if ($row = $map((string) $nik, $d)) {
							$rows[] = ['id' => $this->rid((string) $nik, (int) ($d['sequence'] ?? 0)), 'nik' => (string) $nik] + $row;
						}
					}
				}
				$this->upsert($table, $rows);
				// rows of these employees HRIS no longer gives
				DB::table($this->t($table))->whereIn('nik', $chunk)->whereNotIn('id', array_column($rows, 'id') ?: [0])->delete();
			}
		}
		if ($full) {
			foreach ($sections as [$table]) {
				DB::table($this->t($table))->whereNotIn('nik', $niks ?: [''])->delete();
			}
		}
	}

	// ---- department/location, company/location and position ids of the copy -----------------------------------------

	private function loadPairs(): void
	{
		$this->dept = DB::table($this->t('trn_department'))->get(['id', 'kode_department', 'kode_lokasi'])
			->mapWithKeys(fn ($r) => [$r->kode_department . '|' . $r->kode_lokasi => (int) $r->id])->all();
		$this->comp = DB::table($this->t('trn_detail_perusahaan'))->get(['id', 'kode_perusahaan', 'kode_lokasi'])
			->mapWithKeys(fn ($r) => [$r->kode_perusahaan . '|' . $r->kode_lokasi => (int) $r->id])->all();
		$this->pos = DB::table($this->t('trn_posisi'))->get(['id', 'id_trn_department', 'kode_posisi'])
			->mapWithKeys(fn ($r) => [$r->id_trn_department . '|' . $r->kode_posisi => (int) $r->id])->all();
	}

	private function deptId(?string $dept, ?string $loc): ?int
	{
		if (!$dept || !$loc) {
			return null;
		}

		return $this->dept["$dept|$loc"] ??= (int) DB::table($this->t('trn_department'))->insertGetId(['kode_department' => $dept, 'kode_lokasi' => $loc]);
	}

	private function compId(?string $comp, ?string $loc): ?int
	{
		if (!$comp || !$loc) {
			return null;
		}

		return $this->comp["$comp|$loc"] ??= (int) DB::table($this->t('trn_detail_perusahaan'))->insertGetId(['kode_perusahaan' => $comp, 'kode_lokasi' => $loc]);
	}

	private function posId(?string $dept, ?string $loc, ?string $pos): ?int
	{
		$d = $pos ? $this->deptId($dept, $loc) : null;
		if (!$d) {
			return null;
		}

		return $this->pos["$d|$pos"] ??= (int) DB::table($this->t('trn_posisi'))->insertGetId(['id_trn_department' => $d, 'kode_posisi' => $pos]);
	}

	// ---- helpers -------------------------------------------------------------------------------------------------

	private function t(string $table): string
	{
		return $this->db . $table;
	}

	/** upsert by the table's own keys; created_* stay */
	private function upsert(string $table, array $rows): void
	{
		$now = now('Asia/Jakarta')->format('Y-m-d H:i:s');
		foreach (array_chunk($rows, 500) as $chunk) {
			$chunk = array_map(fn ($r) => $r + ['updated_at' => $now], $chunk);
			DB::table($this->t($table))->upsert($chunk, [array_key_first($chunk[0])], array_keys($chunk[0]));
		}
	}

	/** upsert, then remove the rows whose $key HRIS no longer gives */
	private function replace(string $table, array $rows, string $key): void
	{
		$this->upsert($table, $rows);
		$keep = array_column($rows, $key);
		$stale = DB::table($this->t($table))->pluck($key)->diff($keep)->all();
		foreach (array_chunk($stale, 500) as $chunk) {
			DB::table($this->t($table))->whereIn($key, $chunk)->delete();
		}
	}

	private function mark(string $part, $at, int $rows): void
	{
		DB::table($this->t('cache_sync_state'))->upsert([['part' => $part, 'synced_at' => $at->format('Y-m-d H:i:s'), 'row_count' => $rows]], ['part']);
	}

	/** a stable numeric id from a NIK (or code) and a sequence */
	private function rid(string $key, int $seq = 0): int
	{
		$base = ctype_digit($key) && strlen($key) <= 15 ? (int) $key : crc32($key);

		return $base * 100 + $seq;
	}

	private function yn($v): ?int
	{
		if ($v === null || $v === '') {
			return null;
		}

		return in_array(strtolower((string) $v), ['1', 'yes', 'y', 'true', 'ya'], true) ? 1 : 0;
	}

	private function s($v, int $max): ?string
	{
		return $v === null ? null : mb_substr((string) $v, 0, $max);
	}

	private function date($v): ?string
	{
		return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? substr($v, 0, 10) : null;
	}

	private function year($v): ?int
	{
		return is_numeric($v) && (int) $v >= 1901 && (int) $v <= 2155 ? (int) $v : null;
	}
}
