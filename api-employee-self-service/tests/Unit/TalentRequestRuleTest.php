<?php

namespace Tests\Unit;

use App\Support\TalentRequestRule;
use App\Services\TalentRequestApproverPicker;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The PTK Rule of HRIS decides how many people approve a PTK (17-12-2026: before, an empty table was read and every company had the defaults). */
class TalentRequestRuleTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		TalentRequestApproverPicker::$ranks = ['STF' => 'C'];
		TalentRequestRule::forget();
	}

	protected function tearDown(): void
	{
		TalentRequestApproverPicker::$ranks = null;
		TalentRequestRule::forget();
		parent::tearDown();
	}

	private function hris(array $rows): void
	{
		Http::fake(['*masters-bundle*' => Http::response(['data' => ['ptk-rules' => $rows]])]);
	}

	private static function row(string $code, array $attributes, bool $active = true): array
	{
		return ['code' => $code, 'name' => null, 'active' => $active, 'attributes' => $attributes];
	}

	public function test_the_numbers_of_hris_are_used(): void
	{
		$this->hris([self::row('J05', ['approvers_needed' => '3', 'levels_above_requester' => 1, 'lowest_requester_group' => 'D', 'lowest_approver_group' => 'H'])]);
		$this->assertSame([3, 'D', 'H'], TalentRequestRule::forCompany('J05'));
		Http::assertSent(fn ($r) => str_contains($r->url(), 'codes=J05') && str_contains($r->url(), 'names=ptk-rules'));
	}

	public function test_a_group_counts_by_its_letter_and_an_unknown_one_is_the_default(): void
	{
		foreach (['STF' => 'C', 'Group G' => 'G', 'MGR' => 'E', '' => 'E'] as $group => $letter) {
			Http::swap(new \Illuminate\Http\Client\Factory());
			$this->hris([self::row('B01', ['approvers_needed' => '1', 'lowest_requester_group' => $group, 'lowest_approver_group' => $group])]);
			TalentRequestRule::forget();
			// an unknown approver group is G, the default
			$this->assertSame([1, $letter, in_array($group, ['MGR', ''], true) ? 'G' : $letter], TalentRequestRule::forCompany('B01'), (string) $group);
		}
	}

	public function test_no_rule_an_inactive_rule_or_a_bad_number_gives_the_defaults(): void
	{
		$this->hris([self::row('X1', ['approvers_needed' => '1', 'lowest_requester_group' => 'D'], false),
			self::row('X2', ['approvers_needed' => '0', 'lowest_requester_group' => 'D'])]);
		$this->assertSame([2, 'E', 'G'], TalentRequestRule::forCompany('X1'));
		$this->assertSame([2, 'D', 'G'], TalentRequestRule::forCompany('X2'));
		$this->assertSame([2, 'E', 'G'], TalentRequestRule::forCompany('X3'));
		$this->assertSame([2, 'E', 'G'], TalentRequestRule::forCompany(null));
	}

	public function test_hris_not_reachable_is_an_error_not_a_guess(): void
	{
		Http::fake(['*' => Http::response([], 500)]);
		$this->expectException(\RuntimeException::class);
		TalentRequestRule::forCompany('J05');
	}
}
