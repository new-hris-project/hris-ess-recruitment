<?php

namespace Tests\Feature;

use App\Models\TrnMedicalModel;
use App\Services\NotificationService;
use App\Services\TransactionNotificationService;
use Mockery;
use Tests\TestCase;

/** The employee is told when HRIS Medical Process approved, rejected or revised the claim (17-12-2026). Nothing is sent or saved. */
class MedicalDecidedNotificationTest extends TestCase
{
	private array $sent = [];

	private function decided(string $event, array $claim): array
	{
		$push = Mockery::mock(NotificationService::class);
		$push->shouldReceive('send')->andReturnUsing(function (array $content, array $targets, $by = null) { $this->sent[] = [$content, $targets, $by]; });
		$trn = new TrnMedicalModel();
		$trn->forceFill($claim + ['id' => '2026/12/RJ/T', 'nik' => 'OWNER-T', 'tgl_dokumen' => '2026-12-14', 'klaim_total' => 500000]);
		(new TransactionNotificationService($push))->medicalDecided($trn, $event, 'HR-T');

		return $this->sent[0];
	}

	public function test_an_approved_claim_says_what_is_paid(): void
	{
		[$content, $targets, $by] = $this->decided('approved', ['klaim_total_penyesuaian' => 400000]);
		$this->assertSame('Medical Disetujui', $content['title']);
		$this->assertSame('Pengajuan medical 14 Des 2026 disetujui, dibayar Rp 400.000 dari Rp 500.000', $content['subtitle']);
		$this->assertSame(['type' => 'medical', 'id' => '2026/12/RJ/T'], $content['payload']);
		$this->assertSame([[['nik' => ['OWNER-T']]], 'HR-T'], [$targets, $by]);
	}

	public function test_a_rejected_claim_gives_the_reason(): void
	{
		[$content] = $this->decided('rejected', ['rejected_hrd_reason' => 'Kwitansi tidak terbaca']);
		$this->assertSame(['Medical Ditolak', 'Pengajuan medical 14 Des 2026 ditolak', 'Alasan: Kwitansi tidak terbaca'], [$content['title'], $content['subtitle'], $content['description']]);
	}

	public function test_a_revised_claim_gives_the_new_total(): void
	{
		[$content] = $this->decided('revised', ['klaim_total' => 250000, 'klaim_total_penyesuaian' => 250000]);
		$this->assertSame(['Medical Dikoreksi', 'Pengajuan medical 14 Des 2026 dikoreksi, total menjadi Rp 250.000'], [$content['title'], $content['subtitle']]);
	}
}
