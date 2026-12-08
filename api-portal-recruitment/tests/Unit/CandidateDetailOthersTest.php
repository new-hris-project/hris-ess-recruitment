<?php

namespace Tests\Unit;

use App\Http\Requests\CandidateDetailRequest;
use Tests\TestCase;

/** A master code and its "Others" text are one value: filling one clears the other. */
class CandidateDetailOthersTest extends TestCase
{
	private function prepared(array $body): array
	{
		$request = CandidateDetailRequest::create('/', 'PUT', $body);
		$method = new \ReflectionMethod($request, 'prepareForValidation');
		$method->invoke($request);

		return $request->all();
	}

	public function test_typed_text_clears_the_code(): void
	{
		$data = $this->prepared(['institusi_pendidikan_lainnya' => '  Universitas Tanri Abeng ']);

		$this->assertSame('Universitas Tanri Abeng', $data['institusi_pendidikan_lainnya']);
		$this->assertArrayHasKey('kode_institusi_pendidikan', $data);
		$this->assertNull($data['kode_institusi_pendidikan']);
	}

	public function test_a_code_clears_the_text(): void
	{
		$data = $this->prepared(['kode_jurusan_pendidikan' => 'E001', 'jurusan_pendidikan_lainnya' => 'Teknik Kelautan']);

		$this->assertSame('E001', $data['kode_jurusan_pendidikan']);
		$this->assertNull($data['jurusan_pendidikan_lainnya']);
	}

	public function test_empty_text_is_null_and_leaves_the_code_alone(): void
	{
		$data = $this->prepared(['tempat_lahir_lainnya' => '  ']);

		$this->assertNull($data['tempat_lahir_lainnya']);
		$this->assertArrayNotHasKey('tempat_lahir', $data);
	}

	public function test_untouched_pairs_are_not_sent(): void
	{
		$data = $this->prepared(['fakultas' => 'Teknik']);

		$this->assertSame(['fakultas' => 'Teknik'], $data);
	}
}
