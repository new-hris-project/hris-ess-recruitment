<?php

namespace Tests\Unit;

use App\Support\TalentRequest;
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

	public function test_a_screen_without_hris_shows_no_names(): void
	{
		Http::fake(['*masters-bundle*' => Http::response('down', 500)]);
		$this->assertSame([], TalentRequestVerifier::forScreen());
	}

	/** Columns => the PTK status of the portal (the CASE of TalentRequest::statusSql on one row, without tables). */
	public function test_the_status_between_the_approvers_and_od(): void
	{
		$sql = (new \ReflectionMethod(TalentRequest::class, 'statusSql'))->invoke(null);
		$this->assertLessThan(strpos($sql, "'waiting_od'"), strpos($sql, "'waiting_verification'"));
		$this->assertLessThan(strpos($sql, "'waiting_verification'"), strpos($sql, "'waiting_approval'"));
		$this->assertLessThan(strpos($sql, "THEN 'rejected'"), strpos($sql, "THEN 'rejected_verification'"));
		foreach (['waiting_verification', 'rejected_verification'] as $status) $this->assertContains($status, TalentRequest::STATUSES);
		$this->assertContains('rejected_verification', TalentRequest::FINISHED);
	}
}
