<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ApiLocaleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        // Symfony's synthetic requests otherwise inject en-us,en;q=0.5 even when no header is supplied.
        $this->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => null]);
        config(['api_localization.enabled' => true]);

        $this->app['translator']->addLines(['locale_probe.message' => 'English fixture'], 'en');
        $this->app['translator']->addLines([
            'locale_probe.message' => 'Indonesian fixture',
            'locale_probe.id_only' => 'Indonesian fallback fixture',
        ], 'id');

        Route::match(['GET', 'POST'], '/api/_locale_probe', fn () => response()->json($this->snapshot()));
        Route::get('/api', fn () => response()->json($this->snapshot()));
        Route::get('/_locale_web', fn () => response()->json($this->snapshot()));
        Route::get('/apiary', fn () => response()->json($this->snapshot()));
        Route::get('/api/_locale_exception', fn () => throw new LocaleProbeException());
        Route::get('/api/_locale_legacy_validation', fn () => response()->json([
            'error' => \Illuminate\Support\Facades\Validator::make([], ['name' => 'required'])->errors()->first(),
        ]));
        Route::options('/api/_locale_cors', fn () => response()->noContent())->middleware('corsAuth');
    }

    #[DataProvider('languageHeaders')]
    public function test_selects_message_language_from_the_header(?string $header, string $locale): void
    {
        $headers = $header === null ? [] : ['Accept-Language' => $header];

        $this->getJson('/api/_locale_probe', $headers)->assertOk()->assertJson([
            'locale' => $locale,
            'app_locale' => $locale,
            'fallback' => 'id',
            'app_fallback' => 'id',
            'message' => $locale === 'en' ? 'English fixture' : 'Indonesian fixture',
            'missing_english_message' => 'Indonesian fallback fixture',
        ]);
    }

    public static function languageHeaders(): array
    {
        return [
            'missing' => [null, 'id'],
            'empty' => ['', 'id'],
            'indonesian' => ['id', 'id'],
            'english' => ['en', 'en'],
            'indonesian region' => ['id-ID', 'id'],
            'english US' => ['en-US', 'en'],
            'english GB' => ['en-GB', 'en'],
            'case insensitive' => ['EN-us', 'en'],
            'unsupported' => ['fr-FR', 'id'],
            'unsupported preferred' => ['fr;q=1, en;q=0.8, id;q=0.3', 'en'],
            'weighted english' => ['id;q=0.2, en;q=0.9', 'en'],
            'weighted indonesian' => ['en;q=0.2, id;q=0.9', 'id'],
            'equal weights preserve order' => ['en;q=0.8, id;q=0.8', 'en'],
            'zero quality english' => ['en;q=0, id;q=0.5', 'id'],
            'zero quality indonesian' => ['id;q=0, en;q=0.5', 'en'],
            'all excluded' => ['en;q=0, id;q=0', 'id'],
            'excluded english and unsupported' => ['en;q=0, fr;q=1', 'id'],
            'excluded base with positive regional preference' => ['en;q=0, en-GB;q=0.8', 'en'],
            'wildcard only' => ['*', 'id'],
            'wildcard with explicit english' => ['*;q=1, en;q=0.5', 'en'],
            'optional whitespace' => [' en-GB ; q=0.8 , id;q=0.3 ', 'en'],
            'maximum precision' => ['en;q=1.000, id;q=0.123', 'en'],
            'malformed language' => ['en_US', 'id'],
            'malformed quality' => ['en;q=invalid', 'id'],
            'quality too high' => ['en;q=2', 'id'],
            'negative quality' => ['en;q=-0.5', 'id'],
            'excess precision' => ['en;q=0.1234', 'id'],
            'empty list item' => ['en,,id', 'id'],
            'unknown parameter' => ['en;foo=bar', 'id'],
        ];
    }

    public function test_applies_language_selection_to_the_api_root(): void
    {
        $this->getJson('/api', ['Accept-Language' => 'en'])->assertOk()->assertJsonPath('message', 'English fixture');
    }

    public function test_ignores_language_fields_in_the_query_and_body(): void
    {
        $this->postJson('/api/_locale_probe?locale=en&language=en', ['locale' => 'en', 'language' => 'en'])
            ->assertOk()->assertJsonPath('message', 'Indonesian fixture');
    }

    public function test_restores_the_original_context_and_does_not_leak_to_the_next_request(): void
    {
        $before = $this->snapshot();

        $this->getJson('/api/_locale_probe', ['Accept-Language' => 'en'])
            ->assertOk()->assertJsonPath('message', 'English fixture');
        $this->assertSame($before, $this->snapshot());

        $this->getJson('/api/_locale_probe')->assertOk()->assertJsonPath('message', 'Indonesian fixture');
        $this->assertSame($before, $this->snapshot());

        $this->getJson('/_locale_web', ['Accept-Language' => 'en'])->assertOk()->assertExactJson($before);
        $this->getJson('/apiary', ['Accept-Language' => 'en'])->assertOk()->assertExactJson($before);
    }

    public function test_preserves_carbon_language_and_timezone_during_an_english_request(): void
    {
        $before = $this->snapshot();

        $this->getJson('/api/_locale_probe', ['Accept-Language' => 'en'])->assertOk()->assertJson([
            'message' => 'English fixture',
            'carbon_locale' => $before['carbon_locale'],
            'immutable_locale' => $before['immutable_locale'],
            'timezone' => $before['timezone'],
            'day_name' => $before['day_name'],
        ]);
    }

    public function test_renders_a_thrown_exception_in_the_request_language_and_restores_context(): void
    {
        $before = $this->snapshot();

        $this->getJson('/api/_locale_exception', ['Accept-Language' => 'en'])
            ->assertStatus(409)->assertJsonPath('message', 'English fixture')
            ->assertJsonPath('missing_english_message', 'Indonesian fallback fixture');

        $this->assertSame($before, $this->snapshot());
    }

    public function test_exception_rendering_resolves_the_language_without_prior_middleware(): void
    {
        $before = $this->snapshot();
        $request = Request::create('/api/_direct_exception', 'GET', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        $response = $this->app->make(ExceptionHandler::class)->render($request, new LocaleProbeException());

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame(['message' => 'English fixture', 'missing_english_message' => 'Indonesian fallback fixture'], json_decode($response->getContent(), true));
        $this->assertSame($before, $this->snapshot());
    }

    public function test_non_api_exception_rendering_keeps_the_existing_language_context(): void
    {
        $before = $this->snapshot();
        $request = Request::create('/_web_exception', 'GET', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        $response = $this->app->make(ExceptionHandler::class)->render($request, new LocaleProbeException());

        $this->assertSame($before['message'], json_decode($response->getContent(), true)['message']);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_disabled_selection_keeps_the_existing_api_context(): void
    {
        config(['api_localization.enabled' => false]);
        $before = $this->snapshot();

        $this->getJson('/api/_locale_probe', ['Accept-Language' => 'en'])->assertOk()->assertExactJson($before);
    }

    public function test_disabled_selection_preserves_the_existing_framework_validation_language(): void
    {
        config(['api_localization.enabled' => false, 'app.locale' => 'en']);
        $this->app['translator']->setLocale('en');

        $this->getJson('/api/_locale_legacy_validation')->assertOk()->assertJsonPath('error', 'The name field is required.');
    }

    public function test_disabled_selection_keeps_the_existing_exception_context(): void
    {
        config(['api_localization.enabled' => false]);
        $request = Request::create('/api/_direct_exception', 'GET', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        $response = $this->app->make(ExceptionHandler::class)->render($request, new LocaleProbeException());

        $this->assertSame('Indonesian fixture', json_decode($response->getContent(), true)['message']);
    }

    public function test_custom_cors_preflight_allows_the_language_header(): void
    {
        $response = $this->options('/api/_locale_cors');

        $response->assertOk();
        $allowed = array_map('trim', explode(',', strtolower($response->headers->get('Access-Control-Allow-Headers'))));
        $this->assertContains('accept-language', $allowed);
    }

    public function test_framework_cors_preflight_allows_the_language_header(): void
    {
        $response = $this->options('/api/_locale_cors', [], [
            'Origin' => 'https://frontend.test',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'accept-language',
        ]);

        $response->assertNoContent();
        $this->assertSame('accept-language', strtolower($response->headers->get('Access-Control-Allow-Headers')));
    }

    #[DataProvider('earlyFailures')]
    public function test_selects_language_before_global_failures_and_in_native_exception_output(string $scenario, int $status): void
    {
        $process = new Process([PHP_BINARY, '-d', 'post_max_size=1K', base_path('tests/Fixtures/api-locale-error.php'), $scenario], base_path(), ['APP_ENV' => 'testing']);
        $process->setTimeout(20);
        $process->mustRun();
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($status, $result['status']);
        if ($scenario !== 'handler') {
            $this->assertSame(['locale' => 'en', 'fallback' => 'id'], $result['preflight']);
        }
        if ($scenario !== 'maintenance') {
            $this->assertSame('English fixture', $result['message_probe']);
            $this->assertSame('Indonesian fallback fixture', $result['fallback_probe']);
        }
    }

    public static function earlyFailures(): array
    {
        return [
            'unknown API route' => ['unmatched', 404],
            'request size before routing' => ['oversize', 500],
            'maintenance before routing' => ['maintenance', 503],
            'native handler without middleware' => ['handler', 404],
        ];
    }

    private function snapshot(): array
    {
        return [
            'locale' => $this->app['translator']->getLocale(),
            'app_locale' => $this->app->getLocale(),
            'fallback' => $this->app['translator']->getFallback(),
            'app_fallback' => config('app.fallback_locale'),
            'message' => __('locale_probe.message'),
            'missing_english_message' => __('locale_probe.id_only'),
            'carbon_locale' => Carbon::getLocale(),
            'immutable_locale' => CarbonImmutable::getLocale(),
            'timezone' => date_default_timezone_get(),
            'day_name' => Carbon::parse('2026-11-03')->isoFormat('dddd'),
        ];
    }
}

// Test-only exception returns a response before the existing native-exit render callbacks.
class LocaleProbeException extends RuntimeException implements Responsable
{
    public function toResponse($request)
    {
        return response()->json([
            'message' => __('locale_probe.message'),
            'missing_english_message' => __('locale_probe.id_only'),
        ], 409);
    }
}
