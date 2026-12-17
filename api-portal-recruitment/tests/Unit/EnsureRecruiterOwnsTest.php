<?php

namespace Tests\Unit;

use App\Http\Middleware\CheckAccess;
use App\Http\Middleware\EnsureRecruiterOwns;
use App\Models\TrnAppliedCandidateModel;
use App\Models\TrnCandidateModel;
use App\Models\TrnMcuModel;
use App\Models\TrnTalentPoolModel;
use App\Support\RecruiterScope;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** The per-record guard: own PTK passes, another recruiter's is 403, view_all lifts it, routes with their own access key are left alone. */
class EnsureRecruiterOwnsTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		Cache::flush();
		config(['access.mode' => 'enforce', 'services.users_api.url' => 'https://users.test/api-users-new/public']);
	}

	/** The caller holds $keys and is the recruiter of PTK1 only. */
	private function guard(string $uri, array $parameters, array $keys = [], array $middleware = [], array $query = [], string $method = 'GET'): Response
	{
		// the key list is cached per NIK: without this, a second call in one test would reuse the first call's keys
		Cache::flush();
		// Http::fake adds a stub each call and the first match wins: start from a clean factory so these keys are the ones answered
		Http::swap(new HttpFactory());
		Http::fake(['users.test/*' => Http::response(['success' => true, 'data' => ['keys' => $keys, 'tree' => []]])]);

		$request = Request::create('/' . $uri, $method, $query, [], [], ['HTTP_AUTHORIZATION' => 'Bearer 7|token']);
		$request->attributes->set('nik', '2024090001');
		$route = new Route($method, $uri, fn() => 'ok');
		if ($middleware) $route->middleware($middleware);
		$route->bind($request);
		foreach ($parameters as $name => $value) $route->setParameter($name, $value);
		$request->setRouteResolver(fn() => $route);

		$scope = new class extends RecruiterScope {
			public function ownPtkCodes(Request $request): array
			{
				return ['PTK1'];
			}

			public function filedPtk(Request $request, ?string $kodeTalentRequest): bool
			{
				return $kodeTalentRequest === 'PTK3';
			}
		};

		return (new EnsureRecruiterOwns($scope))->handle($request, fn() => response('passed'));
	}

	private function candidate(?string $ptk): TrnCandidateModel
	{
		return (new TrnCandidateModel())->setAttribute('kode_talent_request', $ptk);
	}

	public function test_a_recruiter_opens_a_candidate_of_their_own_ptk(): void
	{
		$this->assertSame('passed', $this->guard('candidates/{candidate}', ['candidate' => $this->candidate('PTK1')])->getContent());
	}

	public function test_a_recruiter_is_refused_a_candidate_of_another_ptk(): void
	{
		$response = $this->guard('candidates/{candidate}', ['candidate' => $this->candidate('PTK2')]);

		$this->assertSame(403, $response->getStatusCode());
		$this->assertFalse(json_decode($response->getContent(), true)['success']);
	}

	public function test_a_candidate_without_a_ptk_is_refused_to_a_recruiter(): void
	{
		$this->assertSame(403, $this->guard('candidates/{candidate}', ['candidate' => $this->candidate(null)])->getStatusCode());
	}

	public function test_view_all_of_the_process_lifts_the_limit(): void
	{
		$response = $this->guard('candidates/{candidate}', ['candidate' => $this->candidate('PTK2')], ['hris_web.recruitment.recruitment_process.view_all']);

		$this->assertSame('passed', $response->getContent());
	}

	public function test_view_all_of_another_feature_does_not_lift_it(): void
	{
		$response = $this->guard('candidates/{candidate}', ['candidate' => $this->candidate('PTK2')], ['hris_web.recruitment.recruitment_job_vacancy.view_all']);

		$this->assertSame(403, $response->getStatusCode());
	}

	public function test_a_child_record_goes_by_the_ptk_of_its_candidate(): void
	{
		$own = (new TrnMcuModel())->setRelation('candidate', $this->candidate('PTK1'));
		$other = (new TrnMcuModel())->setRelation('candidate', $this->candidate('PTK2'));

		$this->assertSame('passed', $this->guard('mcus/{mcu}', ['mcu' => $own])->getContent());
		$this->assertSame(403, $this->guard('mcus/{mcu}', ['mcu' => $other])->getStatusCode());
	}

	public function test_an_applicant_goes_by_its_own_ptk(): void
	{
		$own = (new TrnAppliedCandidateModel())->setAttribute('kode_talent_request', 'PTK1');
		$other = (new TrnAppliedCandidateModel())->setAttribute('kode_talent_request', 'PTK2');

		$this->assertSame('passed', $this->guard('applied-candidates/{appliedCandidate}', ['appliedCandidate' => $own])->getContent());
		$this->assertSame(403, $this->guard('applied-candidates/{appliedCandidate}', ['appliedCandidate' => $other])->getStatusCode());
	}

	public function test_a_talent_pool_row_is_open_to_every_recruiter(): void
	{
		$pool = new TrnTalentPoolModel();

		$this->assertSame('passed', $this->guard('talent-pools/{talentPool}', ['talentPool' => $pool])->getContent());
	}

	public function test_a_talent_request_code_in_the_url_is_the_ptk_itself(): void
	{
		$this->assertSame('passed', $this->guard('talent-requests/{kode}', ['kode' => 'PTK1'])->getContent());
		$this->assertSame(403, $this->guard('talent-requests/{kode}', ['kode' => 'PTK2'])->getStatusCode());
		$this->assertSame('passed', $this->guard('talent-requests/{kode}', ['kode' => 'PTK2'], ['hris_web.recruitment.recruitment_employee_request.view_all'])->getContent());
	}

	public function test_a_ptk_the_caller_filed_can_only_be_read(): void
	{
		$this->assertSame('passed', $this->guard('talent-requests/{kode}', ['kode' => 'PTK3'])->getContent());
		$this->assertSame(403, $this->guard('talent-requests/{kode}/cancel', ['kode' => 'PTK3'], [], [], [], 'PATCH')->getStatusCode());
	}

	public function test_a_ptk_code_in_the_body_is_the_ptk_itself(): void
	{
		$this->assertSame('passed', $this->guard('applied-candidates', [], [], [], ['kode_talent_request' => 'PTK1'])->getContent());
		$this->assertSame(403, $this->guard('applied-candidates', [], [], [], ['kode_talent_request' => 'PTK2'])->getStatusCode());
		$this->assertSame('passed', $this->guard('applied-candidates', [], ['hris_web.recruitment.recruitment_employee_request.view_all'], [], ['kode_talent_request' => 'PTK2'])->getContent());
		$this->assertSame('passed', $this->guard('applied-candidates', [], [], [], ['kode_talent_request' => ''])->getContent());
	}

	public function test_a_kode_that_is_not_a_ptk_is_left_alone(): void
	{
		$this->assertSame('passed', $this->guard('surat-perusahaan/{kode}', ['kode' => 'ANYTHING'])->getContent());
	}

	public function test_a_route_with_its_own_access_key_is_left_alone(): void
	{
		$response = $this->guard('candidates/{candidate}/cnb-proposals', ['candidate' => $this->candidate('PTK2')], [], ['access:hris_web.recruitment.recruitment_cnb_proposal.view']);

		$this->assertSame('passed', $response->getContent());
	}

	public function test_the_resolved_class_form_of_the_access_key_is_recognised_too(): void
	{
		$response = $this->guard('candidates/{candidate}/cnb-proposals', ['candidate' => $this->candidate('PTK2')], [], [CheckAccess::class . ':hris_web.recruitment.recruitment_cnb_proposal.view']);

		$this->assertSame('passed', $response->getContent());
	}

	public function test_a_route_without_a_record_passes(): void
	{
		$this->assertSame('passed', $this->guard('candidates', [])->getContent());
	}

	public function test_it_fails_closed_when_the_access_service_is_down(): void
	{
		Http::fake(['users.test/*' => Http::response('boom', 500)]);
		$request = Request::create('/candidates/X', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer 7|token']);
		$request->attributes->set('nik', '2024090001');
		$route = new Route('GET', 'candidates/{candidate}', fn() => 'ok');
		$route->bind($request);
		$route->setParameter('candidate', $this->candidate('PTK2'));
		$request->setRouteResolver(fn() => $route);
		$scope = new class extends RecruiterScope {
			public function ownPtkCodes(Request $request): array
			{
				return ['PTK1'];
			}
		};

		$this->assertSame(403, (new EnsureRecruiterOwns($scope))->handle($request, fn() => response('passed'))->getStatusCode());
	}

	/** 2026-12-15: an editor of the personal data corrects the typed KTP / KK data, but does not review or upload the documents. */
	public function test_a_personal_data_editor_corrects_document_data_only(): void
	{
		$record = ['documentAdministration' => (new \App\Models\TrnDocumentAdministrationModel())->setRelation('candidate', $this->candidate('PTK2'))];
		$uri = 'document-administrations/{documentAdministration}/documents/{item}/';
		$keys = ['hris_web.recruitment.recruitment_candidate_personal_data_center.edit'];

		$this->assertSame(200, $this->guard($uri . 'data', $record, $keys, [], [], 'PUT')->getStatusCode());
		$this->assertSame(403, $this->guard($uri . 'reject', $record, $keys, [], [], 'POST')->getStatusCode());
		$this->assertSame(403, $this->guard($uri . 'upload', $record, $keys, [], [], 'POST')->getStatusCode());
		$this->assertSame(403, $this->guard($uri . 'data', $record, [], [], [], 'PUT')->getStatusCode());
	}
}
