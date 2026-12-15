<?php

namespace Tests\Unit;

use App\Support\DocumentData;
use PHPUnit\Framework\TestCase;

class DocumentDataCorrectionTest extends TestCase
{
	public function test_only_the_fields_that_changed_are_named(): void
	{
		$before = ['nik' => '3171011005990001', 'nama' => 'A', 'alamat' => null];

		$this->assertSame(['nik'], DocumentData::changed('KTP', $before, [...$before, 'nik' => '3171011005990002']));
		$this->assertSame([], DocumentData::changed('KTP', $before, ['nik' => '3171011005990001', 'nama' => 'A', 'alamat' => '']));
		$this->assertSame(['no_kk'], DocumentData::changed('KK', null, ['no_kk' => '3171011005990001']));
	}

	public function test_only_the_ktp_and_the_family_card_are_correctable(): void
	{
		$this->assertSame(['KTP', 'KK'], DocumentData::CORRECTABLE);
	}
}
