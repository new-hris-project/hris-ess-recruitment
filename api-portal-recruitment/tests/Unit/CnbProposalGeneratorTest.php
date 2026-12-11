<?php

namespace Tests\Unit;

use App\Support\CnbProposalGenerator;
use PHPUnit\Framework\TestCase;

/** The pure part of Generate: template rows, the C&B form's Current / Expected, criteria rows, other lines, benefits and dropped codes. */
class CnbProposalGeneratorTest extends TestCase
{
	private function line(string $key, string $label, string $seksi, ?string $kode, string $isian = 'amount', bool $berulang = false): array
	{
		return ['kode_field' => $key, 'label' => $label, 'seksi' => $seksi, 'seksi_judul' => $seksi, 'cnb_isian' => $isian, 'berulang' => $berulang, 'kode_komponen_gaji' => $kode];
	}

	private function item(string $key, string $sisi, ?float $jumlah, string $basis = 'gross', int $urutan = 1, ?string $kode = null, ?string $nama = null, ?bool $yaTidak = null): array
	{
		return ['kode_field' => $key, 'kode_komponen_gaji' => $kode, 'nama_komponen' => $nama, 'sisi' => $sisi, 'urutan' => $urutan, 'basis' => $basis, 'jumlah' => $jumlah, 'ya_tidak' => $yaTidak, 'hari' => null, 'tenor_tahun' => null, 'keterangan' => null];
	}

	private function koreksi(string $aksi, string $field, int $urutan = 1, array $extra = []): array
	{
		return ['id' => null, 'kode_field' => $field, 'urutan' => $urutan, 'aksi' => $aksi, 'sisi' => $extra['sisi'] ?? 'semua', 'kode_komponen_gaji' => $extra['kode_komponen_gaji'] ?? null,
			'mode' => $extra['mode'] ?? null, 'jumlah' => $extra['jumlah'] ?? null, 'basis' => $extra['basis'] ?? null, 'alasan' => null];
	}

	public function test_pindah_moves_an_other_line_into_a_component(): void
	{
		$sum = $this->build(['I01' => 0], [$this->koreksi('pindah', 'tunjangan_lainnya', 1, ['kode_komponen_gaji' => 'I01', 'mode' => 'jumlahkan'])]);
		$basic = $this->row($sum, 'I01');

		$this->assertEquals(9000000, $basic['current']['jumlah']);              // 8M (form) + 1M ("Gaji")
		$this->assertSame('pindah', $basic['koreksi'][0]['aksi']);
		$this->assertSame('Gaji', $basic['koreksi'][0]['dari']['nama']);
		$this->assertSame(['Internet', 'Bonus'], array_column($sum['others'], 'nama')); // "Gaji" left the other lines

		$replace = $this->build(['I01' => 0], [$this->koreksi('pindah', 'tunjangan_lainnya', 1, ['kode_komponen_gaji' => 'I01', 'mode' => 'ganti'])]);
		$this->assertSame(['jumlah' => 1000000.0, 'basis' => 'gross'], $this->row($replace, 'I01')['current']);
		$this->assertSame(['jumlah' => 11000000.0, 'basis' => 'gross'], $this->row($replace, 'I01')['expected']); // "Gaji" had no expected
	}

	public function test_section_b_lines_and_net_components_go_to_monthly_nett(): void
	{
		$template = [
			['kode' => 'I01', 'nama' => 'Basic Salary', 'type' => 'Individual', 'kategori' => 'gross'],
			['kode' => 'I11', 'nama' => 'Biaya Driver', 'type' => 'Individual', 'kategori' => 'net'],
			['kode' => 'I57', 'nama' => 'THR', 'type' => 'Editable', 'kategori' => 'annual'],
		];
		$lines = [
			'gaji_pokok' => $this->line('gaji_pokok', 'Gaji Pokok', 'A', 'I01'),
			'tunjangan_lainnya' => $this->line('tunjangan_lainnya', 'Tunjangan Lainnya', 'A', null, 'amount', true),
			'thp_lainnya' => [...$this->line('thp_lainnya', 'Take Home Pay Lainnya (Nett)', 'B', null, 'amount', true), 'bulanan_nett' => true],
			'thr' => $this->line('thr', 'THR', 'C', 'I57'),
			'tunjangan_tahunan_lainnya' => $this->line('tunjangan_tahunan_lainnya', 'Tunjangan Tahunan Lainnya', 'C', null, 'amount', true),
		];
		$items = [
			$this->item('tunjangan_lainnya', 'current', 100000, 'gross', 1, null, 'Internet'),
			$this->item('thp_lainnya', 'current', 200000, 'nett', 1, null, 'biaya driver'),
			$this->item('tunjangan_tahunan_lainnya', 'current', 300000, 'gross', 1, null, 'Insentif'),
		];
		$result = CnbProposalGenerator::build($template, $lines, $items, [], []);
		$bagian = array_column($result['others'], 'bagian', 'nama');

		$this->assertSame(['Internet' => 'gross', 'biaya driver' => 'nett', 'Insentif' => 'tahunan'], $bagian);
		$this->assertSame('bulanan', $result['others'][1]['periode']);           // B is monthly
		$this->assertSame('nett', $this->row($result, 'I11')['bagian']);
		$this->assertSame('gross', $this->row($result, 'I01')['bagian']);
		$this->assertSame('tahunan', $this->row($result, 'I57')['bagian']);
	}

	public function test_ubah_corrects_one_side_and_keeps_the_original(): void
	{
		$result = $this->build(['I01' => 0], [
			$this->koreksi('ubah', 'gaji_pokok', 1, ['sisi' => 'current', 'jumlah' => 9000000, 'basis' => 'gross']),
			$this->koreksi('ubah', '#I71', 1, ['sisi' => 'current', 'jumlah' => 300000, 'basis' => 'gross']),
		]);
		$basic = $this->row($result, 'I01');

		$this->assertSame(['jumlah' => 9000000.0, 'basis' => 'gross'], $basic['current']);
		$this->assertSame(['jumlah' => 8000000.0, 'basis' => 'nett'], $basic['koreksi'][0]['asli']);
		$this->assertSame(['jumlah' => 11000000.0, 'basis' => 'gross'], $basic['expected']); // the other side is untouched
		$this->assertEquals(300000, $this->row($result, 'I71')['current']['jumlah']);         // a component the candidate did not fill
		$this->assertNull($this->row($result, 'I71')['koreksi'][0]['asli']);
	}

	public function test_abaikan_leaves_the_line_off_and_lists_it(): void
	{
		$result = $this->build(['I01' => 0], [$this->koreksi('abaikan', 'tunjangan_lainnya', 2)]);

		$this->assertSame(['Gaji', 'Bonus'], array_column($result['others'], 'nama'));
		$this->assertSame('Internet', $result['diabaikan'][0]['nama']);
	}

	private function build(array $typed = ['I01' => 12000000, 'X99' => 5], array $koreksi = []): array
	{
		$template = [
			['kode' => 'I01', 'nama' => 'Basic Salary', 'type' => 'Individual'],
			['kode' => 'I25', 'nama' => 'Uang Makan', 'type' => 'Items by Criteria'],
			['kode' => 'I26', 'nama' => 'Bantuan Transport', 'type' => 'Items by Criteria'],
			['kode' => 'I57', 'nama' => 'THR', 'type' => 'Editable'],
			['kode' => 'I15', 'nama' => 'B. Perjalanan Cuti', 'type' => 'Individual'],
			['kode' => 'I71', 'nama' => 'Tunjangan Komunikasi', 'type' => 'Editable'],
		];
		$lines = [
			'gaji_pokok' => $this->line('gaji_pokok', 'Gaji Pokok', 'A', 'I01'),
			'tunjangan_makan' => $this->line('tunjangan_makan', 'Tunjangan Makan', 'A', 'I25'),
			'tunjangan_lainnya' => $this->line('tunjangan_lainnya', 'Tunjangan Lainnya', 'A', null, 'amount', true),
			'thr' => $this->line('thr', 'THR', 'C', 'I57'),
			'bonus' => $this->line('bonus', 'Bonus', 'C', 'I24'),
			'bantuan_perjalanan_cuti' => $this->line('bantuan_perjalanan_cuti', 'BPC', 'C', 'I15'),
			'bpjs_kesehatan' => $this->line('bpjs_kesehatan', 'BPJS Kesehatan', 'D', null, 'ya_tidak'),
			'benefit_lainnya' => $this->line('benefit_lainnya', 'Benefit Lainnya', 'D', null, 'teks', true),
		];
		$items = [
			$this->item('gaji_pokok', 'current', 8000000, 'nett', 1, 'I01'), $this->item('gaji_pokok', 'expected', 11000000, 'gross', 1, 'I01'),
			$this->item('tunjangan_makan', 'current', 600000, 'gross', 1, 'I25'),
			$this->item('tunjangan_lainnya', 'current', 1000000, 'gross', 1, null, 'Gaji'),
			$this->item('tunjangan_lainnya', 'current', 300000, 'gross', 2, null, 'Internet'), $this->item('tunjangan_lainnya', 'expected', 400000, 'gross', 2, null, 'Internet'),
			$this->item('thr', 'current', 8000000, 'gross', 1, 'I57'),
			$this->item('bonus', 'current', 5000000, 'gross', 1, 'I24'),
			$this->item('bpjs_kesehatan', 'current', null, 'gross', 1, null, null, true),
		];
		$criteria = ['I25' => ['jumlah' => 25000.0, 'kriteria' => [['input' => 'kode_perusahaan', 'nilai' => 'J21']], 'prorate' => true]];

		return CnbProposalGenerator::build($template, $lines, $items, $criteria, $typed, $koreksi);
	}

	private function row(array $result, string $kode): array
	{
		return array_values(array_filter($result['rows'], fn($r) => $r['kode'] === $kode))[0];
	}

	public function test_rows_follow_the_cnb_flag_and_component_type(): void
	{
		$template = [
			['kode' => 'I01', 'nama' => 'Basic Salary', 'type' => 'Individual', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'gross'],
			['kode' => 'I57', 'nama' => 'THR', 'type' => 'Editable', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'annual'],
			['kode' => 'I60', 'nama' => 'JP Company', 'type' => 'BPJS Ketenagakerjaan', 'iod' => 'Income', 'cnb' => false, 'kategori' => null], // left off
			['kode' => 'I56', 'nama' => 'JKK JKM', 'type' => 'BPJS Ketenagakerjaan', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'gross'],
			['kode' => 'I52', 'nama' => 'Tunjangan PPh-21', 'type' => 'Tunjangan PPh-21', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'gross'],
			['kode' => 'I06', 'nama' => 'Inhealth Premi', 'type' => 'Items by Schedule', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'gross'], // nobody filled it
			['kode' => 'I61', 'nama' => 'Medical Claim', 'type' => 'Medical Claim', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'gross'],
			['kode' => 'D04', 'nama' => 'PPh-21', 'type' => 'PPh-21', 'iod' => 'Deduction', 'cnb' => true, 'kategori' => 'net'],
		];
		$lines = [
			'thr' => $this->line('thr', 'THR', 'C', 'I57'),
			'medical' => $this->line('medical', 'Medical', 'A', 'I61'),
			'pajak' => $this->line('pajak', 'Tunjangan Pajak', 'A', 'I52'),
		];
		$items = [$this->item('medical', 'current', 500000, 'gross', 1, 'I61'), $this->item('pajak', 'current', 400000, 'nett', 1, 'I52')];
		$rows = CnbProposalGenerator::build($template, $lines, $items, [], ['I56' => 9, 'I01' => 5])['rows'];
		$modes = array_column($rows, 'mode', 'kode');

		// every deduction is listed: a formula one (PPh-21) read only
		$this->assertSame(['D04' => 'potongan_rumus', 'I01' => 'input', 'I52' => 'sistem', 'I56' => 'sistem', 'I57' => 'input', 'I61' => 'kejadian'], $modes);
		$this->assertEquals(0, array_column($rows, 'proposal', 'kode')['I56']);   // typed 9 is ignored: the system works it out
		$this->assertEquals(400000, array_column($rows, 'current', 'kode')['I52']['jumlah']); // the candidate's figure stays
	}

	public function test_a_benefit_line_with_a_setting_is_locked_with_its_value(): void
	{
		$template = [['kode' => 'I01', 'nama' => 'Basic Salary', 'type' => 'Individual']];
		$lines = ['hari_cuti' => $this->line('hari_cuti', 'Hari Cuti', 'D', null, 'hari'), 'asuransi' => $this->line('asuransi', 'Asuransi', 'D', null, 'ya_tidak')];
		$defaults = ['hari_cuti' => ['nilai' => ['hari' => 14], 'sumber' => 'Batas plafon cuti B05 · grup C']];
		$benefits = array_column(CnbProposalGenerator::build($template, $lines, [], [], [], [], $defaults)['benefits'], null, 'kode_field');

		$this->assertTrue($benefits['hari_cuti']['locked']);
		$this->assertSame(['hari' => 14], $benefits['hari_cuti']['nilai_proposal']);
		$this->assertSame('Batas plafon cuti B05 · grup C', $benefits['hari_cuti']['sumber']);
		$this->assertFalse($benefits['asuransi']['locked']); // payroll fills it
	}

	public function test_a_candidate_benefit_line_can_be_left_off(): void
	{
		$lines = ['benefit_lainnya' => $this->line('benefit_lainnya', 'Benefit Lainnya', 'D', null, 'teks', true)];
		$items = [$this->item('benefit_lainnya', 'current', null, 'gross', 1, null, 'Kacamata')];
		$result = CnbProposalGenerator::build([], $lines, $items, [], [], [$this->koreksi('abaikan', 'benefit_lainnya', 1)]);

		$this->assertSame([], $result['benefits']);
		$this->assertSame('Kacamata', $result['diabaikan'][0]['nama']);
	}

	public function test_other_medical_types_come_as_locked_rows_of_their_own(): void
	{
		$extra = [['kode_field' => '#MT003', 'nama' => 'Frame', 'cnb_isian' => 'amount', 'nilai_proposal' => ['jumlah' => 300000, 'keterangan' => '1x per 36 bulan'], 'sumber' => 'Medical template MED-C · MT003']];
		$benefits = CnbProposalGenerator::build([], [], [], [], [], [], [], $extra)['benefits'];

		$this->assertSame('#MT003', $benefits[0]['kode_field']);
		$this->assertTrue($benefits[0]['locked']);
		$this->assertNull($benefits[0]['current']);
		$this->assertSame('1x per 36 bulan', $benefits[0]['nilai_proposal']['keterangan']);
	}

	public function test_every_template_component_is_a_row_ordered_by_code(): void
	{
		$this->assertSame(['I01', 'I15', 'I25', 'I26', 'I57', 'I71'], array_column($this->build()['rows'], 'kode'));
	}

	public function test_current_and_expected_come_from_the_form_by_payroll_code(): void
	{
		$basic = $this->row($this->build(), 'I01');

		$this->assertSame(['jumlah' => 8000000.0, 'basis' => 'nett'], $basic['current']);
		$this->assertSame(['jumlah' => 11000000.0, 'basis' => 'gross'], $basic['expected']);
		$this->assertEquals(12000000, $basic['proposal']);          // typed, kept
		$this->assertNull($this->row($this->build(), 'I71')['current']); // nothing filled
	}

	public function test_criteria_rows_are_locked_and_take_salary_by_criteria_or_zero(): void
	{
		$result = $this->build(['I25' => 999]);
		$makan = $this->row($result, 'I25');
		$transport = $this->row($result, 'I26');

		$this->assertTrue($makan['locked']);
		$this->assertEquals(25000, $makan['proposal']);  // typed 999 is ignored on a criteria row
		$this->assertSame(['matched' => true, 'label' => 'Perusahaan J21', 'missing' => false, 'not_new_hire' => false], $makan['kriteria']);
		$this->assertTrue($transport['locked']);
		$this->assertEquals(0, $transport['proposal']);
		$this->assertFalse($transport['kriteria']['matched']);
		$this->assertFalse($this->row($result, 'I01')['locked']);
	}

	public function test_annual_rows_and_roles_follow_the_form_section_of_the_thr_line(): void
	{
		$result = $this->build();

		$this->assertSame(['tahunan', 'thr'], [$this->row($result, 'I57')['periode'], $this->row($result, 'I57')['peran']]);
		$this->assertSame(['tahunan', 'bpc'], [$this->row($result, 'I15')['periode'], $this->row($result, 'I15')['peran']]);
		$this->assertSame(['bulanan', null], [$this->row($result, 'I01')['periode'], $this->row($result, 'I01')['peran']]);
	}

	public function test_other_lines_are_the_named_lines_and_codes_the_template_lacks(): void
	{
		$others = $this->build()['others'];

		$this->assertSame(['Gaji', 'Internet', 'Bonus'], array_column($others, 'nama'));
		$this->assertSame(['jumlah' => 400000.0, 'basis' => 'gross'], $others[1]['expected']);
		$this->assertSame('I24', $others[2]['kode_komponen_gaji']); // mapped, but not in this template
		$this->assertSame('tahunan', $others[2]['periode']);
	}

	public function test_benefits_are_the_lines_without_a_payroll_code_and_dropped_lists_codes_left_out(): void
	{
		$result = $this->build();

		$this->assertSame(['bpjs_kesehatan'], array_column($result['benefits'], 'kode_field')); // benefit lainnya has no answer: no row
		$this->assertTrue($result['benefits'][0]['current']['ya_tidak']);
		$this->assertSame([['kode' => 'X99', 'jumlah' => 5.0]], $result['dropped']);
	}

	public function test_deductions_are_listed_formula_ones_read_only_and_the_others_typed(): void
	{
		$template = [
			['kode' => 'I01', 'nama' => 'Basic Salary', 'type' => 'Individual', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'gross'],
			['kode' => 'D01', 'nama' => 'Pinjaman Perusahaan', 'type' => 'Loan Installment', 'iod' => 'Deduction', 'cnb' => true, 'kategori' => 'net'],
			['kode' => 'D03', 'nama' => 'Jamsostek 2%', 'type' => 'BPJS Ketenagakerjaan', 'iod' => 'Deduction', 'cnb' => true, 'kategori' => 'net'],
			['kode' => 'D05', 'nama' => 'Pot. JKK JKM', 'type' => 'Formula', 'iod' => 'Deduction', 'cnb' => true, 'kategori' => 'net'],
			['kode' => 'D52', 'nama' => 'Potongan InHealth', 'type' => 'Items by Schedule', 'iod' => 'Deduction', 'cnb' => true, 'kategori' => 'net'],
			['kode' => 'D98', 'nama' => 'Potongan Cuti (-)', 'type' => 'Attendance Penalty', 'iod' => 'Deduction', 'cnb' => true, 'kategori' => 'net'],
			['kode' => 'D99', 'nama' => 'Potongan Lain-Lain', 'type' => 'Editable', 'iod' => 'Deduction', 'cnb' => true, 'kategori' => 'net'],
		];
		$rows = CnbProposalGenerator::build($template, [], [], [], ['D01' => 500000, 'D03' => 7])['rows'];
		$by = array_column($rows, null, 'kode');

		$this->assertSame('potongan', $by['D01']['mode']);
		$this->assertFalse($by['D01']['locked']);
		$this->assertEquals(500000, $by['D01']['proposal']);              // what payroll typed is kept
		$this->assertSame('potongan', $by['D52']['mode']);
		$this->assertSame('potongan', $by['D99']['mode']);
		foreach (['D03', 'D05', 'D98'] as $kode) {
			$this->assertSame('potongan_rumus', $by[$kode]['mode']);
			$this->assertTrue($by[$kode]['locked']);
		}
		$this->assertEquals(0, $by['D03']['proposal']);                    // typed 7 is ignored: the formula works it out
		$this->assertSame('Deduction', $by['D01']['iod']);
		$this->assertSame('Income', $by['I01']['iod']);
	}

	/** 2026-12-02: the section comes from kategori_cnb; the THR / BPC component stays annual whatever its kategori. */
	public function test_the_section_follows_the_cnb_category(): void
	{
		$template = [
			['kode' => 'B01', 'nama' => 'Bonus', 'type' => 'Editable', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'annual'],
			['kode' => 'I01', 'nama' => 'Basic Salary', 'type' => 'Individual', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'gross'],
			['kode' => 'I57', 'nama' => 'THR', 'type' => 'Editable', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'gross'],
		];
		$lines = ['thr' => $this->line('thr', 'THR', 'C', 'I57')];
		$by = array_column(CnbProposalGenerator::build($template, $lines, [], [], [])['rows'], null, 'kode');

		$this->assertSame(['tahunan', null], [$by['B01']['periode'], $by['B01']['peran']]);
		$this->assertSame('bulanan', $by['I01']['periode']);
		$this->assertSame(['tahunan', 'thr'], [$by['I57']['periode'], $by['I57']['peran']]);
	}

	/** QA B46/B69: a line the candidate left empty (no current, no expected) is not an other line to settle; a filled one or one payroll corrected stays. */
	public function test_an_empty_line_is_not_an_other_line(): void
	{
		$template = [['kode' => 'I01', 'nama' => 'Basic Salary', 'type' => 'Individual', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'gross']];
		$lines = [
			'kinerja' => $this->line('kinerja', 'Tunjangan Kinerja', 'A', 'I77'),
			'pulsa' => $this->line('pulsa', 'Pulsa', 'A', 'I78'),
			'thr' => $this->line('thr', 'THR', 'A', 'I79'),
		];
		$items = [$this->item('pulsa', 'expected', 150000, 'gross', 1, 'I78')];
		$result = CnbProposalGenerator::build($template, $lines, $items, [], []);
		$this->assertSame(['Pulsa'], array_column($result['others'], 'nama'));

		// an empty line payroll already set to zero keeps its correction (payroll can take it back)
		$result = CnbProposalGenerator::build($template, $lines, $items, [], [], [$this->koreksi('nol', 'thr')]);
		$this->assertSame(['Pulsa', 'THR'], array_column($result['others'], 'nama'));
	}

	/** A component payroll left off the C&B proposal: no row, the candidate's amount goes to the other lines, its typed Proposal is dropped. */
	public function test_a_component_off_the_proposal_goes_to_the_other_lines(): void
	{
		$template = [
			['kode' => 'I01', 'nama' => 'Basic Salary', 'type' => 'Individual', 'iod' => 'Income', 'cnb' => true, 'kategori' => 'gross'],
			['kode' => 'I1401', 'nama' => 'Biaya Phone', 'type' => 'Individual', 'iod' => 'Income', 'cnb' => false, 'kategori' => null],
		];
		$lines = ['phone' => $this->line('phone', 'Phone', 'A', 'I1401')];
		$items = [$this->item('phone', 'current', 200000, 'gross', 1, 'I1401')];
		$result = CnbProposalGenerator::build($template, $lines, $items, [], ['I1401' => 300000]);

		$this->assertSame(['I01'], array_column($result['rows'], 'kode'));
		$this->assertSame(['I1401'], array_column($result['others'], 'kode_komponen_gaji'));
		$this->assertSame(['jumlah' => 200000.0, 'basis' => 'gross'], $result['others'][0]['current']);
		$this->assertSame([['kode' => 'I1401', 'jumlah' => 300000.0]], $result['dropped']);
	}

	public function test_a_criteria_component_without_salary_by_criteria_is_flagged_missing(): void
	{
		$template = [
			['kode' => 'I01', 'nama' => 'Basic Salary', 'type' => 'Individual'],
			['kode' => 'I25', 'nama' => 'Uang Makan', 'type' => 'Items by Criteria'],
			['kode' => 'I26', 'nama' => 'Bantuan Transport', 'type' => 'Items by Criteria'],
		];
		$result = CnbProposalGenerator::build($template, [], [], [], [], [], [], [], ['I26']);

		$this->assertFalse($this->row($result, 'I25')['kriteria']['missing']);  // has criteria, only no match
		$this->assertTrue($this->row($result, 'I26')['kriteria']['missing']);
		$this->assertNull($this->row($result, 'I01')['kriteria']);
	}

	public function test_a_formula_component_is_locked_and_adds_up_the_proposal_of_its_codes(): void
	{
		$template = [
			['kode' => 'I01', 'nama' => 'Basic Salary', 'type' => 'Individual', 'kategori' => 'gross'],
			['kode' => 'I25', 'nama' => 'Uang Makan', 'type' => 'Items by Criteria', 'kategori' => 'gross'],
			['kode' => 'I31', 'nama' => 'Tunjangan Prestasi', 'type' => 'Tunjangan Prestasi', 'kategori' => 'gross'],
			['kode' => 'I57', 'nama' => 'THR', 'type' => 'Editable', 'kategori' => 'annual', 'formula' => ['I01', 'I31', 'I25', 'I99']],
		];
		$criteria = ['I25' => ['jumlah' => 25000.0, 'kriteria' => [], 'prorate' => false]];
		$result = CnbProposalGenerator::build($template, [], [], $criteria, ['I01' => 10000000, 'I31' => 1000000, 'I57' => 5]);
		$thr = $this->row($result, 'I57');

		$this->assertSame('formula', $thr['mode']);
		$this->assertTrue($thr['locked']);
		$this->assertSame(['I01', 'I31', 'I25', 'I99'], $thr['formula']);
		$this->assertEquals(11025000, $thr['proposal']);   // typed 5 ignored; I99 not on the sheet counts 0
		$this->assertSame('tahunan', $thr['periode']);
		$this->assertNull($this->row($result, 'I01')['formula']);
	}
}
