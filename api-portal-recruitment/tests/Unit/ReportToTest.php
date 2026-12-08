<?php

namespace Tests\Unit;

use App\Support\ReportTo;
use PHPUnit\Framework\TestCase;

class ReportToTest extends TestCase
{
	public function test_stops_at_the_first_superior_with_group_e_or_higher(): void
	{
		$chain = [
			['id' => 68, 'grup' => 'E', 'nama' => 'General Audit Manager'],
			['id' => 15, 'grup' => 'G', 'nama' => 'Internal Audit Head'],
		];

		$this->assertSame(68, ReportTo::firstAtOrAbove($chain)['id']);
	}

	public function test_passes_over_lower_groups_and_slots_without_a_group(): void
	{
		$chain = [
			['id' => 3, 'grup' => 'C', 'nama' => 'Supervisor'],
			['id' => 4, 'grup' => null, 'nama' => 'Vacant box'],
			['id' => 5, 'grup' => 'D', 'nama' => 'Assistant Manager'],
			['id' => 6, 'grup' => 'f', 'nama' => 'Head'],
		];

		$this->assertSame(6, ReportTo::firstAtOrAbove($chain)['id']);
	}

	public function test_none_at_or_above_e_gives_null(): void
	{
		$this->assertNull(ReportTo::firstAtOrAbove([['id' => 1, 'grup' => 'D', 'nama' => 'x']]));
		$this->assertNull(ReportTo::firstAtOrAbove([]));
	}
}
