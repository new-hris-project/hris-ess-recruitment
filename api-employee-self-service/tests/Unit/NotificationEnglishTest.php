<?php

namespace Tests\Unit;

use App\Support\NotificationEnglish as En;
use Tests\TestCase;

/** GET /notification: the Indonesian inbox texts read in English when the app runs in English (19-12-2026). */
class NotificationEnglishTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		app()->setLocale('en');
	}

	public function test_titles(): void
	{
		foreach ([
			'Pengajuan Cuti' => 'Leave Request', 'Permintaan Pembatalan Medical' => 'Medical Claim Cancellation Request',
			'Pembatalan Izin' => 'Permission Canceled', 'Cuti Disetujui Atasan' => 'Leave Approved by Superior',
			'Kehadiran Ditolak' => 'Attendance Rejected', 'Cuti Pembatalan Ditolak' => 'Leave Cancellation Rejected',
			'Approval Cuti Potong Gaji' => 'Unpaid Leave Approval', 'Check-in tercatat' => 'Check-in recorded',
			'Cuti bersama besok' => 'Cuti bersama besok', 'PTK approved' => 'PTK approved',
		] as $id => $en) $this->assertSame($en, En::title($id));
	}

	public function test_subtitles(): void
	{
		foreach ([
			'BUDI SANTOSO mengajukan cuti 5 Des 2026, perlu approval' => 'BUDI SANTOSO requested leave 5 Dec 2026, your approval is needed',
			'BUDI meminta pembatalan cuti 2 hari, 5 Agu 2026 - 6 Agu 2026, perlu approval' => 'BUDI asked to cancel leave 2 days, 5 Aug 2026 - 6 Aug 2026, your approval is needed',
			'Pengajuan cuti 5 Mei 2026 disetujui oleh EKO, menunggu approval potong gaji' => 'Your leave request 5 May 2026 was approved by EKO, waiting for unpaid leave approval',
			'Pengajuan medical disetujui oleh OM, dibayar Rp 100.000 dari Rp 150.000' => 'Your medical claim request was approved by OM, paid Rp 100.000 of Rp 150.000',
			'Pengajuan cuti 5 Okt 2026 tetap berlaku, pembatalan ditolak oleh EKO' => 'Your leave request 5 Oct 2026 stays valid, the cancellation was rejected by EKO',
			'Absen masuk Anda tercatat pukul 08:01' => 'Your check-in was recorded at 08:01',
			'Kantor libur besok' => 'Kantor libur besok',
		] as $id => $en) $this->assertSame($en, En::subtitle($id));
		$this->assertSame('Reason: sakit', En::description('Alasan: sakit'));
		$this->assertNull(En::description(null));
	}

	public function test_an_indonesian_app_keeps_the_text(): void
	{
		app()->setLocale('id');
		$this->assertSame('Pengajuan Cuti', En::title('Pengajuan Cuti'));
		$this->assertSame('Alasan: sakit', En::description('Alasan: sakit'));
	}
}
