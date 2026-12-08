<?php

namespace Tests\Unit;

use App\Http\Middleware\CheckAccess;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** The access middleware against a faked api-users-new: key present or missing, service down, the cache, and the three modes. */
class CheckAccessTest extends TestCase
{
	private const VIEW = 'hris_web.recruitment.recruitment_cnb_proposal.view';

	protected function setUp(): void
	{
		parent::setUp();
		Cache::flush();
		config(['access.mode' => 'enforce', 'services.users_api.url' => 'https://users.test/api-users-new/public']);
	}

	private function pass(string ...$needed): Response
	{
		$request = Request::create('/api/candidates/CND1/cnb-proposals', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer 7|token']);
		$request->attributes->set('nik', '9900000002');

		return (new CheckAccess())->handle($request, fn() => response('passed'), ...($needed ?: [self::VIEW]));
	}

	private function users(array $keys): void
	{
		Http::fake(['users.test/*' => Http::response(['success' => true, 'data' => ['keys' => $keys, 'tree' => []]])]);
	}

	public function test_a_user_holding_the_key_passes(): void
	{
		$this->users([self::VIEW, 'hris_web.recruitment.recruitment_process.view']);

		$this->assertSame('passed', $this->pass()->getContent());
	}

	public function test_it_asks_api_users_new_with_the_callers_own_token_in_plain_json_mode(): void
	{
		$this->users([self::VIEW]);
		$this->pass();

		Http::assertSent(fn(ClientRequest $request) => $request->url() === 'https://users.test/api-users-new/public/api/access/me'
			&& $request->header('Authorization')[0] === 'Bearer 7|token'
			&& str_contains(strtolower($request->header('User-Agent')[0]), 'postman'));
	}

	public function test_a_user_without_the_key_gets_403(): void
	{
		$this->users(['hris_web.recruitment.recruitment_process.view']);
		$response = $this->pass();

		$this->assertSame(403, $response->getStatusCode());
		$this->assertFalse(json_decode($response->getContent(), true)['success']);
	}

	public function test_any_one_of_several_keys_is_enough(): void
	{
		$this->users(['b']);

		$this->assertSame('passed', $this->pass('a', 'b')->getContent());
	}

	public function test_the_key_list_is_cached_per_nik(): void
	{
		$this->users([self::VIEW]);
		$this->pass();
		$this->pass();

		Http::assertSentCount(1);
	}

	public function test_a_failing_service_gives_503_and_is_not_cached(): void
	{
		Http::fake(['users.test/*' => Http::response('boom', 500)]);

		$this->assertSame(503, $this->pass()->getStatusCode());
		$this->assertSame(503, $this->pass()->getStatusCode());
		Http::assertSentCount(2);
	}

	public function test_an_unreachable_service_gives_503(): void
	{
		Http::fake(['users.test/*' => fn() => throw new ConnectionException('down')]);

		$this->assertSame(503, $this->pass()->getStatusCode());
	}

	public function test_an_answer_without_keys_gives_503(): void
	{
		Http::fake(['users.test/*' => Http::response(['success' => true, 'data' => 'encrypted-looking-string'])]);

		$this->assertSame(503, $this->pass()->getStatusCode());
	}

	public function test_a_request_without_a_nik_gives_503_and_asks_nobody(): void
	{
		Http::fake();
		$request = Request::create('/api/x', 'GET');

		$response = (new CheckAccess())->handle($request, fn() => response('passed'), self::VIEW);

		$this->assertSame(503, $response->getStatusCode());
		Http::assertNothingSent();
	}

	public function test_log_mode_lets_a_denied_request_through(): void
	{
		config(['access.mode' => 'log']);
		$this->users([]);

		$this->assertSame('passed', $this->pass()->getContent());
	}

	public function test_off_mode_does_not_even_ask(): void
	{
		config(['access.mode' => 'off']);
		Http::fake();

		$this->assertSame('passed', $this->pass()->getContent());
		Http::assertNothingSent();
	}
}
