<?php

namespace Tests\Unit;

use App\Support\SalaryCriteria;
use PHPUnit\Framework\TestCase;

/** The pure part of SalaryCriteria: Salary by Criteria matched for a new employee as api-hris upah_by_kriteria does. */
class SalaryCriteriaTest extends TestCase
{
	/** Province of a location: OF01-01 Corporate Office is in DKI, SS37 in Riau. */
	private function province(): callable
	{
		return fn(string $kode): ?string => ['OF01-01' => 'DKI', 'SS37' => 'RIAU'][$kode] ?? null;
	}

	private function i17(): array
	{
		return [
			'id' => 56, 'kode' => 'I17', 'type' => 'after', 'prorate' => false,
			'tabel_referensi' => 'trn_poh!=mst_lokasi;mst_tingkat_jabatan;mst_lokasi_grup;mst_tipe_lokasi',
			'input_referensi' => 'kode_provinsi!=kode_lokasi_fisik;kode_tingkat_jabatan;kode_lokasi_grup;kode_tipe_lokasi',
		];
	}

	private function candidate(array $extra = []): array
	{
		return ['kode_provinsi' => 'KALBAR', 'kode_lokasi_fisik' => 'OF01-01', 'kode_tingkat_jabatan' => 'C1',
			'kode_lokasi_grup' => 'CORP', 'kode_tipe_lokasi' => 'OFC', 'kode_tipe_karyawan' => 'CON', ...$extra];
	}

	public function test_a_condition_is_checked_and_left_out_of_the_nilai(): void
	{
		// CAND2026110120: point of hire KALBAR, works at the Corporate Office (DKI) -> Subsidi Tempat Tinggal C1;CORP;OFC
		$plan = SalaryCriteria::plan($this->i17(), $this->candidate(), $this->province());

		$this->assertSame(['kode_tingkat_jabatan', 'kode_lokasi_grup', 'kode_tipe_lokasi'], $plan['parts']);
		$this->assertSame(0, $plan['candidates']['C1;CORP;OFC']);
		$this->assertSame(3, $plan['candidates']['(NULL);(NULL);(NULL)']);

		$details = [
			['id_kriteria_gaji' => 56, 'nilai' => 'C1;CORP;OFC', 'upah' => 20000000.0],
			['id_kriteria_gaji' => 56, 'nilai' => 'C1;KALBAR;OFC', 'upah' => 20000000.0],
			['id_kriteria_gaji' => 56, 'nilai' => 'C1;RIAU;OFC', 'upah' => 15000000.0],
		];
		$out = SalaryCriteria::pick([56 => [...$plan, 'header' => $this->i17()]], $details);
		$this->assertEquals(20000000, $out['I17']['jumlah']);
		$this->assertSame([['input' => 'kode_tingkat_jabatan', 'nilai' => 'C1'], ['input' => 'kode_lokasi_grup', 'nilai' => 'CORP'],
			['input' => 'kode_tipe_lokasi', 'nilai' => 'OFC']], $out['I17']['kriteria']);
	}

	public function test_a_condition_that_fails_or_cannot_be_checked_skips_the_header(): void
	{
		// point of hire in the same province as the location
		$this->assertNull(SalaryCriteria::plan($this->i17(), $this->candidate(['kode_provinsi' => 'DKI']), $this->province()));
		// no point of hire, or a location without a province
		$this->assertNull(SalaryCriteria::plan($this->i17(), $this->candidate(['kode_provinsi' => null]), $this->province()));
		$this->assertNull(SalaryCriteria::plan($this->i17(), $this->candidate(['kode_lokasi_fisik' => 'XX']), $this->province()));
	}

	public function test_conditions_join_with_and_or(): void
	{
		$a = ['kode_provinsi' => 'KALBAR', 'kode_lokasi_fisik' => 'OF01-01', 'kode_tipe_karyawan' => 'CON'];
		$p = $this->province();

		$this->assertTrue(SalaryCriteria::conditionMet('kode_provinsi!=kode_lokasi_fisik', $a, $p));
		$this->assertFalse(SalaryCriteria::conditionMet('kode_provinsi=kode_lokasi_fisik', $a, $p));
		$this->assertFalse(SalaryCriteria::conditionMet('kode_provinsi!=kode_lokasi_fisik&&kode_tipe_karyawan=kode_provinsi', $a, $p));
		$this->assertTrue(SalaryCriteria::conditionMet('kode_provinsi=kode_lokasi_fisik||kode_tipe_karyawan!=kode_provinsi', $a, $p));
		$this->assertFalse(SalaryCriteria::conditionMet('kode_provinsi!', $a, $p));  // not valid
	}

	public function test_the_most_specific_match_wins_and_a_missing_value_can_only_be_null(): void
	{
		$header = ['id' => 1, 'kode' => 'I25', 'type' => 'after', 'prorate' => true,
			'tabel_referensi' => 'mst_posisi;mst_tingkat_jabatan', 'input_referensi' => 'kode_posisi;kode_tingkat_jabatan'];
		$plan = SalaryCriteria::plan($header, ['kode_tingkat_jabatan' => 'C1'], $this->province());
		$this->assertSame(['(NULL);C1' => 1, '(NULL);(NULL)' => 2], $plan['candidates']); // no position: (NULL) only

		$details = [
			['id_kriteria_gaji' => 1, 'nilai' => '(NULL);(NULL)', 'upah' => 10000.0],
			['id_kriteria_gaji' => 1, 'nilai' => '(null);c1', 'upah' => 25000.0],  // letter case ignored
		];
		$out = SalaryCriteria::pick([1 => [...$plan, 'header' => $header]], $details);
		$this->assertEquals(25000, $out['I25']['jumlah']);
		$this->assertTrue($out['I25']['prorate']);
		$this->assertSame([['input' => 'kode_tingkat_jabatan', 'nilai' => 'c1']], $out['I25']['kriteria']);
	}

	public function test_what_needs_a_before_or_a_family_does_not_apply_to_a_candidate(): void
	{
		$p = $this->province();
		// I13 Biaya Hidup: moved location (before != after)
		$this->assertNull(SalaryCriteria::plan(['tabel_referensi' => 'trn_poh!=mst_lokasi&&mst_lokasi!=mst_lokasi;mst_lokasi_grup',
			'input_referensi' => 'kode_provinsi!=kode_lokasi_fisik&&kode_lokasi_fisik_before!=kode_lokasi_fisik_after;kode_lokasi_grup'], $this->candidate(), $p));
		// I03 Tunjangan Acting: header of type before
		$acting = ['type' => 'before', 'tabel_referensi' => 'mst_tipe_karyawan', 'input_referensi' => 'kode_tipe_karyawan_after'];
		$this->assertNull(SalaryCriteria::plan($acting, $this->candidate(), $p));
		// ... unless the candidate is acting: then every header reads after, and _after keys read the candidate
		$plan = SalaryCriteria::plan($acting, $this->candidate(['kode_tipe_karyawan' => 'ACT']), $p);
		$this->assertSame(['ACT' => 0, '(NULL)' => 1], $plan['candidates']);
		// Bantuan Perjalanan Cuti counts the family of an NIK
		$this->assertNull(SalaryCriteria::plan(['tabel_referensi' => 'x;y', 'input_referensi' => 'kode_tingkat_jabatan;jumlah_penerima_bpc'], $this->candidate(), $p));
		// tabel and input of a different length
		$this->assertNull(SalaryCriteria::plan(['tabel_referensi' => 'x', 'input_referensi' => 'a;b'], $this->candidate(), $p));
	}
}
