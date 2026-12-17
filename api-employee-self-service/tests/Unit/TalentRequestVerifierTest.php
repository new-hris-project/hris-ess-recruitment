<?php

namespace Tests\Unit;

use App\Models\TrnTalentRequestModel;
use App\Support\TalentRequestVerifier;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Who verifies a PTK of a location: PTK Verification of HRIS (17-12-2026). */
class TalentRequestVerifierTest extends TestCase
{
	private static function row(string $location, string $nik, bool $active = true): array
	{
		return ['code' => "$location|$nik", 'name' => null, 'active' => $active, 'attributes' => ['kode_lokasi' => $location, 'nik' => $nik]];
	}

	private function hris(array $rows): void
	{
		Http::fake(['*masters-bundle*' => Http::response(['data' => ['ptk-verifiers' => $rows]])]);
	}

	public function test_only_active_rows_of_the_location_count(): void
	{
		$this->hris([self::row('OF01-01', '1'), self::row('OF01-01', '2'), self::row('OF01-01', '3', false), self::row('OF02-01', '4', false)]);
		$this->assertSame(['1', '2'], TalentRequestVerifier::of('OF01-01'));
		$this->assertSame([], TalentRequestVerifier::of('OF02-01'));
		$this->assertSame([], TalentRequestVerifier::of('OF03-01'));
		$this->assertSame([], TalentRequestVerifier::of(null));
		Http::assertSent(fn ($r) => str_contains($r->url(), 'names=ptk-verifiers'));
	}

	public function test_a_listed_location_needs_it_unless_the_requester_verifies(): void
	{
		$this->hris([self::row('OF01-01', '1')]);
		$this->assertTrue(TalentRequestVerifier::needed('OF01-01', '9'));
		$this->assertFalse(TalentRequestVerifier::needed('OF01-01', '1'));
		$this->assertFalse(TalentRequestVerifier::needed('OF03-01', '9'));
	}

	public function test_hris_not_reachable_is_an_error_and_not_no_verification(): void
	{
		Http::fake(['*masters-bundle*' => Http::response('down', 500)]);
		$this->expectException(\RuntimeException::class);
		TalentRequestVerifier::needed('OF01-01', '9');
	}

	/** A PTK of the model: [approvals done, verified_required, verified_status, canceled] => state. */
	public function test_the_ptk_is_pending_until_it_is_verified(): void
	{
		foreach ([
			[0, true, null, false, 'pending', 'not_yet', false],
			[1, true, null, false, 'pending', 'waiting', true],
			[1, true, 'verified', false, 'approved', 'verified', false],
			[1, true, 'rejected', true, 'canceled', 'rejected', false],
			[0, true, null, true, 'canceled', null, false],
			[1, false, null, false, 'approved', null, false],
		] as [$approved, $required, $status, $canceled, $state, $shown, $waits]) {
			$ptk = new TrnTalentRequestModel();
			$ptk->forceFill(['kode' => 'PTK-1', 'jumlah_approver' => 1, 'verified_required' => $required, 'verified_status' => $status, 'canceled_at' => $canceled ? '2026-12-17 10:00:00' : null]);
			$ptk->setRelation('approvers', collect([(object) ['nik' => 'A', 'approved_at' => $approved ? '2026-12-17 09:00:00' : null]]));
			$ptk->setRelation('verified_by_biodata', null);
			$this->assertSame([$state, $shown, $waits], [$ptk->state, $ptk->verification()['status'] ?? null, $ptk->waitsForVerification()]);
		}
	}

	/** Nobody in the structure could approve it (jumlah_approver 0, 17-12-2026): approved when made, the verification still runs. */
	public function test_a_ptk_without_an_approver_is_approved_at_once(): void
	{
		foreach ([[false, null, 'approved', false], [true, null, 'pending', true], [true, 'verified', 'approved', false]] as [$required, $status, $state, $waits]) {
			$ptk = new TrnTalentRequestModel();
			$ptk->forceFill(['kode' => 'PTK-1', 'jumlah_approver' => 0, 'verified_required' => $required, 'verified_status' => $status]);
			$ptk->setRelation('approvers', collect());
			$ptk->setRelation('verified_by_biodata', null);
			$this->assertSame(0, $ptk->requiredApprovals());
			$this->assertTrue($ptk->autoApproved());
			$this->assertSame($state, $ptk->state);
			$this->assertSame($waits, $ptk->waitsForVerification());
		}
	}
}
