<?php

namespace Tests\Unit;

use App\Support\HrisPreview;
use PHPUnit\Framework\TestCase;

/** Confirmation Data: HRIS's stage errors per section, as the panel shows them. */
class HrisPreviewTest extends TestCase
{
	public function test_profile_errors_are_one_list_on_row_0(): void
	{
		$this->assertSame([['row' => 0, 'messages' => ['nama is required']]], HrisPreview::sectionErrors('employee_profile', ['nama is required']));
	}

	public function test_row_errors_keep_their_row(): void
	{
		$this->assertSame(
			[['row' => 1, 'messages' => ['tanggal_lahir is not valid']], ['row' => 3, 'messages' => ['jekel is required', 'relasi is required']]],
			HrisPreview::sectionErrors('family', [1 => ['tanggal_lahir is not valid'], 3 => ['jekel is required', 'relasi is required']]),
		);
		// a list of rows starting at 0 is a list of arrays, still per row
		$this->assertSame([['row' => 0, 'messages' => ['kontak is required']]], HrisPreview::sectionErrors('contact_information', [['kontak is required']]));
	}

	public function test_nothing_or_a_plain_message(): void
	{
		$this->assertSame([], HrisPreview::sectionErrors('address', null));
		$this->assertSame([['row' => null, 'messages' => ['Address must be inputted']]], HrisPreview::sectionErrors('address', 'Address must be inputted'));
		$this->assertSame([['row' => null, 'messages' => ['one', 'two']]], HrisPreview::sectionErrors('poh', ['one', 'two']));
	}
}
