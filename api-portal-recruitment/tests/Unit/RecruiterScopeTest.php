<?php

namespace Tests\Unit;

use App\Support\RecruiterScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Manager or recruiter: the view_all key against a faked api-users-new, fail closed, the rollout modes, and PTK ownership. */
class RecruiterScopeTest extends TestCase
{
	private const ALL = 'hris_web.recruitment.recruitment_process.view_all';
	private const POST_ANY = 'hris_web.recruitment.recruitment_process.post_any';

	protected function setUp(): void
	{
		parent::setUp();
		Cache::flush();
		config(['access.mode' => 'enforce', 'services.users_api.url' => 'https://users.test/api-users-new/public']);
	}

	private function request(?string $nik = '2024090001'): Request
	{
		$request = Request::create('/api/candidates', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer 7|token']);
		if ($nik !== null) $request->attributes->set('nik', $nik);

		return $request;
	}

	private function users(array $keys): void
	{
		Http::fake(['users.test/*' => Http::response(['success' => true, 'data' => ['keys' => $keys, 'tree' => []]])]);
	}

	/** A scope whose PTK lookup is fixed, so no database is needed. */
	private function scopeOwning(array $codes): RecruiterScope
	{
		return new class($codes) extends RecruiterScope {
			public function __construct(private array $codes)
			{
			}

			public function ownPtkCodes(Request $request): array
			{
				return $this->codes;
			}
		};
	}

	public function test_a_holder_of_view_all_sees_everything(): void
	{
		$this->users([self::ALL, 'hris_web.recruitment.recruitment_process.view']);

		$this->assertTrue((new RecruiterScope())->seesAll($this->request(), 'recruitment_process'));
	}

	public function test_view_all_is_per_feature(): void
	{
		$this->users([self::ALL]);

		$this->assertFalse((new RecruiterScope())->seesAll($this->request(), 'recruitment_employee_request'));
	}

	public function test_a_recruiter_with_only_view_is_limited(): void
	{
		$this->users(['hris_web.recruitment.recruitment_process.view']);

		$this->assertFalse((new RecruiterScope())->seesAll($this->request(), 'recruitment_process'));
	}

	public function test_it_fails_closed_when_the_access_service_is_down(): void
	{
		Http::fake(['users.test/*' => Http::response('boom', 500)]);

		$this->assertFalse((new RecruiterScope())->seesAll($this->request(), 'recruitment_process'));
	}

	public function test_a_request_without_a_nik_is_limited(): void
	{
		$this->users([self::ALL]);

		$this->assertFalse((new RecruiterScope())->seesAll($this->request(null), 'recruitment_process'));
	}

	public function test_log_and_off_modes_leave_every_list_as_it_was(): void
	{
		$this->users([]);

		foreach (['log', 'off'] as $mode) {
			config(['access.mode' => $mode]);
			$this->assertTrue((new RecruiterScope())->seesAll($this->request(), 'recruitment_process'), $mode);
		}
	}

	public function test_a_recruiter_owns_only_their_ptks(): void
	{
		$scope = $this->scopeOwning(['PTK1', 'PTK2']);

		$this->assertTrue($scope->ownsPtk($this->request(), 'PTK2'));
		$this->assertFalse($scope->ownsPtk($this->request(), 'PTK9'));
	}

	public function test_a_manager_may_act_as_the_recruiter_of_another_recruiters_ptk(): void
	{
		$this->users([self::POST_ANY]);

		$this->assertTrue((new RecruiterScope())->mayActAsRecruiter($this->request('2024090001'), '2024090002'));
	}

	public function test_a_recruiter_may_not_act_for_another_recruiter(): void
	{
		$this->users(['hris_web.recruitment.recruitment_process.view', self::ALL]);

		$this->assertFalse((new RecruiterScope())->mayActAsRecruiter($this->request('2024090001'), '2024090002'));
	}

	public function test_the_recruiter_and_a_ptk_without_one_are_always_allowed(): void
	{
		Http::fake(['users.test/*' => Http::response('boom', 500)]);
		$scope = new RecruiterScope();

		$this->assertTrue($scope->mayActAsRecruiter($this->request('2024090001'), '2024090001'));
		$this->assertTrue($scope->mayActAsRecruiter($this->request('2024090001'), null));
	}

	public function test_a_record_without_a_ptk_is_nobodys(): void
	{
		$scope = $this->scopeOwning(['PTK1']);

		$this->assertFalse($scope->ownsPtk($this->request(), null));
		$this->assertFalse($scope->ownsPtk($this->request(), ''));
	}
}
