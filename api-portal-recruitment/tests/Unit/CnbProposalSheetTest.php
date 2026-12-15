<?php

namespace Tests\Unit;

use App\Support\CnbProposalSheet;
use PHPUnit\Framework\TestCase;

/** The pure part of the C&B proposal service: no database, the payroll reads are passed in (like CnbProposalCalculatorTest's Excel rates). */
class CnbProposalSheetTest extends TestCase
{
	private function line(string $kode, string $sisi, float $jumlah, string $basis = 'gross', string $periode = 'bulanan', ?string $peran = null): array
	{
		return ['kode_komponen_gaji' => $kode, 'sisi' => $sisi, 'periode' => $periode, 'peran' => $peran, 'basis' => $basis, 'jumlah' => $jumlah];
	}

	private function input(array $override = []): array
	{
		return [
			'tanggal_berlaku' => '2026-12-01',
			'kode_template_gaji' => 'TG001', 'kode_bpjs_tk' => 'TK1', 'kode_bpjs_kes' => 'K1', 'kode_tipe_ptkp' => 'TK0',
			'lines' => [$this->line('I01', 'current', 10000000), $this->line('I01', 'proposal', 12000000)],
			'benefits' => [['nama' => 'Medical Inpatient', 'cnb_isian' => 'teks', 'nilai_proposal' => ['keterangan' => 'Max. Rp. 200 mio / annum'], 'keterangan' => 'room and board 1,750k / day']],
			...$override,
		];
	}

	private function payroll(): array
	{
		return [
			'rates' => [
				'tk_komponen' => ['I01'], 'kes_komponen' => ['I01'],
				'tk' => ['jht_tk' => 2.0, 'jp_tk' => 1.0, 'jkk' => 0.54, 'jkm' => 0.3, 'min_gaji' => 0, 'maks_gaji_jp' => 11086300],
				'kes' => ['karyawan' => 1.0, 'perusahaan' => 4.0, 'premi_maks' => 12000000, 'min_gaji' => 0],
				'pph' => [
					'ptkp' => 54000000, 'biaya_jabatan' => ['persen' => 5.0, 'maks_bulanan' => 500000],
					'lapisan' => [['akhir' => 60000000, 'persen' => 5.0], ['akhir' => 250000000, 'persen' => 15.0], ['akhir' => 500000000, 'persen' => 25.0], ['akhir' => 5000000000, 'persen' => 30.0], ['akhir' => null, 'persen' => 35.0]],
				],
			],
			'info' => [
				'tanggal' => '2026-12-01', 'kode_template_gaji' => 'TG001', 'kode_bpjs_tk' => 'TK1', 'kode_bpjs_kes' => 'K1',
				'rumus_bpjs_tk' => 'I01', 'rumus_bpjs_kes' => 'I01', 'kode_potongan' => ['jht' => 'I20', 'jp' => 'I21', 'kes' => 'I22', 'tax' => 'I23'],
				'kode_tipe_ptkp' => 'TK/0', 'ptkp' => 54000000,
			],
			'missing' => [],
		];
	}

	public function test_the_lines_are_split_by_side_in_the_calculator_shape(): void
	{
		[$current, $proposal] = CnbProposalSheet::sides([
			$this->line('I01', 'current', 10000000), $this->line('I01', 'proposal', 12000000), $this->line('I57', 'proposal', 13500000, 'gross', 'tahunan', 'thr'),
		]);

		$this->assertSame([['kode' => 'I01', 'jumlah' => 10000000.0, 'basis' => 'gross', 'periode' => 'bulanan', 'peran' => null, 'potongan' => false]], $current);
		$this->assertSame(['I01', 'I57'], array_column($proposal, 'kode'));
		$this->assertSame('thr', $proposal[1]['peran']);
	}

	public function test_every_missing_code_has_a_readable_message(): void
	{
		$codes = ['tanggal_berlaku', 'kode_template_gaji', 'kode_bpjs_tk', 'kode_bpjs_kes', 'kode_tipe_ptkp', 'bpjs_tk_formula', 'unsupported_bpjs_formula', 'bpjs_tk_rate', 'bpjs_kes_formula', 'bpjs_kes_rate', 'ptkp', 'pph_tarif', 'biaya_jabatan'];
		$messages = CnbProposalSheet::messagesFor($codes);

		$this->assertSame($codes, array_keys($messages));
		foreach ($messages as $code => $text) $this->assertNotSame($code, $text);
		$this->assertSame(['something_new' => 'something_new'], CnbProposalSheet::messagesFor(['something_new']));
		$this->assertSame([], CnbProposalSheet::messagesFor([]));
	}

	public function test_missing_choices_name_the_date_and_every_empty_choice(): void
	{
		$this->assertSame([], CnbProposalSheet::missingChoices($this->input()));
		$this->assertSame(['tanggal_berlaku', 'kode_bpjs_tk'], CnbProposalSheet::missingChoices($this->input(['tanggal_berlaku' => null, 'kode_bpjs_tk' => ''])));
	}

	/** An employee type HRIS does not register with BPJS Kesehatan (e.g. Magang): no type to pick, the share is 0 and the sheet says so. */
	public function test_not_registered_with_bpjs_kesehatan_is_calculated_without_it(): void
	{
		$input = $this->input(['kode_bpjs_kes' => null, 'bpjs_kes_tidak_terdaftar' => true]);
		$this->assertSame([], CnbProposalSheet::missingChoices($input));
		$this->assertSame(['kode_bpjs_kes'], CnbProposalSheet::missingChoices($this->input(['kode_bpjs_kes' => null])));

		$payroll = $this->payroll();
		$payroll['rates']['kes'] = ['karyawan' => 0, 'perusahaan' => 0, 'premi_maks' => 0, 'min_gaji' => 0];
		$payroll['rates']['kes_komponen'] = [];
		$payroll['info'] = [...$payroll['info'], 'kode_bpjs_kes' => null, 'rumus_bpjs_kes' => '', 'bpjs_kes_tidak_terdaftar' => true];
		$result = CnbProposalSheet::assemble($input, $payroll, []);
		$this->assertSame([], $result['missing']);
		$this->assertEquals(0, $result['hasil']['proposal']['bpjs']['kes']['jumlah']);
		$this->assertEquals(0, $result['hasil']['proposal']['bpjs']['perusahaan']['kes']['jumlah']);
		$this->assertEquals(-240000, $result['hasil']['proposal']['bpjs']['jht']['jumlah']);
		$this->assertContains('bpjs_kes_tidak_terdaftar', array_column($result['hasil']['sheet']['info']['warnings'], 'jenis'));
	}

	public function test_with_something_missing_only_the_typed_lines_and_benefits_are_kept(): void
	{
		$result = CnbProposalSheet::assemble($this->input(['kode_template_gaji' => null]), null, ['I01' => 'Basic Salary']);

		$this->assertSame(['kode_template_gaji'], $result['missing']);
		$this->assertSame(['kode_template_gaji'], $result['hasil']['missing']);
		$this->assertArrayNotHasKey('current', $result['hasil']);
		$this->assertFalse($result['hasil']['sheet']['calculated']);
		$this->assertEquals(12000000, $result['hasil']['sheet']['cash_monthly']['gross']['basic_salary']['proposal']);
		$this->assertSame('Medical Inpatient', $result['hasil']['benefits'][0]['nama']);
	}

	public function test_a_payroll_gap_blocks_the_figures_and_is_reported(): void
	{
		$result = CnbProposalSheet::assemble($this->input(), ['rates' => null, 'info' => [], 'missing' => ['pph_tarif']], []);

		$this->assertSame(['pph_tarif'], $result['missing']);
		$this->assertArrayNotHasKey('proposal', $result['hasil']);
	}

	public function test_a_complete_input_stores_figures_formulas_names_and_the_finished_sheet(): void
	{
		$result = CnbProposalSheet::assemble($this->input(), $this->payroll(), ['I01' => 'Basic Salary', 'I20' => 'JHT']);
		$hasil = $result['hasil'];

		$this->assertSame([], $result['missing']);
		$this->assertSame([], $hasil['missing']);
		$this->assertEquals(0, $hasil['current']['bpjs']['jht']['jumlah']); // CURRENT = the form as filled
		$this->assertEquals(-240000, $hasil['proposal']['bpjs']['jht']['jumlah']);
		$this->assertSame('I01', $hasil['sumber']['rumus_bpjs_tk']);
		$this->assertTrue($hasil['sheet']['calculated']);
		$this->assertSame('I01', $hasil['sheet']['info']['rumus_bpjs_tk']);
		$this->assertEquals(-240000, $hasil['sheet']['deductions_monthly']['bpjs_jht']['proposal']);
		$this->assertSame('Basic Salary', $hasil['names']['I01']);
		// a free text row keeps its name, answer and note
		$this->assertSame([[
			'kode_field' => null, 'urutan' => 1, 'nama' => 'Medical Inpatient', 'cnb_isian' => 'teks',
			'nilai_current' => null, 'nilai_expected' => null, 'nilai_proposal' => ['keterangan' => 'Max. Rp. 200 mio / annum'],
			'keterangan' => 'room and board 1,750k / day',
		]], $hasil['benefits']);
	}

	public function test_template_and_free_benefit_rows_keep_their_answers(): void
	{
		$benefits = [
			['kode_field' => 'hari_cuti', 'nama' => 'Hari Cuti', 'cnb_isian' => 'hari', 'nilai_current' => ['hari' => 12], 'nilai_expected' => ['hari' => 15], 'nilai_proposal' => ['hari' => 14]],
			['nama' => 'Mess Karyawan', 'cnb_isian' => 'ya_tidak', 'nilai_proposal' => ['ya_tidak' => true]],
		];
		$rows = CnbProposalSheet::assemble($this->input(['benefits' => $benefits]), null, [])['hasil']['benefits'];

		$this->assertSame(['hari_cuti', 1, 'Hari Cuti', 'hari'], [$rows[0]['kode_field'], $rows[0]['urutan'], $rows[0]['nama'], $rows[0]['cnb_isian']]);
		$this->assertSame(['hari' => 14], $rows[0]['nilai_proposal']);
		$this->assertNull($rows[1]['kode_field']);                         // a free row payroll added
		$this->assertSame(['ya_tidak' => true], $rows[1]['nilai_proposal']);
	}

	public function test_a_formula_line_is_worked_out_from_the_other_proposal_lines(): void
	{
		$formulas = ['I57' => ['formula' => ['I01', 'I31'], 'kategori' => 'annual']];
		$line = fn(string $kode, string $sisi, float $jumlah, array $extra = []): array => ['kode_komponen_gaji' => $kode, 'sisi' => $sisi, 'jumlah' => $jumlah, 'basis' => 'gross', 'periode' => 'bulanan', 'peran' => null, ...$extra];

		// sent with another amount: replaced
		$out = CnbProposalSheet::applyFormulas(['lines' => [
			$line('I01', 'proposal', 10000000), $line('I31', 'proposal', 1000000),
			$line('I57', 'proposal', 1, ['periode' => 'tahunan', 'peran' => 'thr']), $line('I57', 'current', 8000000, ['periode' => 'tahunan', 'peran' => 'thr']),
		]], $formulas);
		$thr = array_values(array_filter($out['lines'], fn($l) => $l['kode_komponen_gaji'] === 'I57' && $l['sisi'] === 'proposal'));
		$this->assertCount(1, $thr);
		$this->assertEquals(11000000, $thr[0]['jumlah']);
		$this->assertSame('thr', $thr[0]['peran']);

		// not sent: added with the period and role of its Current line
		$out = CnbProposalSheet::applyFormulas(['lines' => [
			$line('I01', 'proposal', 10000000), $line('I57', 'current', 8000000, ['periode' => 'tahunan', 'peran' => 'thr']),
		]], $formulas);
		$added = end($out['lines']);
		$this->assertSame(['I57', 'proposal', 10000000.0, 'tahunan', 'thr'], [$added['kode_komponen_gaji'], $added['sisi'], $added['jumlah'], $added['periode'], $added['peran']]);

		// nothing to add up: the line is dropped
		$out = CnbProposalSheet::applyFormulas(['lines' => [$line('I57', 'proposal', 500000)]], $formulas);
		$this->assertSame([], $out['lines']);
	}

	public function test_the_cnb_formula_is_codes_joined_by_plus_only(): void
	{
		$this->assertSame(['I01', 'I31'], \App\Support\PayrollRates::cnbFormula(' i01 + I31 '));
		$this->assertSame(['I57'], \App\Support\PayrollRates::cnbFormula('I57'));
		$this->assertNull(\App\Support\PayrollRates::cnbFormula(null));
		$this->assertNull(\App\Support\PayrollRates::cnbFormula(''));
		$this->assertNull(\App\Support\PayrollRates::cnbFormula('I01-I31'));
		$this->assertNull(\App\Support\PayrollRates::cnbFormula('I01*2'));
		$this->assertNull(\App\Support\PayrollRates::cnbFormula('I01++I31'));
	}
}
