<?php

namespace Tests\Unit;

use App\Support\CnbBenefitDefaults;
use PHPUnit\Framework\TestCase;

/** The medical formula of the benefit defaults: numbers, + - * /, brackets and {gaji_pokok}, never eval'd. */
class CnbBenefitDefaultsTest extends TestCase
{
	public function test_a_plain_amount_and_a_basic_salary_formula(): void
	{
		$this->assertSame(4000000.0, CnbBenefitDefaults::formula('4000000', null));
		$this->assertSame(24000000.0, CnbBenefitDefaults::formula('2 * {gaji_pokok}', 12000000));
		$this->assertSame(2025.0, CnbBenefitDefaults::formula('2 * {gaji_pokok} + (100 - 50) / 2', 1000));
	}

	public function test_a_formula_that_cannot_be_worked_out_is_null(): void
	{
		$this->assertNull(CnbBenefitDefaults::formula('2 * {gaji_pokok}', null)); // no basic salary typed yet
		$this->assertNull(CnbBenefitDefaults::formula('system(1)', null));        // anything but numbers and operators
		$this->assertNull(CnbBenefitDefaults::formula('10 / 0', null));
		$this->assertNull(CnbBenefitDefaults::formula('(1 + 2', null));
	}
}
