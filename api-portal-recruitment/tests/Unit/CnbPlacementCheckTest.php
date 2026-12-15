<?php

namespace Tests\Unit;

use App\Models\TrnCandidateModel;
use App\Support\CnbPlacementCheck;
use App\Support\PayrollRates;
use Tests\TestCase;

/** What HRIS is asked about the placement of a C&B proposal, and which salary templates a company may pick. */
class CnbPlacementCheckTest extends TestCase
{
	private function candidate(array $change = []): TrnCandidateModel
	{
		return (new TrnCandidateModel())->forceFill($change + ['kode_perusahaan' => 'ZZ1', 'kode_lokasi_payroll' => 'L1', 'kode_tingkat_jabatan' => 'C1', 'kode_template_gaji' => 'TA']);
	}

	public function test_the_body_takes_the_picks_and_the_slot_of_the_ptk(): void
	{
		$ptk = ['posisi' => ['kode' => 'J1'], 'department' => ['kode' => 'D1'], 'lokasi_fisik' => ['kode' => 'W1'], 'tipe_karyawan' => ['kode' => 'PMN']];
		$this->assertSame(['kode_perusahaan' => 'ZZ1', 'kode_lokasi_payroll' => 'L1', 'kode_tingkat_jabatan' => 'C1', 'kode_template_gaji' => 'TA', 'tanggal_berlaku' => '2026-12-15',
			'kode_lokasi' => 'W1', 'kode_department' => 'D1', 'kode_posisi' => 'J1', 'kode_tipe_karyawan' => ['PMN', 'PBT']], CnbPlacementCheck::body($this->candidate(), $ptk, '2026-12-15'));
		$this->assertSame(['CON'], CnbPlacementCheck::body($this->candidate(), ['tipe_karyawan' => ['kode' => 'CON']], '2026-12-15')['kode_tipe_karyawan']);
		$this->assertNull(CnbPlacementCheck::body($this->candidate(), [], '2026-12-15')['kode_department']);
	}

	public function test_it_waits_until_everything_is_picked(): void
	{
		$this->assertTrue(CnbPlacementCheck::ready($this->candidate()));
		$this->assertFalse(CnbPlacementCheck::ready($this->candidate(['kode_lokasi_payroll' => null])));
	}

	public function test_a_template_of_another_company_is_never_an_option(): void
	{
		$this->assertTrue(PayrollRates::templateOwnedFor(['kode_perusahaan' => ''], 'ZZ1'));
		$this->assertTrue(PayrollRates::templateOwnedFor(['kode_perusahaan' => 'ZZ1'], 'ZZ1'));
		$this->assertFalse(PayrollRates::templateOwnedFor(['kode_perusahaan' => 'ZZ2'], 'ZZ1'));
		$this->assertTrue(PayrollRates::templateOwnedFor(['kode_perusahaan' => 'ZZ2'], null));
	}
}
