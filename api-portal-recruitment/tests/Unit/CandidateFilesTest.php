<?php

namespace Tests\Unit;

use App\Support\CandidateFiles;
use PHPUnit\Framework\TestCase;

class CandidateFilesTest extends TestCase
{
	public function test_names_files_like_ess(): void
	{
		$this->assertMatchesRegularExpression('/^CAND2026100001_\d{16}\.pdf$/', CandidateFiles::name('CAND2026100001', 'pdf'));
		$this->assertMatchesRegularExpression('/^a_b_\d+\.png$/', CandidateFiles::name(' a/b ', 'png'));
		$this->assertSame('dokumen/2026/11', CandidateFiles::folder(CandidateFiles::DOKUMEN, '2026', '11'));
	}

	public function test_tells_moved_paths_from_old_ones(): void
	{
		$this->assertTrue(CandidateFiles::isMoved('cv/2026/11/ACAND1_1.pdf'));
		$this->assertTrue(CandidateFiles::isMoved('offering_ttd/2026/11/CAND1_1.pdf'));
		$this->assertFalse(CandidateFiles::isMoved('2026/10/random.pdf'));
		$this->assertFalse(CandidateFiles::isMoved('payslip/2026/11/random.png'));
		$this->assertFalse(CandidateFiles::isMoved('signed/2026/11/random.pdf'));
		$this->assertFalse(CandidateFiles::isMoved(null));
		$this->assertSame('candidate_process', CandidateFiles::diskOf('slip_gaji/2026/11/x.png', 'offering'));
		$this->assertSame('offering', CandidateFiles::diskOf('payslip/2026/11/x.png', 'offering'));
		// HR files: the new folders, never the old ones (tanda-tangan, offering-letter-ttd, letter, brief, report, <kode>/)
		$this->assertTrue(CandidateFiles::isMoved('tanda_tangan/2026/11/9900000004_1.png'));
		$this->assertTrue(CandidateFiles::isMoved('laporan_mcu/2026/11/CAND1_1.pdf'));
		$this->assertTrue(CandidateFiles::isMoved('hasil_tes/2026/11/CAND1_1.zip'));
		$this->assertFalse(CandidateFiles::isMoved('tanda-tangan/2026/11/x.png'));
		$this->assertFalse(CandidateFiles::isMoved('offering-letter-ttd/2026/11/x.png'));
		$this->assertFalse(CandidateFiles::isMoved('letter/2026/11/x.pdf'));
		$this->assertFalse(CandidateFiles::isMoved('brief/2026/11/x.pdf'));
		$this->assertFalse(CandidateFiles::isMoved('report/2026/11/x.pdf'));
		$this->assertFalse(CandidateFiles::isMoved('CAND2026100001/20261101_hasil.pdf'));
	}
}
