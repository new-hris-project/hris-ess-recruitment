<?php

namespace App\Support;

/**
 * Read-only payroll data for the C&B proposal sheet: the components, the company's template options, the BPJS formulas and rates,
 * the tax tables and the company / location / level mappings. Nothing here writes. CnbProposalCalculator gets the array forCalc()
 * returns.
 *
 * full-api (12-12-2026): read from the HRIS API v1 (HrisPayroll, scope masters.payroll) instead of payroll_2026. Same functions,
 * same answers. The payroll masters are the HRIS ones (salary-items, salary-templates, bpjs-employment, bpjs-health, *-npp,
 * tax-offices, tax-templates, tax-rates, ptkp, job-allowance-rates, salary-criteria); what only the C&B proposal used (the C&B
 * columns of mst_komponen_gaji, trn_template_gaji_perusahaan, mst_bpjs_*_formula, mst_bpjs_*_detail, mst_npp_*_detail,
 * mst_kpp_detail, mst_template_pph_detail_kriteria, mst_bpjs_komponen_gaji) is HRIS Recruitment > C&B Proposal Settings
 * (cnb-* masters), copied once from payroll_2026 (hris-backend database/full-api/cnb-settings-from-payroll.sql).
 */
class PayrollRates
{
	private const ITEMS = 'salary-items';
	private const CNB_ITEMS = 'cnb-salary-items';

	/** The C&B setting of a component (C&B Proposal Settings > Salary Items); a component without one is an Individual line, not shown. */
	private static function cnb(string $kode): array
	{
		$s = HrisPayroll::find(self::CNB_ITEMS, $kode);

		return [
			'type' => (string) (($s['jenis'] ?? '') ?: 'Individual'),
			'cnb' => HrisPayroll::yes($s['tampil'] ?? null),
			'kategori' => ($s['kategori'] ?? '') === '' ? null : $s['kategori'],
			'formula' => ($s['rumus'] ?? '') === '' ? null : $s['rumus'],
			'init' => HrisPayroll::yes($s['tampil_awal'] ?? null),
			'bpjs' => ($s['bpjs'] ?? '') === '' ? null : $s['bpjs'],
			'urutan' => isset($s['urutan']) && $s['urutan'] !== '' && $s['urutan'] !== null ? (int) $s['urutan'] : null,
		];
	}

	/** Every component payroll has, for the line picker. GET .../calc/options?search= */
	public static function components(?string $search = null): array
	{
		$out = [];
		foreach (HrisPayroll::active(self::ITEMS) as $kode => $k) {
			if ($search && stripos($kode, $search) === false && stripos((string) $k['nama'], $search) === false) continue;
			$out[] = ['kode' => $kode, 'nama' => $k['nama'], 'iod' => $k['iod'] ?? null];
		}
		usort($out, fn($a, $b) => strcmp($a['kode'], $b['kode']));

		return $out;
	}

	/**
	 * The components payroll may add to a C&B form (UAT 2026-12-03): every active component, income and deduction (the user, 2026-12-04:
	 * the candidate's current pay as payroll components, e.g. PPh-21 or Jamsostek, instead of an Other line moved on the proposal). One
	 * the C&B proposal does not show (not shown on C&B, or not on the salary template) becomes an Other line there. kode => [nama,
	 * kategori (null when payroll left it empty)] in code order; $codes limits it to those codes.
	 *
	 * @return array<string, array{nama: string, kategori: ?string}>
	 */
	public static function cnbFormComponents(?array $codes = null): array
	{
		if ($codes === []) return [];
		$out = [];
		foreach (HrisPayroll::active(self::ITEMS) as $kode => $k) {
			if ($codes !== null && !in_array($kode, $codes, true)) continue;
			$out[$kode] = ['nama' => $k['nama'], 'kategori' => self::cnb($kode)['kategori']];
		}
		ksort($out, SORT_STRING);

		return $out;
	}

	/** kode => name for the codes given (components that no longer exist are left out). */
	public static function componentNames(array $codes): array
	{
		$out = [];
		foreach ($codes as $kode) {
			$k = HrisPayroll::find(self::ITEMS, (string) $kode);
			if ($k) $out[$k['kode']] = $k['nama'];
		}

		return $out;
	}

	/**
	 * kode => kategori (gross / net / annual, null when payroll left it empty) for the codes given: the section of the C&B proposal
	 * sheet payroll puts the component in.
	 *
	 * @return array<string, ?string>
	 */
	public static function componentCategories(array $codes): array
	{
		$out = [];
		foreach (array_keys(self::componentNames($codes)) as $kode) $out[$kode] = self::cnb($kode)['kategori'];

		return $out;
	}

	/**
	 * The codes among $codes that are deduction components (iod = Deduction).
	 *
	 * @return array<int, string>
	 */
	public static function deductionComponents(array $codes): array
	{
		$out = [];
		foreach ($codes as $kode) {
			$k = HrisPayroll::find(self::ITEMS, (string) $kode);
			if ($k && ($k['iod'] ?? null) === 'Deduction' && !in_array($k['kode'], $out, true)) $out[] = $k['kode'];
		}

		return $out;
	}

	/** Whether payroll has this code in one of the masters a C&B proposal points at (its foreign keys): templates and BPJS types. */
	public static function knows(string $master, string $kode): bool
	{
		$name = ['mst_template_gaji' => 'salary-templates', 'mst_bpjs_tk' => 'bpjs-employment', 'mst_bpjs_kes' => 'bpjs-health'][$master] ?? null;

		return $name !== null && HrisPayroll::find($name, $kode) !== null;
	}

	/**
	 * The name of a payroll record for the screens: the BPJS TK template shows its formula kind (as the old column `formula`), the
	 * others their name. Null when not found.
	 */
	public static function name(string $master, ?string $kode, string $column = 'nama'): ?string
	{
		$name = ['mst_template_gaji' => 'salary-templates', 'mst_bpjs_tk' => 'bpjs-employment', 'mst_bpjs_kes' => 'bpjs-health',
			'mst_komponen_gaji' => self::ITEMS][$master] ?? null;
		$row = $name ? HrisPayroll::find($name, $kode) : null;
		$v = $row[$column] ?? null;

		return $v === null || $v === '' ? null : (string) $v;
	}

	/** The C&B company templates of a company (C&B Proposal Settings > Company Templates, active rows). */
	private static function companyRows(string $kodePerusahaan): array
	{
		return array_values(array_filter(HrisPayroll::active('cnb-company-templates'), fn(array $r) => ($r['kode_perusahaan'] ?? null) === $kodePerusahaan));
	}

	/**
	 * The salary template options of a company (C&B Company Templates). A company with no template listed there (payroll has
	 * not set it up, or the candidate has no company) gets every active template, like templateOfferedTo(): nothing is listed,
	 * so nothing is ruled out. A template that belongs to another company in HRIS is never an option (the user, 15-12-2026: HRIS
	 * New Employee refuses it, after the candidate agreed).
	 */
	public static function companyTemplates(?string $kodePerusahaan): array
	{
		$mapped = [];
		foreach ($kodePerusahaan ? self::companyRows($kodePerusahaan) : [] as $o) {
			$t = HrisPayroll::find('salary-templates', $o['kode_template_gaji'] ?? null);
			if ($t && self::templateOwnedFor($t, $kodePerusahaan)) $mapped[] = ['kode' => $t['kode'], 'nama' => $t['nama'], 'is_default' => HrisPayroll::yes($o['is_default'] ?? null)];
		}
		if ($mapped) {
			usort($mapped, fn($a, $b) => [$b['is_default'], (string) $a['nama']] <=> [$a['is_default'], (string) $b['nama']]);

			return $mapped;
		}
		$all = array_map(fn(array $t) => ['kode' => $t['kode'], 'nama' => $t['nama'], 'is_default' => false], array_values(array_filter(HrisPayroll::active('salary-templates'),
			fn(array $t) => self::templateOwnedFor($t, $kodePerusahaan))));
		usort($all, fn($a, $b) => strcmp((string) $a['nama'], (string) $b['nama']));

		return $all;
	}

	/** Whether HRIS lets the company use the template: it belongs to no company, or to this one (no company picked yet: any). */
	public static function templateOwnedFor(array $template, ?string $kodePerusahaan): bool
	{
		return !$kodePerusahaan || in_array((string) ($template['kode_perusahaan'] ?? ''), ['', $kodePerusahaan], true);
	}

	/**
	 * Whether the company offers the salary template (a template can be offered to several companies). True when the company has
	 * no template listed at all (payroll has not set it up, so there is nothing to compare with).
	 */
	public static function templateOfferedTo(string $kodeTemplate, string $kodePerusahaan): bool
	{
		$rows = self::companyRows($kodePerusahaan);

		return !$rows || in_array($kodeTemplate, array_column($rows, 'kode_template_gaji'), true);
	}

	/** The BPJS formula (codes joined by +) of a salary template and a BPJS template; $jenis 'BPJS TK' or 'BPJS Kesehatan'. */
	private static function bpjsFormula(string $kodeTemplate, string $jenis, string $kodeBpjs): ?string
	{
		$f = HrisPayroll::find('cnb-bpjs-formulas', $kodeTemplate . '|' . $jenis . '|' . $kodeBpjs);

		return $f && $f['aktif'] ? (string) ($f['rumus'] ?? '') : null;
	}

	/** The BPJS codes of a kind that have a formula for the template. */
	private static function bpjsWithFormula(string $kodeTemplate, string $jenis): array
	{
		$codes = [];
		foreach (HrisPayroll::active('cnb-bpjs-formulas') as $f) {
			if (($f['kode_template_gaji'] ?? null) === $kodeTemplate && ($f['jenis'] ?? null) === $jenis) $codes[] = (string) $f['kode_bpjs'];
		}
		sort($codes, SORT_STRING);

		return array_values(array_unique($codes));
	}

	/** The BPJS TK types that have a formula for the template, with the kind of base each uses. */
	public static function bpjsTkTypes(string $kodeTemplate): array
	{
		$out = [];
		foreach (self::bpjsWithFormula($kodeTemplate, 'BPJS TK') as $kode) {
			$b = HrisPayroll::find('bpjs-employment', $kode);
			if ($b && $b['aktif']) $out[] = ['kode' => $kode, 'jenis' => $b['formula'] ?? null];
		}

		return $out;
	}

	/** The BPJS Kesehatan types that have a formula for the template. */
	public static function bpjsKesTypes(string $kodeTemplate): array
	{
		$out = [];
		foreach (self::bpjsWithFormula($kodeTemplate, 'BPJS Kesehatan') as $kode) {
			$b = HrisPayroll::find('bpjs-health', $kode);
			if ($b && $b['aktif']) $out[] = ['kode' => $kode, 'nama' => $b['nama']];
		}

		return $out;
	}

	public static function templateBelongsToCompany(?string $kodePerusahaan, string $kodeTemplate): bool
	{
		return collect(self::companyTemplates($kodePerusahaan))->contains('kode', $kodeTemplate);
	}

	/** "I01+I07+I66" => ['I01', 'I07', 'I66']; null when the formula has a minus (not supported: the sheet only adds). */
	private static function codes(?string $formula): ?array
	{
		if ($formula === null || str_contains($formula, '-')) return null;
		$codes = array_values(array_filter(array_map('trim', explode('+', $formula))));

		return $codes ?: null;
	}

	/**
	 * The C&B formula of a component as its codes: "I01+I31" => ['I01', 'I31'] (case and spaces ignored). Only codes joined by
	 * "+" (the user, 2026-12-03); null when empty or anything else is written.
	 */
	public static function cnbFormula(?string $formula): ?array
	{
		$formula = strtoupper(preg_replace('/\s+/', '', (string) $formula));
		if ($formula === '' || !preg_match('/^[A-Z0-9]+(\+[A-Z0-9]+)*$/', $formula)) return null;

		return array_values(array_unique(explode('+', $formula)));
	}

	/** The Salary by Criteria of a component in force on $date (active), or null. */
	private static function criteriaHeader(string $kode, string $date): ?array
	{
		$h = HrisPayroll::find('salary-criteria', $kode);

		return $h && $h['aktif'] && HrisPayroll::validOn($h, $date) ? $h : null;
	}

	/**
	 * The "Items by Criteria" components among $codes that have no Salary by Criteria at all on $date (none active and in force).
	 * The proposal cannot be saved with one (the user, 2026-12-03): payroll fixes the master first. A component that has criteria
	 * which only do not match the candidate is not listed (its proposal is 0).
	 */
	public static function criteriaMissing(array $codes, string $date): array
	{
		return array_values(array_filter($codes, fn($kode) => self::criteriaHeader((string) $kode, $date) === null));
	}

	/** A *_date master row (BPJS TK) in force on $date: its current rates, else the latest of its history that started by then. */
	private static function bpjsTkRates(array $t, string $date): ?array
	{
		$start = (string) ($t['effective_date'] ?? $t['start_date'] ?? '');
		if ($start !== '' && $start <= $date) return $t + ['tanggal_efektif' => $start];
		$hist = is_array($t['rate_hist'] ?? null) ? $t['rate_hist'] : (json_decode((string) ($t['rate_hist'] ?? ''), true) ?: []);
		$best = null;
		foreach ($hist as $h) {
			if (is_array($h) && (string) ($h['start_date'] ?? '') <= $date && ($best === null || $h['start_date'] > $best['start_date'])) $best = $h;
		}

		return $best ? $best + ['tanggal_efektif' => $best['start_date']] : null;
	}

	/** The BPJS Kesehatan rates in force on $date (start_date by then), or null. */
	private static function bpjsKesRates(array $t, string $date): ?array
	{
		$start = (string) ($t['start_date'] ?? '');

		return $start !== '' && $start <= $date ? $t + ['tanggal_efektif' => $start] : null;
	}

	/**
	 * full-api (12-12-2026, the user: "use the rules of HRIS, no own setting"): the KPP, BU BPJS TK, BU BPJS Kesehatan and PPh 21
	 * template HRIS gives an employee of this job, by the same rules as New Employee and PCN (KPP Master / BU BPJS TK / BU BPJS
	 * Kesehatan › Members by company, work location, payroll location and job level; PPh 21 Template › Members by company), through
	 * API v1 POST payroll/memberships. Each {kode, nama} or null when HRIS has no matching setting (the reason is logged by HRIS).
	 * The rules may also name employee types (15-12-2026): $type is the type the candidate is hired as. kes_tidak_terdaftar = HRIS
	 * does not register this employee with BPJS Kesehatan (a "Not registered" combination, e.g. every Magang); npp_kes is null then.
	 * @return array{kpp: ?array, npp_tk: ?array, npp_kes: ?array, pph: ?array, kes_tidak_terdaftar: bool}
	 */
	public static function memberships(?string $company, ?string $location, ?string $payrollLocation, ?string $jobLevel, ?string $type = null): array
	{
		$none = ['kpp' => null, 'npp_tk' => null, 'npp_kes' => null, 'pph' => null, 'kes_tidak_terdaftar' => false];
		if (!$company) return $none;
		$body = ['company_code' => $company, 'location_code' => (string) $location, 'payroll_location_code' => (string) $payrollLocation, 'job_level_code' => (string) $jobLevel,
			'employee_type_code' => (string) $type];
		$key = 'hris-api:memberships:' . md5(json_encode($body));
		if (isset(self::$memberships[$key])) return self::$memberships[$key];
		$d = HrisApi::post('payroll/memberships', $body)['data'] ?? [];
		$pair = fn($x) => is_array($x) && filled($x['code'] ?? null) ? ['kode' => (string) $x['code'], 'nama' => filled($x['name'] ?? null) ? (string) $x['name'] : null] : null;

		return self::$memberships[$key] = ['kpp' => $pair($d['tax_office'] ?? null), 'npp_tk' => $pair($d['bpjs_employment'] ?? null),
			'npp_kes' => $pair($d['bpjs_health'] ?? null), 'pph' => $pair($d['tax_template'] ?? null),
			'kes_tidak_terdaftar' => ($d['errors']['bpjs_health'] ?? null) === 'not_registered'];
	}

	/** @var array<string, array> within one request */
	private static array $memberships = [];

	/**
	 * The PPh template of a candidate: the HRIS PPh 21 template that has the company as a member (memberships()), when that template
	 * is active and started by $date. {id (its code), nama}; null when none.
	 */
	public static function pphTemplate(?string $kodePerusahaan, ?string $kodeLokasi, ?string $kodeTipeKaryawan, string $date): ?object
	{
		$m = self::memberships($kodePerusahaan, null, $kodeLokasi, null)['pph'];
		$t = $m ? HrisPayroll::find('tax-templates', $m['kode']) : null;
		if (!$t || !$t['aktif'] || (string) ($t['start_date'] ?? '') > $date) return null;

		return (object) ['id' => $t['kode'], 'nama' => $t['nama'] ?: $t['kode']];
	}

	/** The candidate's BPJS Ketenagakerjaan NPP (HRIS BU BPJS TK › Members), as {kode, nama}, or null. */
	public static function nppTk(?string $company, ?string $payrollLocation, ?string $jobLevel, ?string $workLocation = null, ?string $type = null): ?array
	{
		return self::memberships($company, $workLocation, $payrollLocation, $jobLevel, $type)['npp_tk'];
	}

	/** The candidate's KPP (HRIS KPP Master › Members), as {kode, nama}, or null. */
	public static function kpp(?string $company, ?string $payrollLocation, ?string $jobLevel, ?string $workLocation = null, ?string $type = null): ?array
	{
		return self::memberships($company, $workLocation, $payrollLocation, $jobLevel, $type)['kpp'];
	}

	/** The candidate's BPJS Kesehatan NPP (HRIS BU BPJS Kesehatan › Members), as {kode, nama}, or null. */
	public static function nppKes(?string $company, ?string $jobLevel, ?string $workLocation = null, ?string $payrollLocation = null, ?string $type = null): ?array
	{
		return self::memberships($company, $workLocation, $payrollLocation, $jobLevel, $type)['npp_kes'];
	}

	/** Whether HRIS leaves this employee out of BPJS Kesehatan (memberships(): "Not registered"). */
	public static function kesTidakTerdaftar(?string $company, ?string $jobLevel, ?string $workLocation, ?string $payrollLocation, ?string $type): bool
	{
		return self::memberships($company, $workLocation, $payrollLocation, $jobLevel, $type)['kes_tidak_terdaftar'];
	}

	/**
	 * What a PPh template taxes (its items "code:PPh component" of the HRIS PPh 21 Template): 'kena_pajak' = the payroll codes counted
	 * as income (every PPh component except 10, iuran pensiun); 'premi' = whether the company's JKK/JKM (a BPJS Ketenagakerjaan
	 * component) and BPJS Kes (a BPJS Kesehatan by Company component) premiums are income; 'pengurang' = whether the employee's JHT
	 * and JP (their payroll codes under PPh component 10) are deducted.
	 */
	public static function pphComponents(string $kodeTemplate): array
	{
		$t = HrisPayroll::find('tax-templates', $kodeTemplate) ?? [];
		$rows = [];
		foreach (array_filter(array_map('trim', explode(',', (string) ($t['pph_items'] ?? '')))) as $pair) {
			[$code, $pph] = array_pad(array_map('trim', explode(':', $pair, 2)), 2, '');
			if ($code !== '') $rows[] = ['kode' => $code, 'pph' => $pph, 'type' => self::cnb($code)['type']];
		}
		$income = array_filter($rows, fn($r) => $r['pph'] !== '10');
		$pensiun = array_column(array_filter($rows, fn($r) => $r['pph'] === '10'), 'kode');
		$premi = array_filter($income, fn($r) => $r['pph'] === '05');
		$bpjs = self::bpjsShares();

		return [
			'kena_pajak' => array_values(array_unique(array_column($income, 'kode'))),
			'premi' => [
				'jkk_jkm' => in_array('BPJS Ketenagakerjaan', array_column($premi, 'type'), true),
				'kes' => in_array('BPJS Kesehatan by Company', array_column($premi, 'type'), true),
			],
			'pengurang' => [
				'jht' => isset($bpjs['jht_tk']) && in_array($bpjs['jht_tk'], $pensiun, true),
				'jp' => isset($bpjs['jp_tk']) && in_array($bpjs['jp_tk'], $pensiun, true),
			],
		];
	}

	/** The payroll codes of the employee's JHT and JP share (C&B Salary Items, BPJS Employee Share): ['jht_tk' => code, 'jp_tk' => code]. */
	private static function bpjsShares(): array
	{
		$out = [];
		foreach (HrisPayroll::rows(self::CNB_ITEMS) as $kode => $s) {
			$b = (string) ($s['bpjs'] ?? '');
			if (in_array($b, ['jht_tk', 'jp_tk'], true) && !isset($out[$b])) $out[$b] = $kode;
		}

		return $out;
	}

	/** The active components of a salary template (its items, less the ones turned off), in the C&B row order. */
	private static function templateItems(string $kodeTemplate): array
	{
		$t = HrisPayroll::find('salary-templates', $kodeTemplate);
		if (!$t) return [];
		$split = fn($v) => array_values(array_filter(array_map('trim', explode(',', (string) $v))));
		$off = $split($t['tpl_off'] ?? '');
		$items = [];
		foreach ($split($t['tpl_items'] ?? '') as $i => $kode) {
			$k = HrisPayroll::find(self::ITEMS, $kode);
			if ($k && $k['aktif'] && !in_array($kode, $off, true)) $items[] = ['kode' => $kode, 'k' => $k, 'c' => self::cnb($kode), 'i' => $i];
		}
		usort($items, fn($a, $b) => [$a['c']['urutan'] ?? PHP_INT_MAX, $a['i']] <=> [$b['c']['urutan'] ?? PHP_INT_MAX, $b['i']]);

		return $items;
	}

	/**
	 * The components of a salary template in its order: [{kode, nama, type, iod, cnb, kategori, formula, init}] (inactive components
	 * left out). type = the C&B type, cnb = shown on the C&B proposal, kategori = gross / net / annual, formula = the C&B formula as
	 * codes (cnbFormula(), null when none), init = shown at Generate even when empty: C&B Proposal Settings > Salary Items.
	 */
	public static function templateComponents(string $kodeTemplate): array
	{
		return array_map(fn(array $x) => [
			'kode' => $x['kode'], 'nama' => $x['k']['nama'], 'type' => $x['c']['type'], 'iod' => $x['k']['iod'] ?? null,
			'cnb' => $x['c']['cnb'], 'kategori' => $x['c']['kategori'], 'formula' => self::cnbFormula($x['c']['formula']), 'init' => $x['c']['init'],
		], self::templateItems($kodeTemplate));
	}

	/**
	 * Salary by Criteria for the given components, matched for a new employee by HRIS (SalaryCriteria::values(): API v1
	 * payroll/criteria-amounts, the rule HRIS New Employee and the payroll use). [kode => {jumlah, kriteria: [{input, nilai}], prorate}]
	 * for the components that matched; a component without a match is left out.
	 *
	 * @param array<string, ?string> $input  kode_perusahaan, kode_lokasi_payroll, kode_lokasi_fisik, kode_posisi, kode_department,
	 *                                       kode_tipe_karyawan, kode_tingkat_jabatan, kode_provinsi (point of hire)
	 */
	public static function criteriaValues(array $codes, array $input, string $date): array
	{
		return SalaryCriteria::values($codes, $input, $date);
	}

	/**
	 * The "Items by Criteria" components among $codes that have Salary by Criteria in force on $date, but none of it for a new employee
	 * (paid from the salary decision, e.g. a PCN-only allowance): 0 for a candidate, said so on the sheet, not a gap to fix.
	 */
	public static function criteriaNotForNewHire(array $codes, string $date): array
	{
		return array_values(array_filter($codes, function ($kode) use ($date) {
			$h = self::criteriaHeader((string) $kode, $date);

			return $h !== null && HrisPayroll::yes($h['dari_sk'] ?? null);
		}));
	}

	/**
	 * The BPJS TK type of a placement (C&B Proposal Settings > BPJS TK: company + payroll location and employee type), keeping an active
	 * type started by $date that has a rate in force and a formula for the salary template (the first one, by code). Null when none.
	 */
	public static function bpjsTkFor(?string $company, ?string $location, ?string $employeeType, ?string $template, string $date): ?string
	{
		if (!$company || !$location || !$employeeType) return null;
		$codes = [];
		foreach (HrisPayroll::active('cnb-bpjs-employment-map') as $m) {
			if (($m['kode_perusahaan'] ?? null) === $company && ($m['kode_lokasi'] ?? null) === $location && ($m['kode_tipe_karyawan'] ?? null) === $employeeType) {
				$b = HrisPayroll::find('bpjs-employment', $m['kode_bpjs_tk'] ?? null);
				if ($b && $b['aktif'] && (string) ($b['start_date'] ?? '') <= $date) $codes[] = $b['kode'];
			}
		}
		sort($codes, SORT_STRING);
		foreach (array_unique($codes) as $code) {
			if (!self::bpjsTkRates(HrisPayroll::find('bpjs-employment', $code), $date)) continue;
			if ($template && self::bpjsFormula($template, 'BPJS TK', $code) === null) continue;

			return $code;
		}

		return null;
	}

	/**
	 * The BPJS Kesehatan type of a job level (C&B Proposal Settings > BPJS Kesehatan): an active type that has a rate in force on $date
	 * and a formula for the salary template (the first one, by code). Null when none.
	 */
	public static function bpjsKesFor(?string $jobLevel, ?string $template, string $date): ?string
	{
		if (!$jobLevel) return null;
		$codes = [];
		foreach (HrisPayroll::active('cnb-bpjs-health-map') as $m) {
			if (($m['kode_tingkat_jabatan'] ?? null) !== $jobLevel) continue;
			$b = HrisPayroll::find('bpjs-health', $m['kode_bpjs_kes'] ?? null);
			if ($b && $b['aktif']) $codes[] = $b['kode'];
		}
		sort($codes, SORT_STRING);
		foreach (array_unique($codes) as $code) {
			if (!self::bpjsKesRates(HrisPayroll::find('bpjs-health', $code), $date)) continue;
			if ($template && self::bpjsFormula($template, 'BPJS Kesehatan', $code) === null) continue;

			return $code;
		}

		return null;
	}

	/**
	 * The payroll locations of a company: its HRIS company locations (company-locations), with the location name. [{kode, nama}].
	 */
	public static function payrollLocations(?string $kodePerusahaan): array
	{
		if (!$kodePerusahaan) return [];
		$out = [];
		foreach (HrisMasters::rows('trn_detail_perusahaan') as $d) {
			if (($d->kode_perusahaan ?? null) !== $kodePerusahaan || !$d->aktif) continue;
			$out[] = ['kode' => $d->kode_lokasi, 'nama' => HrisMasters::value('mst_lokasi', $d->kode_lokasi)];
		}
		usort($out, fn($a, $b) => strcmp((string) $a['kode'], (string) $b['kode']));

		return $out;
	}

	/** The active rows of a payroll master with a period (start_date, end_date empty = no end) that cover $date. */
	private static function validOn(string $name, string $date): array
	{
		return array_values(array_filter(HrisPayroll::active($name), fn(array $r) => HrisPayroll::validOn($r, $date)));
	}

	/**
	 * The yearly PTKP of a tax status on $date (HRIS PTKP master): "Wajib Pajak Sendiri", plus "Wajib Pajak Menikah" for K, plus
	 * "Jumlah Pajak per Tanggungan" per dependant (TK/2 = sendiri + 2 tanggungan; K/1 = sendiri + menikah + 1; K/I/1 also adds a second
	 * sendiri for the spouse's income). Null when the status cannot be read or a part is missing.
	 */
	public static function ptkp(string $kodePtkp, string $date): ?float
	{
		if (!preg_match('#^(TK|K(/I)?)/([0-9])$#i', strtoupper(trim($kodePtkp)), $m)) return null;
		$parts = [];
		foreach (self::validOn('ptkp', $date) as $r) $parts[(string) ($r['jenis_ptkp'] ?? '')] = $r['ptkp'] ?? null;
		$sendiri = $parts['Wajib Pajak Sendiri'] ?? null;
		$menikah = $parts['Wajib Pajak Menikah'] ?? null;
		$tanggungan = $parts['Jumlah Pajak per Tanggungan'] ?? null;
		if ($sendiri === null || $menikah === null || $tanggungan === null) return null;

		$kawin = $m[1] !== 'TK';
		$gabung = !empty($m[2]);

		return (float) $sendiri + ($kawin ? (float) $menikah : 0) + ($gabung ? (float) $sendiri : 0) + (int) $m[3] * (float) $tanggungan;
	}

	/**
	 * The payroll component codes of the sheet's deduction rows for a template: JHT and JP from the BPJS Employee Share of C&B Salary
	 * Items, Kes and PPh-21 as the template's component of that C&B type. A row payroll has no component for is null.
	 *
	 * @return array{jht: ?string, jp: ?string, kes: ?string, tax: ?string}
	 */
	public static function deductionCodes(string $kodeTemplate): array
	{
		$bpjs = self::bpjsShares();
		$items = self::templateItems($kodeTemplate);
		$ofType = function (string $type) use ($items): ?string {
			$codes = array_column(array_filter($items, fn($x) => $x['c']['type'] === $type), 'kode');
			sort($codes, SORT_STRING);

			return $codes[0] ?? null;
		};

		return ['jht' => $bpjs['jht_tk'] ?? null, 'jp' => $bpjs['jp_tk'] ?? null, 'kes' => $ofType('BPJS Kesehatan by Employee'), 'tax' => $ofType('PPh-21')];
	}

	/**
	 * Everything CnbProposalCalculator needs for the choices made, valid on $date (the join date).
	 *
	 * @return array{rates: ?array, info: array, missing: array}  missing lists what stopped it (rates null then)
	 *
	 * $kodeBpjsKes null = the employee is not registered with BPJS Kesehatan (kesTidakTerdaftar): its share and premium are 0.
	 */
	public static function forCalc(string $kodeTemplate, string $kodeBpjsTk, ?string $kodeBpjsKes, string $kodePtkp, string $date, array $kriteria = []): array
	{
		$missing = [];

		// the PPh template of the candidate's company, payroll location and employee type decides what is taxed. Until payroll has
		// picked the payroll location (the HRIS sheet that asks for it comes later) every component is taxed, as before the template
		// was read, and info.pph_template is null; once it is picked, no mapping blocks the calculation (the version stays a draft)
		$pphTemplate = null;
		$pphComponents = null;
		if (filled($kriteria['kode_lokasi'] ?? null)) {
			$pphTemplate = self::pphTemplate($kriteria['kode_perusahaan'] ?? null, $kriteria['kode_lokasi'], $kriteria['kode_tipe_karyawan'] ?? null, $date);
			if (!$pphTemplate) $missing[] = 'pph_template';
			$pphComponents = $pphTemplate ? self::pphComponents((string) $pphTemplate->id) : null;
		}

		$tk = HrisPayroll::find('bpjs-employment', $kodeBpjsTk);
		$tkFormula = self::bpjsFormula($kodeTemplate, 'BPJS TK', $kodeBpjsTk);
		$tkRate = $tk ? self::bpjsTkRates($tk, $date) : null;
		$tkCodes = self::codes($tkFormula);
		if (!$tk || $tkCodes === null) $missing[] = 'bpjs_tk_formula';
		elseif (($tk['formula'] ?? null) !== 'Salary Template') $missing[] = 'unsupported_bpjs_formula'; // Job Level / Highest UMP: a later spec
		if (!$tkRate) $missing[] = 'bpjs_tk_rate';

		if ($kodeBpjsKes === null) {
			[$kesRate, $kesCodes] = [['karyawan' => 0, 'perusahaan' => 0, 'premi_maks' => 0, 'min_gaji' => 0, 'tanggal_efektif' => null], []];
		} else {
			$kes = HrisPayroll::find('bpjs-health', $kodeBpjsKes);
			$kesFormula = self::bpjsFormula($kodeTemplate, 'BPJS Kesehatan', $kodeBpjsKes);
			$kesRate = $kes ? self::bpjsKesRates($kes, $date) : null;
			$kesCodes = self::codes($kesFormula);
		}
		if ($kesCodes === null) $missing[] = 'bpjs_kes_formula';
		if (!$kesRate) $missing[] = 'bpjs_kes_rate';

		$ptkp = self::ptkp($kodePtkp, $date);
		if ($ptkp === null) $missing[] = 'ptkp';
		$lapisan = self::validOn('tax-rates', $date);
		usort($lapisan, fn($a, $b) => (float) ($a['pendapatan_mulai'] ?? 0) <=> (float) ($b['pendapatan_mulai'] ?? 0));
		if (!$lapisan) $missing[] = 'pph_tarif';
		$biaya = self::validOn('job-allowance-rates', $date);
		usort($biaya, fn($a, $b) => strcmp((string) ($b['start_date'] ?? ''), (string) ($a['start_date'] ?? '')));
		$biayaJabatan = $biaya[0] ?? null;
		if (!$biayaJabatan) $missing[] = 'biaya_jabatan';

		if ($missing) return ['rates' => null, 'info' => [], 'missing' => array_values(array_unique($missing))];

		$kodePotongan = self::deductionCodes($kodeTemplate);
		$info = [
			'tanggal' => $date,
			'kode_template_gaji' => $kodeTemplate,
			'kode_bpjs_tk' => $kodeBpjsTk,
			'kode_bpjs_kes' => $kodeBpjsKes,
			'bpjs_kes_tidak_terdaftar' => $kodeBpjsKes === null,
			'rumus_bpjs_tk' => implode('+', $tkCodes),
			'rumus_bpjs_kes' => implode('+', $kesCodes),
			'kode_potongan' => $kodePotongan,
			'kode_tipe_ptkp' => $kodePtkp,
			'ptkp' => $ptkp,
			'pph_template' => $pphTemplate ? ['id' => $pphTemplate->id, 'nama' => $pphTemplate->nama, ...$kriteria] : null,
			'kena_pajak' => $pphComponents['kena_pajak'] ?? null,
			'bpjs_tk_efektif' => $tkRate['tanggal_efektif'],
			'bpjs_kes_efektif' => $kesRate['tanggal_efektif'],
			'maks_gaji_jp' => (float) ($tkRate['maks_gaji_jp'] ?? 0),
			'premi_maks' => (float) ($kesRate['premi_maks'] ?? 0),
		];
		$n = fn(array $r, string $k) => (float) ($r[$k] ?? 0);

		return [
			'rates' => [
				// the payroll codes of JHT, JP, Kes and the tax: a candidate's line of one of them is that row of the CURRENT column
				'kode_potongan' => $kodePotongan,
				'tk_komponen' => $tkCodes,
				'kes_komponen' => $kesCodes,
				'tk' => [
					'jht_tk' => $n($tkRate, 'jht_tk'), 'jp_tk' => $n($tkRate, 'jp_tk'), 'jkk' => $n($tkRate, 'jkk'), 'jkm' => $n($tkRate, 'jk'),
					'min_gaji' => $n($tkRate, 'min_gaji'), 'maks_gaji_jp' => $n($tkRate, 'maks_gaji_jp'),
				],
				'kes' => ['karyawan' => $n($kesRate, 'karyawan'), 'perusahaan' => $n($kesRate, 'perusahaan'), 'premi_maks' => $n($kesRate, 'premi_maks'), 'min_gaji' => $n($kesRate, 'min_gaji')],
				'pph' => [
					...($pphComponents ?? []),
					'ptkp' => $ptkp,
					'biaya_jabatan' => ['persen' => $n($biayaJabatan, 'persentase'), 'maks_bulanan' => $n($biayaJabatan, 'maximum_biaya')],
					'lapisan' => array_map(fn($row) => ['akhir' => ($row['pendapatan_akhir'] ?? '') === '' || $row['pendapatan_akhir'] === null ? null : (float) $row['pendapatan_akhir'],
						'persen' => (float) ($row['persentase'] ?? 0)], $lapisan),
				],
			],
			'info' => $info,
			'missing' => [],
		];
	}
}
