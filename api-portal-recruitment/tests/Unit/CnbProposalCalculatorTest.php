<?php

namespace Tests\Unit;

use App\Support\CnbProposalCalculator;
use PHPUnit\Framework\TestCase;

/**
 * The figures come from the business Excel ("C&B Proposal Upah", sheet New Hire - FR) filled with the sample values below: JHT
 * -200,000 / -240,000, JP -100,000 / -110,863 (capped), Kes -100,000 / -120,000 (capped), total gross per month 13,300,000 /
 * 16,500,000, nett allowances 200,000 / 1,300,000, yearly gross CURRENT 173,000,000. The tax follows the Excel's PPH21 Details
 * (Pasal 17 per year; JKK 0.54%, JKM 0.30% and Kes 4% of the company count as income; PTKP TK/0, biaya jabatan 5% at most
 * 6,000,000 a year, JHT and JP deducted; THR / BPC / bonus taxed by what they add), worked through the PROPOSAL column's formulas
 * (rows 171-194, 346-369, 371-393): PROPOSAL PKP 140,759,244, tax 15,113,886.60 a year, THR tax 2,025,000.
 * The CURRENT column of calculate() is the candidate's form as filled (UAT 2026-12-03); the formulas on the CURRENT sample values are
 * checked with side() ($this->worked()).
 */
class CnbProposalCalculatorTest extends TestCase
{
	/** Excel rates: JHT 2% and JP 1% of basic salary, JP base capped at 11,086,300 (= 110,863 / 1%), Kes 1% (company 4%) capped at base 12,000,000. */
	private function rates(): array
	{
		return [
			'tk_komponen' => ['I01'],
			'kes_komponen' => ['I01'],
			'tk' => ['jht_tk' => 2.0, 'jp_tk' => 1.0, 'jkk' => 0.54, 'jkm' => 0.3, 'min_gaji' => 0, 'maks_gaji_jp' => 11086300],
			'kes' => ['karyawan' => 1.0, 'perusahaan' => 4.0, 'premi_maks' => 12000000, 'min_gaji' => 0],
			'pph' => [
				'ptkp' => 54000000,
				'biaya_jabatan' => ['persen' => 5.0, 'maks_bulanan' => 500000],
				'lapisan' => [
					['akhir' => 60000000, 'persen' => 5.0], ['akhir' => 250000000, 'persen' => 15.0], ['akhir' => 500000000, 'persen' => 25.0],
					['akhir' => 5000000000, 'persen' => 30.0], ['akhir' => null, 'persen' => 35.0],
				],
			],
		];
	}

	private function line(string $kode, float $jumlah, string $basis = 'gross', string $periode = 'bulanan', ?string $peran = null): array
	{
		return compact('kode', 'jumlah', 'basis', 'periode', 'peran');
	}

	private function current(): array
	{
		return [
			$this->line('I01', 10000000), $this->line('X31', 1000000), $this->line('X16', 500000), $this->line('X17', 300000),
			$this->line('X18', 1500000), $this->line('X49', 200000, 'nett'),
			$this->line('I57', 10000000, 'gross', 'tahunan', 'thr'), $this->line('X66', 1000000, 'gross', 'tahunan', 'bpc'),
		];
	}

	/** The CURRENT sample values worked out by the formulas (the column the Excel works out; the sheet shows the form as filled). */
	private function worked(): array
	{
		return CnbProposalCalculator::side($this->current(), $this->rates());
	}

	private function proposal(): array
	{
		return [
			$this->line('I01', 12000000), $this->line('X31', 1500000), $this->line('X16', 600000), $this->line('X17', 400000),
			$this->line('X18', 2000000), $this->line('X48', 1000000, 'nett'), $this->line('X49', 300000, 'nett'),
			$this->line('I57', 13500000, 'gross', 'tahunan', 'thr'), $this->line('X66', 2000000, 'gross', 'tahunan', 'bpc'),
		];
	}

	public function test_bpjs_matches_the_excel_for_both_columns(): void
	{
		$result = CnbProposalCalculator::calculate($this->current(), $this->proposal(), $this->rates());

		$this->assertEquals(-200000, $this->worked()['bpjs']['jht']['jumlah']);
		$this->assertEquals(-100000, $this->worked()['bpjs']['jp']['jumlah']);
		$this->assertEquals(-100000, $this->worked()['bpjs']['kes']['jumlah']);
		$this->assertEquals(-240000, $result['proposal']['bpjs']['jht']['jumlah']);
		$this->assertEquals(-110863, $result['proposal']['bpjs']['jp']['jumlah']);
		$this->assertEquals(-120000, $result['proposal']['bpjs']['kes']['jumlah']);
	}

	public function test_monthly_cash_matches_the_excel(): void
	{
		$result = CnbProposalCalculator::calculate($this->current(), $this->proposal(), $this->rates());

		$this->assertEquals(13300000, $result['current']['bulanan_gross']);
		$this->assertEquals(16500000, $result['proposal']['bulanan_gross']);
		$this->assertEquals(200000, $result['current']['bulanan_nett']);
		$this->assertEquals(1300000, $result['proposal']['bulanan_nett']);
		$this->assertEquals(3200000, $result['selisih']['bulanan_gross']['selisih']);
		$this->assertEqualsWithDelta(0.2406015, $result['selisih']['bulanan_gross']['persen'], 0.000001); // Excel K45
	}

	public function test_yearly_gross_and_bpjs_match_the_excel(): void
	{
		$result = CnbProposalCalculator::calculate($this->current(), $this->proposal(), $this->rates());

		$this->assertEquals(173000000, $this->worked()['total']['gross_tahunan']);
		$this->assertEquals(-4800000, $this->worked()['total']['bpjs_tahunan']);
		$this->assertEquals(-5650356, $result['proposal']['total']['bpjs_tahunan']);
		// the Excel's PROPOSAL yearly gross (213.5M) leaves the nett allowances out; here both columns include them
		$this->assertEquals(229100000, $result['proposal']['total']['gross_tahunan']);
	}

	public function test_monthly_tax_is_the_excel_yearly_tax_over_twelve(): void
	{
		$result = CnbProposalCalculator::calculate($this->current(), $this->proposal(), $this->rates());
		$p = $result['proposal']['pajak']['bulanan'];

		// PROPOSAL: gross 198,000,000 + JKK 777,600 + JKM 432,000 + Kes 5,760,000 = 204,969,600 (Excel K177)
		$this->assertEqualsWithDelta(204969600, $p['setahun']['bruto'], 0.01);
		$this->assertEqualsWithDelta(6000000, $p['setahun']['biaya_jabatan'], 0.01);   // 5% held at 6,000,000
		$this->assertEqualsWithDelta(140759244, $p['setahun']['pkp'], 0.01);          // Excel K186
		$this->assertEqualsWithDelta(15113886.6, $p['setahun']['pajak'], 0.01);       // Excel K193
		$this->assertEquals(-1259491, $p['jumlah']);                                   // Excel K194 1,259,490.55, rounded
		// CURRENT: the nett allowance (200,000) stays out of the base, like the Excel's PROPOSAL column
		$this->assertEqualsWithDelta(101808000, $this->worked()['pajak']['bulanan']['setahun']['pkp'], 0.01);
		$this->assertEquals(-772600, $this->worked()['pajak']['bulanan']['jumlah']);
	}

	public function test_annual_lines_are_taxed_by_what_they_add(): void
	{
		$proposal = [...$this->proposal(), $this->line('I24', 8000000, 'gross', 'tahunan')];
		$result = CnbProposalCalculator::calculate($this->current(), $proposal, $this->rates());

		$this->assertEquals(-2025000, $result['proposal']['pajak']['thr']['jumlah']);  // Excel K369
		$this->assertEquals(-300000, $result['proposal']['pajak']['bpc']['jumlah']);   // Excel K393 (annual cash 2)
		$this->assertEquals(-1200000, $result['proposal']['pajak']['lain']['jumlah']);
		$this->assertEquals(-1500000, $this->worked()['pajak']['thr']['jumlah']);
		$this->assertEquals(-150000, $this->worked()['pajak']['bpc']['jumlah']);
		$this->assertEquals(0, $this->worked()['pajak']['lain']['jumlah']);
	}

	public function test_totals_and_variance(): void
	{
		$result = CnbProposalCalculator::calculate($this->current(), $this->proposal(), $this->rates());

		$this->assertEquals(12127400, $this->worked()['total']['nett_bulanan']);   // 13,300,000 - 400,000 BPJS - 772,600 tax
		$this->assertEquals(12327400, $this->worked()['total']['nett_bulanan_setelah_tunjangan_nett']);
		$this->assertEquals(8500000, $this->worked()['total']['thr_nett']);
		$this->assertEquals(-10921200, $this->worked()['total']['pajak_tahunan']);  // 772,600 x 12 + 1,500,000 + 150,000
		$this->assertEquals(157278800, $this->worked()['total']['nett_tahunan']);
		$this->assertEquals(-17438892, $result['proposal']['total']['pajak_tahunan']); // 1,259,491 x 12 + 2,025,000 + 300,000
		$this->assertEquals(206010752, $result['proposal']['total']['nett_tahunan']);
		// the variance is against the CURRENT column as filled: no BPJS or tax on the form, so its nett per year = its gross
		$this->assertEquals(173000000, $result['current']['total']['nett_tahunan']);
		$this->assertEquals(206010752 - 173000000, $result['selisih']['nett_tahunan']['selisih']);
	}

	public function test_only_the_pph_template_components_are_taxed(): void
	{
		// the template taxes I01, X31, X16, X18 and THR; X17 (transport) and X66 (BPC) are not in it
		$rates = $this->rates();
		$rates['pph']['kena_pajak'] = ['I01', 'X31', 'X16', 'X18', 'I57'];
		$p = CnbProposalCalculator::side($this->proposal(), $rates);

		// 16,100,000 x 12 + premiums 6,969,600 - 54M - 6M - JHT 2,880,000 - JP 1,330,356 = 135,959,244
		$this->assertEqualsWithDelta(135959244, $p['pajak']['bulanan']['setahun']['pkp'], 0.01);
		$this->assertEquals(-1199491, $p['pajak']['bulanan']['jumlah']); // 14,393,886.60 / 12
		$this->assertEquals(-2025000, $p['pajak']['thr']['jumlah']);     // THR still taxed (15%)
		$this->assertEquals(0, $p['pajak']['bpc']['jumlah']);            // BPC not in the template: no tax
		$this->assertEquals(16500000, $p['bulanan_gross']);              // the cash itself is unchanged
	}

	public function test_premiums_and_pension_deductions_follow_the_template(): void
	{
		$rates = $this->rates();
		$rates['pph']['premi'] = ['jkk_jkm' => false, 'kes' => false];
		$rates['pph']['pengurang'] = ['jht' => false, 'jp' => false];
		$p = CnbProposalCalculator::side($this->proposal(), $rates);

		// 16,500,000 x 12 - PTKP 54M - biaya jabatan 6M, no premiums added and no JHT / JP deducted
		$this->assertEqualsWithDelta(138000000, $p['pajak']['bulanan']['setahun']['pkp'], 0.01);
	}

	public function test_no_tax_below_ptkp(): void
	{
		$side = CnbProposalCalculator::side([$this->line('I01', 3000000)], $this->rates());

		$this->assertLessThan(0, $side['pajak']['bulanan']['setahun']['pkp']);
		$this->assertEquals(0, $side['pajak']['bulanan']['jumlah']);
	}

	public function test_line_variance_covers_codes_on_one_side_only_and_a_zero_current(): void
	{
		$result = CnbProposalCalculator::calculate($this->current(), $this->proposal(), $this->rates());
		$lines = array_column($result['lines'], null, 'kode');

		$this->assertEquals(2000000, $lines['I01']['selisih']);
		$this->assertEqualsWithDelta(0.2, $lines['I01']['persen'], 0.0001);
		$this->assertEquals(1000000, $lines['X48']['selisih']); // only on PROPOSAL
		$this->assertEquals(0, $lines['X48']['persen']);        // CURRENT 0: no division by zero
	}

	public function test_floor_cap_and_no_cap(): void
	{
		$rates = $this->rates();
		$rates['tk']['min_gaji'] = 5000000;
		$low = CnbProposalCalculator::side([$this->line('I01', 1000000)], $rates);
		$this->assertEquals(-100000, $low['bpjs']['jht']['jumlah']); // floored to 5,000,000 x 2%

		$rates['tk']['maks_gaji_jp'] = 0; // 0 = no cap
		$high = CnbProposalCalculator::side([$this->line('I01', 20000000)], $rates);
		$this->assertEquals(-200000, $high['bpjs']['jp']['jumlah']);
		$this->assertEquals(-120000, $high['bpjs']['kes']['jumlah']); // Kes still capped at 12,000,000
	}

	public function test_no_salary_yet_means_no_bpjs_even_with_a_floor(): void
	{
		$rates = $this->rates();
		$rates['tk']['min_gaji'] = 1000000;
		$rates['kes']['min_gaji'] = 1000000;
		$empty = CnbProposalCalculator::side([], $rates);

		foreach (['jht', 'jp', 'kes'] as $k) $this->assertEquals(0, $empty['bpjs'][$k]['jumlah'], $k);
		$this->assertEquals(0, $empty['bpjs']['premi_perusahaan']['jkk']['jumlah'] ?? 0);
	}

	public function test_a_line_outside_the_formula_does_not_feed_bpjs(): void
	{
		$side = CnbProposalCalculator::side([$this->line('X31', 9000000)], $this->rates());

		$this->assertEquals(0, $side['bpjs']['jht']['jumlah']);
		$this->assertEquals(9000000, $side['bulanan_gross']); // but it still counts in the totals
	}

	public function test_typed_deductions_come_off_the_nett_income_only(): void
	{
		$without = CnbProposalCalculator::side($this->proposal(), $this->rates());
		$deductions = [
			['kode' => 'D01', 'jumlah' => 500000, 'basis' => 'gross', 'periode' => 'bulanan', 'peran' => null, 'potongan' => true],
			['kode' => 'D99', 'jumlah' => 250000, 'basis' => 'gross', 'periode' => 'bulanan', 'peran' => null, 'potongan' => true],
		];
		$with = CnbProposalCalculator::side([...$this->proposal(), ...$deductions], $this->rates());

		$this->assertSame(-750000.0, $with['potongan']);
		// no income and no tax base: gross, BPJS and tax stay as they were
		$this->assertSame($without['bulanan_gross'], $with['bulanan_gross']);
		$this->assertSame($without['pajak']['bulanan']['jumlah'], $with['pajak']['bulanan']['jumlah']);
		$this->assertSame($without['bpjs']['jht']['jumlah'], $with['bpjs']['jht']['jumlah']);
		$this->assertSame($without['total']['nett_bulanan'] - 750000, $with['total']['nett_bulanan']);
		$this->assertSame($without['total']['nett_tahunan'] - 750000 * 12, $with['total']['nett_tahunan']);
	}

	public function test_the_current_column_is_the_form_as_filled(): void
	{
		$current = [...$this->current(), [...$this->line('D04', 1000), 'potongan' => true], [...$this->line('D01', 50000), 'potongan' => true]];
		$rates = [...$this->rates(), 'kode_potongan' => ['jht' => 'D03', 'jp' => 'D08', 'kes' => 'D06', 'tax' => 'D04']];
		$c = CnbProposalCalculator::calculate($current, $this->proposal(), $rates)['current'];

		// nothing worked out: no BPJS the form lacks, no company premium, the tax = the candidate's D04 line, no tax on THR / BPC
		$this->assertEquals(0, $c['bpjs']['jht']['jumlah']);
		$this->assertEquals(0, $c['bpjs']['perusahaan']['kes']['jumlah']);
		$this->assertTrue($c['bpjs']['jht']['isian']);
		$this->assertEquals(-1000, $c['pajak']['bulanan']['jumlah']);
		$this->assertEquals(0, $c['pajak']['thr']['jumlah']);
		// the D04 line is the tax row, not a typed deduction; D01 (a loan) still is
		$this->assertEquals(-50000, $c['potongan']);
		$this->assertEquals(13300000 - 1000 - 50000, $c['total']['nett_bulanan']);
	}

	public function test_each_other_annual_line_is_taxed_on_top_of_the_ones_before(): void
	{
		// the 8,000,000 of test_annual_lines_are_taxed_by_what_they_add split into two lines: B01 then I24 (code order)
		$proposal = [...$this->proposal(), $this->line('I24', 3000000, 'gross', 'tahunan'), $this->line('B01', 5000000, 'gross', 'tahunan')];
		$p = CnbProposalCalculator::calculate($this->current(), $proposal, $this->rates())['proposal']['pajak'];

		$this->assertSame(['B01', 'I24'], array_keys($p['lain_per_kode']));
		$this->assertEquals(-750000, $p['lain_per_kode']['B01']['jumlah']);  // 15% layer
		$this->assertEquals(-450000, $p['lain_per_kode']['I24']['jumlah']);
		$this->assertEquals(-1200000, $p['lain']['jumlah']);                   // the same as one 8,000,000 line
		$this->assertEquals($p['lain_per_kode']['B01']['setahun']['pajak'], $p['lain_per_kode']['I24']['sebelum']['pajak']);
	}

	public function test_current_deductions_follow_the_candidate_unless_switched_to_the_formulas(): void
	{
		$rates = [...$this->rates(), 'kode_potongan' => ['jht' => 'D03', 'jp' => 'D08', 'kes' => 'D06', 'tax' => 'D04']];
		$current = [...$this->current(), $this->line('D03', 777), $this->line('D08', 555), $this->line('D06', 333), $this->line('D04', 999)];

		$asFilled = CnbProposalCalculator::calculate($current, $this->proposal(), $rates)['current'];
		$this->assertEqualsWithDelta(-777, $asFilled['bpjs']['jht']['jumlah'], 0.01);
		$this->assertEqualsWithDelta(-999, $asFilled['pajak']['bulanan']['jumlah'], 0.01);

		// all three on: the CURRENT column is worked out like the PROPOSAL one
		$worked = CnbProposalCalculator::side($this->current(), $rates);
		$all = CnbProposalCalculator::calculate($current, $this->proposal(), $rates, ['pajak', 'jamsostek', 'bpjs_kes'])['current'];
		foreach (['jht', 'jp', 'kes'] as $part) $this->assertEqualsWithDelta($worked['bpjs'][$part]['jumlah'], $all['bpjs'][$part]['jumlah'], 0.01);
		$this->assertEqualsWithDelta($worked['pajak']['bulanan']['jumlah'], $all['pajak']['bulanan']['jumlah'], 0.01);

		// only Jamsostek: JHT / JP worked out, Kes and the tax as filled
		$tk = CnbProposalCalculator::calculate($current, $this->proposal(), $rates, ['jamsostek'])['current'];
		$this->assertEqualsWithDelta($worked['bpjs']['jht']['jumlah'], $tk['bpjs']['jht']['jumlah'], 0.01);
		$this->assertEqualsWithDelta(-333, $tk['bpjs']['kes']['jumlah'], 0.01);
		$this->assertEqualsWithDelta(-999, $tk['pajak']['bulanan']['jumlah'], 0.01);
	}
}
