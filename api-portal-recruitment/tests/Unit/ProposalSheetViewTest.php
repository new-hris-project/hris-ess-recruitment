<?php

namespace Tests\Unit;

use App\Support\CnbProposalCalculator;
use App\Support\ProposalSheetView;
use PHPUnit\Framework\TestCase;

/** The Excel-shaped view of the C&B proposal sheet, built from the same sample as CnbProposalCalculatorTest. */
class ProposalSheetViewTest extends TestCase
{
	private function line(string $kode, float $jumlah, string $basis = 'gross', string $periode = 'bulanan', ?string $peran = null): array
	{
		return compact('kode', 'jumlah', 'basis', 'periode', 'peran');
	}

	private function current(): array
	{
		return [$this->line('I01', 10000000), $this->line('I19', 1000000), $this->line('I14', 200000, 'nett'),
			$this->line('I57', 10000000, 'gross', 'tahunan', 'thr'), $this->line('I70', 1000000, 'gross', 'tahunan', 'bpc')];
	}

	private function proposal(): array
	{
		return [$this->line('I01', 12000000), $this->line('I19', 1500000), $this->line('I14', 300000, 'nett'), $this->line('I48', 1000000, 'nett'),
			$this->line('I57', 13500000, 'gross', 'tahunan', 'thr'), $this->line('I70', 2000000, 'gross', 'tahunan', 'bpc'), $this->line('B01', 5000000, 'gross', 'tahunan')];
	}

	private function names(): array
	{
		return ['I01' => 'Basic Salary', 'I19' => 'Tunjangan Jabatan', 'I14' => 'Biaya Phone', 'I48' => 'Biaya Phone', 'I57' => 'THR', 'I70' => 'Bantuan Perjalanan Cuti', 'B01' => 'Bonus'];
	}

	/** The Excel's rates (JP base capped at 11,086,300, Kes at 12,000,000; JKK 0.54%, JKM 0.30%, Kes company 4%; PTKP TK/0) as in CnbProposalCalculatorTest. */
	private function hasil(): array
	{
		$hasil = CnbProposalCalculator::calculate($this->current(), $this->proposal(), [
			'tk_komponen' => ['I01', 'I19'], 'kes_komponen' => ['I01', 'I19'],
			'tk' => ['jht_tk' => 2.0, 'jp_tk' => 1.0, 'jkk' => 0.54, 'jkm' => 0.3, 'min_gaji' => 0, 'maks_gaji_jp' => 11086300],
			'kes' => ['karyawan' => 1.0, 'perusahaan' => 4.0, 'premi_maks' => 12000000, 'min_gaji' => 0],
			'pph' => [
				'ptkp' => 54000000, 'biaya_jabatan' => ['persen' => 5.0, 'maks_bulanan' => 500000],
				'lapisan' => [['akhir' => 60000000, 'persen' => 5.0], ['akhir' => 250000000, 'persen' => 15.0], ['akhir' => 500000000, 'persen' => 25.0], ['akhir' => 5000000000, 'persen' => 30.0], ['akhir' => null, 'persen' => 35.0]],
			],
		]);
		$hasil['sumber'] = [
			'kode_template_gaji' => 'TG001', 'kode_bpjs_tk' => 'ESTATE', 'kode_bpjs_kes' => 'BK001', 'rumus_bpjs_tk' => 'I01+I19', 'rumus_bpjs_kes' => 'I01+I19',
			'kode_tipe_ptkp' => 'TK/0', 'ptkp' => 54000000, 'tanggal' => '2026-12-12', 'kode_potongan' => ['jht' => 'D03', 'jp' => 'D08', 'kes' => 'D06', 'tax' => 'D04'],
		];

		return $hasil;
	}

	private function sheet(): array
	{
		return ProposalSheetView::build($this->current(), $this->proposal(), $this->hasil(), $this->names(), [
			'benefits' => [['nama' => 'Medical Outpatient', 'cnb_isian' => 'teks', 'nilai_current' => null, 'nilai_proposal' => ['keterangan' => 'Medical 25jt'], 'keterangan' => null]],
			'warnings' => [['jenis' => 'x']],
		]);
	}

	public function test_cash_monthly_is_grouped_by_basis_with_the_component_id_and_both_columns(): void
	{
		$sheet = $this->sheet();
		$gross = $sheet['cash_monthly']['gross'];

		$this->assertSame('I01', $gross['basic_salary']['kode']);
		$this->assertSame('Basic Salary', $gross['basic_salary']['nama']);
		$this->assertEquals(10000000, $gross['basic_salary']['current']);
		$this->assertEquals(12000000, $gross['basic_salary']['proposal']);
		$this->assertEquals(2000000, $gross['basic_salary']['variance']);
		$this->assertEqualsWithDelta(0.2, $gross['basic_salary']['pct'], 0.0001);
		$this->assertEquals(11000000, $gross['total']['current']);
		$this->assertEquals(13500000, $gross['total']['proposal']);
		$this->assertStringContainsString('I01 12,000,000 + I19 1,500,000 = 13,500,000', $gross['total']['explanation']['proposal']);
	}

	public function test_nett_lines_are_in_their_own_group_and_a_name_clash_gets_the_code(): void
	{
		$nett = $this->sheet()['cash_monthly']['nett'];

		$this->assertSame('I14', $nett['biaya_phone']['kode']);
		$this->assertSame('I48', $nett['biaya_phone_i48']['kode']); // two components called "Biaya Phone"
		$this->assertEquals(0, $nett['biaya_phone_i48']['current']);  // only on PROPOSAL
		$this->assertEquals(1300000, $nett['total']['proposal']);
		$this->assertArrayNotHasKey('basic_salary', $nett);
	}

	public function test_a_bpjs_row_has_its_payroll_id_the_numbers_and_the_formula(): void
	{
		$jp = $this->sheet()['deductions_monthly']['bpjs_jp'];

		$this->assertSame('D08', $jp['kode']);
		$this->assertEquals(0, $jp['current']); // the form as filled: no JP line
		$this->assertEquals(-110863, $jp['proposal']);
		$this->assertEquals(11086300, $jp['detail']['proposal']['base']);
		$this->assertSame(['jenis' => 'maks', 'nilai' => 11086300.0], $jp['detail']['proposal']['limit']);
		$this->assertNull($jp['detail']['current']['limit']);
		$this->assertSame("JP: not on the candidate's C&B form", $jp['explanation']['current']);
		$this->assertSame(['I01' => 12000000.0, 'I19' => 1500000.0], $jp['detail']['proposal']['components']);
		$this->assertStringContainsString('held at maks_gaji_jp', $jp['explanation']['rule']);
		$this->assertSame('JP: 1% x 11,086,300 = -110,863 (base: I01 12,000,000 + I19 1,500,000; held at the cap 11,086,300)', $jp['explanation']['proposal']);
	}

	public function test_the_monthly_tax_row_shows_the_yearly_calculation(): void
	{
		$tax = $this->sheet()['deductions_monthly']['tax'];

		// CURRENT is the form as filled (no tax line): nothing worked out
		$this->assertSame('D04', $tax['kode']);
		$this->assertEquals(0, $tax['current']);
		$this->assertNull($tax['detail']['current']['yearly']);
		$this->assertSame("Tax: not on the candidate's C&B form", $tax['explanation']['current']);
		$this->assertStringContainsString('= PKP', $tax['explanation']['proposal']);
		$this->assertStringContainsString('Pasal 17', $tax['explanation']['rule']);
	}

	public function test_thr_and_bpc_blocks_hold_amount_tax_and_nett(): void
	{
		$annual = $this->sheet()['annual_cash'];

		$this->assertSame('I57', $annual['thr']['kode']);
		$this->assertEquals(13500000, $annual['thr']['amount']['proposal']);
		$this->assertStringContainsString('+ annual 13,500,000', $annual['thr']['tax']['explanation']['proposal']);
		$this->assertStringContainsString('without: gross 162,000,000 + company premiums', $annual['thr']['tax']['explanation']['proposal']);
		$this->assertEquals($annual['thr']['amount']['proposal'] + $annual['thr']['tax']['proposal'], $annual['thr']['total_nett']['proposal']);
		$this->assertSame('I70', $annual['bpc']['kode']);
		$this->assertStringContainsString('+ annual 15,500,000', $annual['bpc']['tax']['explanation']['proposal']); // THR + BPC
		$this->assertSame('B01', $annual['other']['bonus']['kode']);
		$this->assertEquals(5000000, $annual['other']['bonus']['proposal']);
		$this->assertSame('B01', $annual['other_tax']['formula']);
		$this->assertLessThan(0, $annual['other_tax']['proposal']); // the bonus adds tax on top of THR and BPC
	}

	public function test_totals_carry_formulas(): void
	{
		$sheet = $this->sheet();

		$this->assertEquals($sheet['total_monthly']['nett_income']['proposal'], $this->hasil()['proposal']['total']['nett_bulanan']);
		$this->assertStringContainsString('= ' . number_format($this->hasil()['proposal']['total']['nett_tahunan']), $sheet['total_yearly']['nett_income']['explanation']['proposal']);
		$this->assertSame('Medical 25jt', $sheet['benefits'][0]['nilai_proposal']['keterangan']);
		$this->assertSame('TK/0', $sheet['info']['kode_tipe_ptkp']);
		$this->assertSame([['jenis' => 'x']], $sheet['info']['warnings']);
	}

	public function test_formula_is_the_plain_code_expression_for_rows_built_from_components(): void
	{
		$sheet = $this->sheet();

		$this->assertSame('I01+I19', $sheet['cash_monthly']['gross']['total']['formula']);
		$this->assertSame('I14+I48', $sheet['cash_monthly']['nett']['total']['formula']);
		$this->assertSame('I01+I19', $sheet['deductions_monthly']['bpjs_jht']['formula']);  // the BPJS TK formula of payroll
		$this->assertSame('I01+I19', $sheet['deductions_monthly']['bpjs_kes']['formula']);
		$this->assertSame('I01+I19', $sheet['deductions_monthly']['tax']['formula']); // the gross monthly lines; nett allowances stay out
		$this->assertSame('I57', $sheet['annual_cash']['thr']['amount']['formula']);
		$this->assertSame('I01+I19+I57', $sheet['annual_cash']['thr']['tax']['formula']);
		$this->assertSame('I01+I19+I57+I70', $sheet['annual_cash']['bpc']['tax']['formula']);
		$this->assertNull($sheet['total_monthly']['nett_income']['formula']); // built from other rows, not from components
		$this->assertArrayNotHasKey('formula', $sheet['cash_monthly']['gross']['basic_salary']); // a typed row has no formula

		// the codes of a formula are exactly the tokens a front end can pull out with a regex
		preg_match_all('/[A-Z]\d+/', $sheet['deductions_monthly']['tax']['formula'], $m);
		$this->assertSame(['I01', 'I19'], $m[0]);
	}

	public function test_without_a_snapshot_only_the_typed_lines_show(): void
	{
		$sheet = ProposalSheetView::build($this->current(), $this->proposal(), null, $this->names());

		$this->assertFalse($sheet['calculated']);
		$this->assertNull($sheet['deductions_monthly']);
		$this->assertNull($sheet['total_monthly']);
		$this->assertNull($sheet['total_yearly']);
		$this->assertNull($sheet['annual_cash']['thr']['tax']);
		$this->assertEquals(12000000, $sheet['cash_monthly']['gross']['basic_salary']['proposal']);

		$empty = ProposalSheetView::build($this->current(), $this->proposal(), [], $this->names()); // the empty stub the older suites write
		$this->assertFalse($empty['calculated']);
	}

	/** 2026-12-02: the BPJS and tax rows carry the name of their payroll component; a stored sheet gets them on read. */
	public function test_bpjs_and_tax_rows_carry_the_component_name(): void
	{
		$names = ['D03' => 'Jamsostek 2%', 'D04' => 'PPh-21'];
		$rows = ProposalSheetView::withNames(['bpjs_jht' => ['kode' => 'D03'], 'tax' => ['kode' => 'D04', 'nama' => 'Kept'], 'bpjs_jp' => ['kode' => null]], $names);

		$this->assertSame('Jamsostek 2%', $rows['bpjs_jht']['nama']);
		$this->assertSame('Kept', $rows['tax']['nama']);
		$this->assertArrayNotHasKey('nama', $rows['bpjs_jp']);
		$this->assertNull(ProposalSheetView::withNames(null, $names));
	}

	public function test_deduction_rows_carry_the_cnb_category_of_their_component(): void
	{
		$categories = ['D03' => 'gross', 'D04' => 'gross', 'D06' => 'net', 'D08' => null];
		$rows = ProposalSheetView::withCategories([
			'bpjs_jht' => ['kode' => 'D03'], 'tax' => ['kode' => 'D04'], 'bpjs_kes' => ['kode' => 'D06'], 'bpjs_jp' => ['kode' => 'D08'],
			'potongan_lain' => ['kode' => null], 'note' => 'not a row',
		], $categories);

		$this->assertSame('gross', $rows['bpjs_jht']['kategori']);
		$this->assertSame('gross', $rows['tax']['kategori']);
		$this->assertSame('net', $rows['bpjs_kes']['kategori']);
		// empty category or no component: Nett, as before
		$this->assertSame('net', $rows['bpjs_jp']['kategori']);
		$this->assertSame('net', $rows['potongan_lain']['kategori']);
		$this->assertSame('not a row', $rows['note']);
		$this->assertNull(ProposalSheetView::withCategories(null, $categories));
	}
}
