<?php

namespace Tests\Unit;

use App\Support\OfferingLetter;
use PHPUnit\Framework\TestCase;

class OfferingLetterTest extends TestCase
{
	public function test_employment_status_texts(): void
	{
		$this->assertSame('Permanent (3 months probation)', OfferingLetter::employmentStatus('PERMANENT', 'PMN', 3, null));
		$this->assertSame('Permanent', OfferingLetter::employmentStatus('PERMANENT', 'PMN', null, null));
		$this->assertSame('Contract (12 months)', OfferingLetter::employmentStatus('CONTRACT', 'CON', 3, 12));
		$this->assertSame('Magang (3 months)', OfferingLetter::employmentStatus('MAGANG', 'MGG', null, 3));
		$this->assertSame('Advisor', OfferingLetter::employmentStatus('ADVISOR', 'ADV', null, null));
		$this->assertSame('-', OfferingLetter::employmentStatus(null, null, null, null));
	}

	public function test_money_format(): void
	{
		$this->assertSame('Rp. 10.000.000,-', OfferingLetter::money(10000000));
		$this->assertSame('Rp. 0,-', OfferingLetter::money(null));
	}

	public function test_lines_from_a_presented_proposal(): void
	{
		$presented = [
			'proposal' => [
				['kode_komponen_gaji' => 'I31', 'nama' => 'Tunjangan Prestasi', 'jumlah' => 2000000, 'basis' => 'gross', 'periode' => 'bulanan', 'peran' => null],
				['kode_komponen_gaji' => 'I01', 'nama' => 'Basic Salary', 'jumlah' => 10000000, 'basis' => 'gross', 'periode' => 'bulanan', 'peran' => null],
				['kode_komponen_gaji' => 'I02', 'nama' => 'Zero', 'jumlah' => 0, 'basis' => 'gross', 'periode' => 'bulanan', 'peran' => null],
				['kode_komponen_gaji' => 'N10', 'nama' => 'Transport Allowance', 'jumlah' => 1000000, 'basis' => 'nett', 'periode' => 'bulanan', 'peran' => null],
				['kode_komponen_gaji' => 'A01', 'nama' => 'THR', 'jumlah' => 10000000, 'basis' => 'gross', 'periode' => 'tahunan', 'peran' => 'thr'],
				// a typed deduction (loan): not a salary line of the letter
				['kode_komponen_gaji' => 'D01', 'nama' => 'Pinjaman', 'jumlah' => 500000, 'basis' => 'gross', 'periode' => 'bulanan', 'peran' => null, 'potongan' => true],
			],
			'benefits' => [
				['kode_field' => 'medical_rawat_jalan', 'nilai_proposal' => ['jumlah' => 4000000]],
				['kode_field' => 'rawat_inap_tarif_kamar', 'nilai_proposal' => ['jumlah' => 600000]],
				['kode_field' => 'rawat_inap_batas_klaim', 'nilai_proposal' => ['jumlah' => 60000000]],
				['kode_field' => 'hari_cuti', 'nilai_proposal' => ['hari' => 12]],
				['kode_field' => '#MT003', 'nilai_proposal' => ['jumlah' => 300000]],
			],
		];

		$lines = OfferingLetter::lines($presented);

		$this->assertSame([
			['Basic Salary', 'Rp. 10.000.000,- per month (Gross)'],
			['Tunjangan Prestasi', 'Rp. 2.000.000,- per month (Gross)'],
		], $lines['gross']);
		$this->assertSame([['Transport Allowance', 'Rp. 1.000.000,- per month (Nett)']], $lines['nett']);
		$this->assertSame(['Medical (Out Patient)', 'Medical (In Patient)', 'Annual Leave'], array_column($lines['in_kind'], 0));
		$this->assertSame([
			'100% reimbursement & BPJS Kesehatan:',
			'Room rate: Rp. 600.000,- max per day',
			'Cap Rp. 60.000.000,- per year',
		], $lines['in_kind'][1][1]);
		$this->assertStringStartsWith('12 working days', $lines['in_kind'][2][1][0]);
	}

	public function test_lines_without_benefits_leave_in_kind_empty(): void
	{
		$this->assertSame([], OfferingLetter::lines(['proposal' => [], 'benefits' => []])['in_kind']);
	}
}
